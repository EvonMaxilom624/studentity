<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Security\AccessDecision;
use App\Domain\Security\ResourceScope;
use App\Infrastructure\Security\AccessDecisionAuditRecorder;
use Illuminate\Support\Str;
use MongoDB\BSON\Binary;
use MongoDB\Driver\Session;

final class SyntheticNoticeAcknowledgmentService
{
    public function __construct(private SyntheticStaffAccess $access, private SyntheticSelfAccess $self, private ?\Closure $beforeConsume = null) {}

    public function acknowledge(string $user, string $digest, array $input): array
    {
        $notices = SyntheticNoticeVersions::resolve($this->access->db(), $this->access->authority(), $input['termsVersion'], $input['noticeVersion']);
        if ($this->beforeConsume) {
            ($this->beforeConsume)();
        }

        return $this->access->runNoticeAcknowledgment(function (Session $tx) use ($user, $digest, $notices): array {
            $context = $this->self->current($user, $digest, $tx);
            SyntheticNoticeVersions::lock($this->access->db(), $this->access->authority(), $notices, $tx);
            foreach ($notices as $notice) {
                $result = $this->access->db()->selectCollection('notice_acknowledgments')->updateOne(['user_id' => $user, 'notice_version_id' => $notice['_id']], ['$setOnInsert' => [
                    '_id' => (string) Str::uuid(), 'acknowledged_at' => $this->access->now(), 'schema_version' => 1,
                    'evidence_digest' => new Binary(hash('sha256', $user.$notice['_id'].$notice['content_hash']->getData(), true)),
                ]], ['upsert' => true, 'session' => $tx]);
                if ($result->getUpsertedCount() === 1) {
                    app(AccessDecisionAuditRecorder::class)->record($context, new ResourceScope('notice_acknowledgment', $notice['_id'], null, $user), 'notice.acknowledge', new AccessDecision(true, 'acknowledged', 200), (string) Str::uuid(), $tx);
                }
            }
            SyntheticNoticeVersions::lock($this->access->db(), $this->access->authority(), $notices, $tx);
            $this->self->current($user, $digest, $tx);

            return ['accepted' => true];
        });
    }
}
