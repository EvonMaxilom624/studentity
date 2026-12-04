<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Security\AccessDecision;
use App\Domain\Security\ResourceScope;
use App\Infrastructure\Security\AccessDecisionAuditRecorder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use MongoDB\BSON\Binary;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Client;

final class SyntheticNoticeController
{
    public function __invoke(Request $request)
    {
        $context = $request->attributes->get('authorization.context');
        abort_unless($request->input('acknowledged') === true, 422);
        abort_unless($context->kind->value === 'student', 403);
        abort_if(array_diff(array_keys($request->all()), ['noticeVersion', 'termsVersion', 'acknowledged', '_token']) !== [], 422);
        $input = $request->validate(['noticeVersion' => 'required|string|max:40', 'termsVersion' => 'required|string|max:40', 'acknowledged' => 'required|accepted']);
        $db = app('db')->connection('mongodb')->getDatabase();
        $authority = (new Client(config('synthetic_m1.uri')))->selectDatabase(config('synthetic_m1.authority'));
        $notices = [];
        foreach (['privacy_notice' => 'noticeVersion', 'terms' => 'termsVersion'] as $kind => $key) {
            $pin = $authority->selectCollection('notices')->findOne(['_id' => config('synthetic_m1.notice_namespace', 'runtime').':'.$kind]);
            abort_if($pin === null, 503);
            $notice = $db->selectCollection('official_notice_versions')->findOne(['_id' => $pin['version_id'], 'document_kind' => $kind, 'version_label' => $input[$key], 'status' => 'active']);
            abort_if($notice === null || $notice['effective_at']->toDateTime()->getTimestamp() > time()
                || ! hash_equals($pin['content_hash'], bin2hex($notice['content_hash']->getData())), 409);
            $notices[] = $notice;
        }
        $session = $db->getManager()->startSession();
        try {
            $session->startTransaction();
            foreach ($notices as $notice) {
                $result = $db->selectCollection('notice_acknowledgments')->updateOne(['user_id' => $context->userId, 'notice_version_id' => $notice['_id']], ['$setOnInsert' => [
                    '_id' => (string) Str::uuid(), 'acknowledged_at' => new UTCDateTime, 'schema_version' => 1,
                    'evidence_digest' => new Binary(hash('sha256', $context->userId.$notice['_id'].$notice['content_hash']->getData(), true)),
                ]], ['upsert' => true, 'session' => $session]);
                if ($result->getUpsertedCount() === 1) {
                    app(AccessDecisionAuditRecorder::class)->record($context, new ResourceScope('notice_acknowledgment', $notice['_id'], null, $context->userId),
                        'notice.acknowledge', new AccessDecision(true, 'acknowledged', 200), (string) Str::uuid(), $session);
                }
            }
            $session->commitTransaction();
        } catch (\Throwable $error) {
            if ($session->isInTransaction()) {
                $session->abortTransaction();
            } throw $error;
        } finally {
            $session->endSession();
        }

        return response()->json(['accepted' => true])->header('Cache-Control', 'no-store');
    }
}
