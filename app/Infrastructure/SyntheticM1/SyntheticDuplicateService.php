<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use Illuminate\Support\Str;
use MongoDB\BSON\Int64;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Driver\Session;

final class SyntheticDuplicateService
{
    public function __construct(private SyntheticStaffAccess $access, private SyntheticIdentityRegistry $registry, private ?\Closure $beforeConsume = null, private ?\Closure $beforeApply = null) {}

    private function case(string $id, Session $tx): mixed
    {
        $pin = $this->access->authority()->selectCollection('identity_cases_v1')->findOne(['_id' => $id], ['session' => $tx]);
        abort_if(! $pin, 404);
        $local = $this->access->db()->selectCollection('duplicate_cases')->findOne(['_id' => $id], ['session' => $tx]);
        abort_unless($local && hash_equals($pin['data_hash'], SyntheticIdentityRegistry::hash($local)), 503);

        return $pin;
    }

    public function listing(string $actor, string $digest, int $limit, ?string $cursor): array
    {
        return $this->access->run(function (Session $tx) use ($actor, $digest, $limit, $cursor): array {
            $context = $this->access->admin($actor, $digest, 'admin.duplicates', $tx);
            $items = [];
            $filter = $cursor ? ['_id' => ['$gt' => $cursor]] : [];
            foreach ($this->access->authority()->selectCollection('identity_cases_v1')->find($filter, ['session' => $tx, 'sort' => ['_id' => 1], 'limit' => $limit + 1]) as $pin) {
                $case = $this->case($pin['_id'], $tx);
                $items[] = ['id' => $case['_id'], 'status' => $case['status'], 'members' => iterator_to_array($case['members']), 'version' => (int) (string) $case['revision']];
            }
            $result = ['items' => array_slice($items, 0, $limit)];
            if (count($items) > $limit) {
                $result['nextCursor'] = $items[$limit - 1]['id'];
            }
            $this->access->audit($context, 'admin.duplicates.list', $actor, $tx);

            return $result;
        });
    }

    private function command(array $input): string
    {
        $refs = $input['evidenceRefs'] ?? [];
        sort($refs);

        return SyntheticIdentityRegistry::hash([$input['action'], $input['reason'], $refs]);
    }

