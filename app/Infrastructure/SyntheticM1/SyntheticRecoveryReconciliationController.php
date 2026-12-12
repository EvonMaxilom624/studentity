<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Security\AccessDecision;
use App\Domain\Security\ResourceScope;
use App\Domain\Security\SecurityStateUnavailable;
use App\Infrastructure\Http\FoundationProblemResponse;
use App\Infrastructure\Security\AccessDecisionAuditRecorder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use MongoDB\Driver\Exception\Exception as MongoDriverException;

final class SyntheticRecoveryReconciliationController
{
    public function lostEmail(Request $request, SyntheticRecoveryCompletionReceipts $receipts)
    {
        return $this->handle($request, $receipts, 'lost_email');
    }

    public function privileged(Request $request, SyntheticRecoveryCompletionReceipts $receipts)
    {
        return $this->handle($request, $receipts, 'privileged');
    }

    private function handle(Request $request, SyntheticRecoveryCompletionReceipts $receipts, string $operation)
    {
        $field = $operation === 'lost_email' ? 'newPassword' : 'oneTimeCode';
        $correlation = (string) Str::uuid();
        $candidate = $request->input('caseId');
        $case = is_string($candidate) && Str::isUuid($candidate) ? $candidate : null;
        try {
            abort_if(array_diff(array_keys($request->all()), ['caseId', 'token', $field, '_token']) !== [], 422);
            $data = $request->validate(['caseId' => 'required|uuid', 'token' => 'required|string|size:64',
                $field => $operation === 'lost_email' ? 'required|string|min:10|max:72' : ['required', 'string', 'regex:/\A[0-9]{6}\z/D']]);
            abort_unless((new SyntheticLoginLimiter(app('db')->connection('mongodb')->getDatabase()))
                ->attempt('reconciliation:'.config('synthetic_m1.throttle_namespace', 'runtime').':'.$operation.':'.hash('sha256', $request->ip())), 429, '', ['Retry-After' => '60']);
            $result = $receipts->reconcile($operation, $data['caseId'], $data['token'], $data[$field]);
        } catch (\Throwable $error) {
            // Match the outer synthetic transport's unavailable/unknown distinction.
            $problem = $error instanceof MongoDriverException && ! $error->hasErrorLabel('UnknownTransactionCommitResult')
                ? new SecurityStateUnavailable('Recovery reconciliation transport unavailable.') : $error;
            $response = FoundationProblemResponse::render($problem);
            $this->audit($operation, $case, false, $response->getStatusCode(), $correlation);
            // Correlate only an actually recorded event; audit failure propagates closed503.
            $payload = $response->getData(true);
            $payload['correlationId'] = $correlation;

            return $response->setData($payload);
        }
        $committed = $result['outcome'] === 'committed';
        $this->audit($operation, $data['caseId'], $committed, $committed ? 200 : 503, $correlation);
        if (! $committed) {
            return response()->json(['type' => 'about:blank', 'title' => 'Recovery outcome unknown', 'status' => 503,
                'code' => 'recovery_outcome_unknown', 'correlationId' => $correlation], 503, ['Content-Type' => 'application/problem+json', 'Cache-Control' => 'no-store']);
        }

        // A historical, proof-checked result. No authentication or MFA material.
        return response()->json($result)->header('Cache-Control', 'no-store');
    }

    private function audit(string $operation, ?string $case, bool $allowed, int $status, string $correlation): void
    {
        try {
            app(AccessDecisionAuditRecorder::class)->record(null, new ResourceScope('recovery_reconciliation', $case),
                $operation.'.reconcile', new AccessDecision($allowed, $allowed ? 'receipt_confirmed' : 'receipt_unconfirmed', $status), $correlation);
        } catch (\Throwable) {
            throw new SecurityStateUnavailable('Recovery reconciliation audit unavailable.');
        }
    }
}
