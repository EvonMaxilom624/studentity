<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class SyntheticIdentityController
{
    private function principal(Request $r): array
    {
        return [(string) $r->user('sanctum')->getAuthIdentifier(), hash('sha256', $r->session()->getId())];
    }

    private function execute(Request $r, callable $action)
    {
        try {
            return response()->json($action())->header('Cache-Control', 'no-store');
        } catch (\Throwable $e) {
            app(SyntheticAuthenticationAudit::class)->record(app('db')->connection('mongodb')->getDatabase(), false, (string) $r->user('sanctum')->getAuthIdentifier());
            throw $e;
        }
    }

    public function read(Request $r, string $studentId, SyntheticIdentityService $service)
    {
        abort_unless(Str::isUuid($studentId), 422);
        abort_if($r->query() !== [], 422);
        [$actor,$digest] = $this->principal($r);

        return $this->execute($r, fn () => $service->read($actor, $digest, $studentId));
    }

    public function verify(Request $r, string $studentId, SyntheticIdentityService $service)
    {
        abort_unless(Str::isUuid($studentId), 422);
        abort_if(array_diff(array_keys($r->all()), ['decision', 'riskTier', 'universityEvidenceRefs', 'reason', '_token']) !== [], 422);
        $data = $r->validate(['decision' => 'required|in:verified,rejected,conflict', 'riskTier' => 'required|in:standard,heightened', 'universityEvidenceRefs' => 'required|array|min:2|max:6', 'universityEvidenceRefs.*' => 'required|uuid|distinct', 'reason' => 'sometimes|string|max:500']);
        [$actor,$digest] = $this->principal($r);

        return $this->execute($r, fn () => $service->decide($actor, $digest, $studentId, $data));
    }

    private function duplicateInput(Request $r, bool $decision): array
    {
        abort_if(array_diff(array_keys($r->all()), ['action', 'evidenceRefs', 'impactVersion', 'reason', '_token']) !== [], 422);

        return $r->validate(['action' => 'required|in:link,merge,dismiss', 'reason' => 'required|string|max:500', 'evidenceRefs' => 'required|array|min:6|max:60', 'evidenceRefs.*' => 'required|uuid|distinct', 'impactVersion' => $decision ? 'required|string|max:32' : 'sometimes|string|max:32']);
    }

    public function cases(Request $r, SyntheticDuplicateService $service)
    {
        abort_if(array_diff(array_keys($r->query()), ['limit', 'cursor']) !== [], 422);
        $q = $r->validate(['limit' => 'sometimes|integer|min:1|max:50', 'cursor' => 'sometimes|uuid']);
        [$actor,$digest] = $this->principal($r);

        return $this->execute($r, fn () => $service->listing($actor, $digest, (int) ($q['limit'] ?? 20), $q['cursor'] ?? null));
    }

    public function preview(Request $r, string $caseId, SyntheticDuplicateService $service)
    {
        abort_unless(Str::isUuid($caseId), 422);
        $data = $this->duplicateInput($r, false);
        [$actor,$digest] = $this->principal($r);

        return $this->execute($r, fn () => $service->preview($actor, $digest, $caseId, $data));
    }

    public function decide(Request $r, string $caseId, SyntheticDuplicateService $service)
    {
        abort_unless(Str::isUuid($caseId), 422);
        $data = $this->duplicateInput($r, true);
        [$actor,$digest] = $this->principal($r);

        return $this->execute($r, fn () => $service->decide($actor, $digest, $caseId, $data, (string) $r->header('X-Studentity-Preview', '')));
    }
}