    private function impact(mixed $case, array $input, Session $tx): array
    {
        $members = iterator_to_array($case['members']);
        sort($members);
        $refs = $input['evidenceRefs'] ?? [];
        abort_unless(count($refs) >= count($members) * 3 && count($refs) <= 60, 422);
        $subjects = [];
        $bundles = [];
        $allRefs = [];
        $records = [];
        $programmes = [];
        sort($refs);
        foreach ($members as $id) {
            $subject = $this->registry->subject($id, $tx);
            $subjects[$id] = $subject;
            $memberRefs = [];
            foreach ($refs as $ref) {
                $e = $this->access->authority()->selectCollection('identity_evidence_v1')->findOne(['_id' => $ref, 'student_id' => $id], ['session' => $tx]);
                if ($e) {
                    $memberRefs[] = $ref;
                    $allRefs[] = $ref;
                }
            }
            $bundles[$id] = $this->registry->bundle($memberRefs, $id, $subject['program_id'], 'heightened', $tx);
            $this->registry->lockProgram($subject['program_id'], $bundles[$id]['year'], $tx);
            $catalogue = $this->access->authority()->selectCollection('academic_catalogue')->findOne(['_id' => config('synthetic_m1.notice_namespace', 'runtime')], ['session' => $tx]);
            $programmes[$id] = [$subject['program_id'], $catalogue['programDepartments'][$subject['program_id']], $catalogue['yearLevels']];
            if ($subject['verified']) {
                abort_unless($subject['university_id'] === $bundles[$id]['universityId'], 409);
            }
            foreach ($bundles[$id]['rows'] as $i => $row) {
                $copy = (array) $row;
                unset($copy['usage_revision']);
                $bundles[$id]['rows'][$i] = $copy;
            }
            foreach (['users', 'credentials', 'role_grants', 'user_emails', 'user_sessions', 'auth_challenges', 'notice_acknowledgments', 'student_identifiers', 'program_assignments', 'identity_verifications'] as $name) {
                $field = in_array($name, ['student_identifiers', 'program_assignments', 'identity_verifications'], true) ? 'student_id' : ($name === 'users' ? '_id' : 'user_id');
                $records[$id][$name] = $this->access->db()->selectCollection($name)->find([$field => $id], ['session' => $tx, 'sort' => ['_id' => 1]])->toArray();
            }
            $account = $this->access->authority()->selectCollection('accounts')->findOne(['_id' => $id], ['session' => $tx]);
            abort_if(! $account, 503);
            $records[$id]['checkpoint'] = $account;
        }
        sort($allRefs);
        $expected = $refs;
        sort($expected);
        abort_unless($allRefs === $expected, 422);
        $people = array_values(array_unique(array_column($bundles, 'personKey')));
        $ids = array_values(array_unique(array_column($bundles, 'universityId')));
        if ($input['action'] === 'dismiss') {
            abort_unless(count($people) === count($members) && count($ids) === count($members), 409);
            $canonical = null;
            foreach ($subjects as $id => $subject) {
                if ($subject['verified']) {
                    abort_unless($subject['university_id'] === $bundles[$id]['universityId'], 409);
                }
            }
        } else {
            abort_unless(count($people) === 1 && count($ids) === 1, 409);
            $choices = array_values(array_unique(array_column($bundles, 'canonicalId')));
            abort_unless(count($choices) === 1 && in_array($choices[0], $members, true), 409);
            $canonical = $choices[0];
            $claim = $this->access->authority()->selectCollection('identity_claims_v1')->findOne(['_id' => $case['claim_id']], ['session' => $tx]);
            abort_unless($claim && $claim['canonical_id'] === $canonical && $claim['university_id'] === $ids[0] && $subjects[$canonical]['verified'], 409);
        }
        $warnings = [];
        $excluded = ['users', 'credentials', 'role_grants', 'user_emails', 'user_sessions', 'auth_challenges', 'notice_acknowledgments', 'student_identifiers', 'program_assignments', 'identity_verifications', 'duplicate_cases', 'audit_events', 'official_notice_versions', 'coordinator_invitations'];
        $catalogue = json_decode(file_get_contents(database_path('mongodb/collection_catalogue.json')), true, 512, JSON_THROW_ON_ERROR);
        foreach ($catalogue['collections'] as $spec) {
            if (in_array($spec['name'], $excluded, true)) {
                continue;
            }
            $fields = ['student_id', 'user_id', 'owner_student_id'];
            foreach ($spec['references'] ?? [] as $reference) {
                if (($reference['to_collection'] ?? '') === 'users') {
                    $fields[] = $reference['from_field'];
                }
            }
            $or = [];
            foreach (array_unique($fields) as $field) {
                if (is_string($field) && ! str_contains($field, '*') && ! str_contains($field, '$')) {
                    $or[] = [$field => ['$in' => $members]];
                }
            }
            // No business merge adapter exists in this slice. Orphan/transitive records
            // cannot be proven unrelated merely because their direct student reference is absent.
            $filter = $spec['name'] === 'processing_consents' ? ['$or' => $or] : [];
            if ($this->access->db()->selectCollection($spec['name'])->findOne($filter, ['session' => $tx]) !== null) {
                $warnings[] = 'dependent_business_records_require_reviewed_merge_adapter';
            }
        }
        $warnings = array_values(array_unique($warnings));

        return ['subjects' => $subjects, 'bundles' => $bundles, 'canonical' => $canonical, 'warnings' => $warnings, 'hash' => SyntheticIdentityRegistry::hash([$case, $subjects, $bundles, $records, $warnings, $programmes])];
    }

