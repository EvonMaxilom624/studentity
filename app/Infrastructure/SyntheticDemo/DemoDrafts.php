<?php

namespace App\Infrastructure\SyntheticDemo;

use App\Domain\Security\AccessDecision;
use App\Domain\Security\AccessDecisionService;
use App\Domain\Security\ResourceScope;
use App\Infrastructure\Security\AccessDecisionAuditRecorder;
use App\Infrastructure\SyntheticM1\SyntheticSelfAccess;
use App\Infrastructure\SyntheticM1\SyntheticStaffAccess;
use Illuminate\Support\Str;
use MongoDB\Driver\Session;

final class DemoDrafts
{
    public function __construct(private SyntheticStaffAccess $access) {}

    public function workspace(string $user, string $digest, ?array $input = null): array
    {
        return $this->access->run(function (Session $tx) use ($user, $digest, $input): array {
            $context = app(SyntheticSelfAccess::class)->current($user, $digest, $tx);
            $collection = DemoSetup::database()->selectCollection('student_drafts_v1');
            $ns = config('synthetic_demo.namespace');
            $row = $collection->findOne(['_id' => $user, 'namespace' => $ns], ['session' => $tx]);
            if ($input !== null) {
                $decision = app(AccessDecisionService::class)->decide($context, new ResourceScope('account', $user, null, $user), 'questionnaire.edit', $this->access->now()->toDateTime()->getTimestamp());
                abort_unless($decision->allowed, $decision->status);
                abort_unless((int) ($row['revision'] ?? 0) === (int) $input['revision'], 409);
                $clean = static fn (array $fields): object => (object) array_map(static fn ($value): string => trim($value ?? ''), $fields);
                $next = ['_id' => $user, 'namespace' => $ns, 'revision' => (int) $input['revision'] + 1, 'profile' => $clean($input['profile']), 'questionnaire' => $clean($input['questionnaire']), 'updated_at' => $this->access->now()];
                if ($row) {
                    $r = $collection->replaceOne(['_id' => $user, 'namespace' => $ns, 'revision' => $row['revision']], $next, ['session' => $tx]);
                    abort_unless($r->getMatchedCount() === 1, 409);
                } else {
                    $collection->insertOne($next, ['session' => $tx]);
                }
                $row = $next;
                app(AccessDecisionAuditRecorder::class)->record($context, new ResourceScope('demo_draft', $user, null, $user), 'demo.draft.save', new AccessDecision(true, 'saved', 200), (string) Str::uuid(), $tx);
            }
            $profile = $row ? json_decode(json_encode($row['profile']), true) : ['displayName' => '', 'city' => '', 'about' => ''];
            $q = $row ? json_decode(json_encode($row['questionnaire']), true) : ['preference' => '', 'goal' => '', 'note' => ''];
            $email = $this->access->db()->selectCollection('user_emails')->findOne(['user_id' => $user, 'is_current' => true, 'is_primary' => true], ['session' => $tx]);
            $account = $this->access->db()->selectCollection('users')->findOne(['_id' => $user], ['session' => $tx]);
            $done = static fn (bool $value): string => $value ? 'done' : 'pending';

            return ['revision' => (int) ($row['revision'] ?? 0), 'savedAt' => $row ? $row['updated_at']->toDateTime()->format(DATE_ATOM) : null,
                'profile' => $profile, 'questionnaire' => $q, 'user' => ['id' => $user, 'systemId' => $account['system_id'], 'email' => $email['email_normalized']],
                'requirements' => [
                    ['id' => 'email', 'title' => 'Verify your email', 'status' => $done(isset($email['verified_at'])), 'detail' => 'Synthetic registration email verified.'],
                    ['id' => 'profile', 'title' => 'Save your profile', 'status' => $done($profile['displayName'] !== '' && $profile['city'] !== ''), 'detail' => 'Add your fictional name and city, then save your draft.'],
                    ['id' => 'questionnaire', 'title' => 'Save your questionnaire', 'status' => $done($q['preference'] !== '' && $q['goal'] !== ''), 'detail' => 'Choose a study preference and write a learning goal.'],
                    ['id' => 'identity', 'title' => 'Official identity review', 'status' => 'unavailable', 'detail' => 'Read-only in this demonstration. No academic verification is granted.'],
                    ['id' => 'documents', 'title' => 'Document requirements', 'status' => 'unavailable', 'detail' => 'File uploads and official submission are not enabled in this demo.'],
                ]];
        });
    }
}
