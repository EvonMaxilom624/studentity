<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use Illuminate\Http\Request;

final class SyntheticNoticeController
{
    public function __invoke(Request $request, SyntheticNoticeAcknowledgmentService $service)
    {
        $context = $request->attributes->get('authorization.context');
        abort_unless($request->input('acknowledged') === true, 422);
        abort_unless($context->kind->value === 'student', 403);
        abort_if(array_diff(array_keys($request->all()), ['noticeVersion', 'termsVersion', 'acknowledged', '_token']) !== [], 422);
        $input = $request->validate(['noticeVersion' => 'required|string|max:40', 'termsVersion' => 'required|string|max:40', 'acknowledged' => 'required|accepted']);
        try {
            $result = $service->acknowledge($context->userId, hash('sha256', $request->session()->getId()), $input);
        } catch (\Throwable $error) {
            app(SyntheticAuthenticationAudit::class)->record(app('db')->connection('mongodb')->getDatabase(), false, $context->userId);
            throw $error;
        }

        return response()->json($result)->header('Cache-Control', 'no-store');
    }
}