    public function preview(string $actor, string $digest, string $id, array $input): array
    {
        return $this->access->run(function (Session $tx) use ($actor, $digest, $id, $input): array {
            $context = $this->access->admin($actor, $digest, 'admin.duplicates', $tx);
            $case = $this->case($id, $tx);
            abort_unless($case['status'] === 'under_review', 409);
            $impact = $this->impact($case, $input, $tx);
            $token = bin2hex(random_bytes(32));
            $this->access->authority()->selectCollection('identity_previews_v1')->insertOne([
                '_id' => hash('sha256', $token), 'case_id' => $id, 'actor_id' => $actor, 'session_digest' => $digest, 'command_hash' => $this->command($input), 'snapshot_hash' => $impact['hash'],
                'version' => new Int64((int) (string) $case['revision']), 'expires_at' => new UTCDateTime((int) (string) $this->access->now() + 300000), 'used' => false,
            ], ['session' => $tx]);
            $this->access->audit($context, 'admin.duplicates.preview', $id, $tx);

            return ['previewToken' => $token, 'version' => (int) (string) $case['revision'], 'affectedCount' => count($impact['subjects']), 'warnings' => $impact['warnings']];
        });
    }

    private function invalidate(string $id, bool $disable, Session $tx): void
    {
        $user = $this->access->db()->selectCollection('users')->findOne(['_id' => $id], ['session' => $tx]);
        $state = new SyntheticAccountState($this->access->db());
        $before = $state->lock($id, (int) (string) $user['security_epoch'], $tx);
        $state->checkpoint($before, $tx);
        $changes = ['security_epoch' => new Int64($before->securityEpoch + 1), 'updated_at' => $this->access->now()];
        if ($disable) {
            $changes['account_state'] = 'disabled';
        }
        $this->access->db()->selectCollection('users')->updateOne(['_id' => $id], ['$set' => $changes], ['session' => $tx]);
        $after = $state->context($id, $tx);
        $r = $this->access->authority()->selectCollection('accounts')->updateOne(['_id' => $id, 'epoch' => $before->securityEpoch, 'authorization' => $before->authorizationDigest()], ['$set' => ['epoch' => $after->securityEpoch, 'authorization' => $after->authorizationDigest()]], ['session' => $tx]);
        abort_unless($r->getMatchedCount() === 1, 409);
        $this->access->db()->selectCollection('user_sessions')->updateMany(['user_id' => $id], ['$set' => ['revoked_at' => $this->access->now()]], ['session' => $tx]);
        $this->access->authority()->selectCollection('sessions')->updateMany(['user' => $id], ['$set' => ['revoked' => true]], ['session' => $tx]);
        $this->access->db()->selectCollection('auth_challenges')->updateMany(['user_id' => $id, 'consumed_at' => ['$exists' => false]], ['$set' => ['consumed_at' => $this->access->now()]], ['session' => $tx]);
        $this->access->authority()->selectCollection('authentication_challenges_v1')->updateMany(['user_id' => $id, 'state' => 'pending'], ['$set' => ['state' => 'consumed']], ['session' => $tx]);
    }

    public function decide(string $actor, string $digest, string $id, array $input, string $token): array
    {
        abort_unless(preg_match('/\A[a-f0-9]{64}\z/D', $token), 409);
        if ($this->beforeConsume) {
            ($this->beforeConsume)();
        }

        return $this->access->run(function (Session $tx) use ($actor, $digest, $id, $input, $token): array {
            $context = $this->access->admin($actor, $digest, 'admin.duplicates', $tx);
            $case = $this->case($id, $tx);
            abort_unless($case['status'] === 'under_review', 409);
            $preview = $this->access->authority()->selectCollection('identity_previews_v1')->findOne([
                '_id' => hash('sha256', $token), 'case_id' => $id, 'actor_id' => $actor, 'session_digest' => $digest, 'used' => false, '$expr' => ['$gt' => ['$expires_at', '$$NOW']],
            ], ['session' => $tx]);
            abort_unless($preview && $input['impactVersion'] === (string) $preview['version'] && (int) (string) $preview['version'] === (int) (string) $case['revision'] && hash_equals($preview['command_hash'], $this->command($input)), 409);
            $impact = $this->impact($case, $input, $tx);
            abort_unless(hash_equals($preview['snapshot_hash'], $impact['hash']), 409);
            if ($this->beforeApply) {
                ($this->beforeApply)();
            }
            abort_unless((int) (string) $preview['expires_at'] > (int) (string) $this->access->now(), 409);
            foreach ($impact['bundles'] as $bundle) {
                $this->registry->freshEvidence($bundle['rows'], $tx);
            }
            $this->access->admin($actor, $digest, 'admin.duplicates', $tx);
            if ($input['action'] !== 'dismiss') {
                abort_if($impact['warnings'] !== [], 409);
            }
            $consumed = $this->access->authority()->selectCollection('identity_previews_v1')->updateOne(['_id' => $preview['_id'], 'used' => false, '$expr' => ['$gt' => ['$expires_at', '$$NOW']]], ['$set' => ['used' => true]], ['session' => $tx]);
            abort_unless($consumed->getMatchedCount() === 1, 409);
            foreach ($impact['subjects'] as $student => $subject) {
                if ($input['action'] === 'dismiss') {
                    $this->registry->bump($subject, ['blocked' => false, 'status' => $subject['verified'] ? 'verified' : 'provisional'], $tx);
                } else {
                    $canonical = $impact['canonical'];
                    $source = $student !== $canonical;
                    $this->registry->bump($subject, ['canonical_id' => $canonical, 'blocked' => false, 'status' => $source ? ($input['action'] === 'merge' ? 'merged' : 'linked') : 'verified'], $tx);
                    if ($source) {
                        $this->access->db()->selectCollection('student_identifiers')->updateMany(['student_id' => $student, 'identifier_type' => 'university_id', 'is_current' => true], ['$set' => ['is_current' => false, 'retired_at' => $this->access->now()]], ['session' => $tx]);
                        $this->access->db()->selectCollection('student_identifiers')->insertOne(['_id' => (string) Str::uuid(), 'student_id' => $student, 'identifier_type' => 'retired_system_id', 'identifier_value' => $subject['system_id'], 'identifier_value_normalized' => $subject['system_id'], 'is_current' => false, 'retired_at' => $this->access->now(), 'created_at' => $this->access->now(), 'schema_version' => 1], ['session' => $tx]);
                        $retired = $this->access->authority()->selectCollection('system_ids_v1')->updateOne(['_id' => $student, 'system_id' => $subject['system_id'], 'state' => 'issued'], ['$set' => ['state' => 'retired'], '$inc' => ['revision' => new Int64(1)]], ['session' => $tx]);
                        abort_unless($retired->getMatchedCount() === 1, 503);
                    }
                    $this->invalidate($student, $source, $tx);
                }
            }
            $status = match ($input['action']) {
                'merge' => 'merged','link' => 'linked',default => 'dismissed'
            };
            $this->access->db()->selectCollection('duplicate_cases')->updateOne(['_id' => $id, 'identity_revision' => $case['revision'], 'status' => 'under_review'], ['$set' => ['status' => $status, 'decision_reason' => $input['reason'], 'approved_by' => $actor, 'approved_at' => $this->access->now(), 'identity_revision' => new Int64((int) (string) $case['revision'] + 1)]], ['session' => $tx]);
            $local = $this->access->db()->selectCollection('duplicate_cases')->findOne(['_id' => $id], ['session' => $tx]);
            $r = $this->access->authority()->selectCollection('identity_cases_v1')->updateOne(['_id' => $id, 'revision' => $case['revision'], 'status' => 'under_review'], ['$set' => ['status' => $status, 'revision' => new Int64((int) (string) $case['revision'] + 1), 'data_hash' => SyntheticIdentityRegistry::hash($local)]], ['session' => $tx]);
            abort_unless($r->getMatchedCount() === 1, 409);
            $this->access->audit($context, 'admin.duplicates.decide', $id, $tx);

            return ['accepted' => true];
        });
    }
}
