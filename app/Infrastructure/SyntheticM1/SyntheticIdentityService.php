<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use Illuminate\Support\Str;
use MongoDB\BSON\Int64;
use MongoDB\Driver\Session;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class SyntheticIdentityService
{
    public function __construct(private SyntheticStaffAccess $access, private SyntheticIdentityRegistry $registry, private ?\Closure $beforeConsume = null) {}

    public function authorize(string $actor, string $digest, mixed $subject, string $ability, Session $tx): mixed
    {
        if ($actor === $subject['_id'] && $ability === 'student.read') {
            return app(SyntheticSelfAccess::class)->current($actor, $digest, $tx);
        }
        $context = $this->access->current($actor, $digest, $tx, true);
        $allowed = false;
        foreach ($context->grants as $grant) {
            if ($grant->role === $context->kind && ($grant->permissions[$ability] ?? false) === true
                && (($context->kind->value === 'coordinator' && $grant->programId === $subject['program_id']) || ($context->kind->value === 'system_admin' && $grant->programId === null))) {
                $allowed = true;
            }
        }
        abort_unless($allowed, 403);

        return $context;
    }

    public function read(string $actor, string $digest, string $student): array
    {
        return $this->access->runIdentityRead(function (Session $tx) use ($actor, $digest, $student): array {
            $subject = $this->registry->subject($student, $tx);
            $context = $this->authorize($actor, $digest, $subject, 'student.read', $tx);
            $user = $this->access->db()->selectCollection('users')->findOne(['_id' => $student], ['session' => $tx]);
            $this->access->audit($context, 'student.read', $student, $tx);

            return ['id' => $student, 'systemId' => $subject['system_id'], 'accountState' => $user['account_state'], 'programId' => $subject['program_id'],
                'identityStatus' => $subject['status'], 'identityRevision' => (int) (string) $subject['revision'], 'universityId' => $subject['university_id'] ?: null, 'certificateEligible' => false];
        });
    }

    private function history(string $student, string $decision, string $risk, array $refs, string $actor, string $reason, Session $tx, array $facts): array
    {
        $id = (string) Str::uuid();
        $row = ['_id' => $id, 'student_id' => $student, 'decision' => $decision, 'risk_tier' => $risk, 'evidence_refs' => $refs, 'reviewed_by' => $actor, 'decided_at' => $this->access->now(), 'reason_redacted' => hash('sha256', $reason), 'schema_version' => 1, 'reviewed_facts' => (object) $facts];
        $this->access->db()->selectCollection('identity_verifications')->insertOne($row, ['session' => $tx]);
        $this->access->authority()->selectCollection('identity_decisions_v1')->insertOne(['_id' => $id, 'student_id' => $student, 'data_hash' => SyntheticIdentityRegistry::hash($row)], ['session' => $tx]);

        return ['id' => $id, 'decision' => $decision];
    }

    private function collision(mixed $claim, mixed $incoming, Session $tx): string
    {
        $case = null;
        if ($claim['case_id'] !== '') {
            $case = $this->access->authority()->selectCollection('identity_cases_v1')->findOne(['_id' => $claim['case_id'], 'status' => 'under_review'], ['session' => $tx]);
        }
        $members = $case ? iterator_to_array($case['members']) : [$claim['canonical_id']];
        $members[] = $incoming['_id'];
        $members = array_values(array_unique($members));
        sort($members);
        abort_if(count($members) > 20, 409);
        $id = $case ? $case['_id'] : (string) Str::uuid();
        $revision = $case ? (int) (string) $case['revision'] + 1 : 1;
        $local = ['_id' => $id, 'status' => 'under_review', 'members' => array_map(fn ($s) => ['student_id' => $s], $members), 'created_at' => $this->access->now(), 'schema_version' => 1, 'identity_revision' => new Int64($revision)];
        if ($case) {
            $old = $this->access->db()->selectCollection('duplicate_cases')->findOne(['_id' => $id], ['session' => $tx]);
            abort_unless($old && hash_equals($case['data_hash'], SyntheticIdentityRegistry::hash($old)), 503);
            $local['created_at'] = $old['created_at'];
            $this->access->db()->selectCollection('duplicate_cases')->replaceOne(['_id' => $id], $local, ['session' => $tx]);
        } else {
            $this->access->db()->selectCollection('duplicate_cases')->insertOne($local, ['session' => $tx]);
        }
        $pin = ['_id' => $id, 'members' => $members, 'status' => 'under_review', 'revision' => new Int64($revision), 'data_hash' => SyntheticIdentityRegistry::hash($local), 'claim_id' => $claim['_id']];
        $this->access->authority()->selectCollection('identity_cases_v1')->replaceOne(['_id' => $id], $pin, ['session' => $tx, 'upsert' => true]);
        $this->access->authority()->selectCollection('identity_claims_v1')->updateOne(['_id' => $claim['_id']], ['$set' => ['case_id' => $id]], ['session' => $tx]);
        foreach ($members as $member) {
            if ($member === $incoming['_id']) {
                continue;
            }
            $other = $this->registry->subject($member, $tx);
            if (! $other['blocked']) {
                $this->registry->bump($other, ['status' => 'conflict', 'blocked' => true], $tx);
            }
        }

        return $id;
    }

    public function decide(string $actor, string $digest, string $student, array $input): array
    {
        $refs = $input['universityEvidenceRefs'];
        sort($refs);
        $command = SyntheticIdentityRegistry::hash([$student, $input['decision'], $input['riskTier'], $refs, $input['reason'] ?? '']);
        $initial = $this->access->authority()->selectCollection('identity_subjects_v1')->findOne(['_id' => $student]);
        abort_if(! $initial, 503);
        $expected = (int) (string) $initial['revision'];
        if ($this->beforeConsume) {
            ($this->beforeConsume)();
        }
        for ($attempt = 0; $attempt < 5; $attempt++) {
            try {
                return $this->access->run(function (Session $tx) use ($actor, $digest, $student, $input, $refs, $command, $expected): array {
                    $subject = $this->registry->subject($student, $tx);
                    $context = $this->authorize($actor, $digest, $subject, 'identity.review', $tx);
                    abort_if($subject['blocked'] || $subject['canonical_id'] !== $student, 409);
                    if ($subject['last_command'] === $command) {
                        $last = $this->access->db()->selectCollection('identity_verifications')->findOne(['_id' => $subject['last_result']], ['session' => $tx]);
                        $anchor = $this->access->authority()->selectCollection('identity_decisions_v1')->findOne(['_id' => $subject['last_result']], ['session' => $tx]);
                        abort_unless($last && $anchor && hash_equals($anchor['data_hash'], SyntheticIdentityRegistry::hash($last)), 503);

                        return ['id' => $last['_id'], 'decision' => $last['decision']];
                    }
                    abort_unless((int) (string) $subject['revision'] === $expected && ! $subject['verified'] && ! $subject['blocked'] && $subject['canonical_id'] === $student, 409);
                    $bundle = $this->registry->bundle($refs, $student, $subject['program_id'], $input['riskTier'], $tx);
                    $this->registry->lockProgram($subject['program_id'], $bundle['year'], $tx);
                    $decision = $input['decision'];
                    $caseId = null;
                    $claimId = hash('sha256', $bundle['universityId']);
                    if ($decision !== 'rejected') {
                        $this->access->authority()->selectCollection('identity_claims_v1')->updateOne(['_id' => $claimId], ['$setOnInsert' => ['university_id' => $bundle['universityId'], 'canonical_id' => $student, 'case_id' => '']], ['session' => $tx, 'upsert' => true]);
                        $claim = $this->access->authority()->selectCollection('identity_claims_v1')->findOne(['_id' => $claimId], ['session' => $tx]);
                        if ($claim['canonical_id'] !== $student) {
                            $caseId = $this->collision($claim, $subject, $tx);
                            $decision = 'conflict';
                        } else {
                            abort_if($decision === 'conflict', 422);
                        }
                    }
                    $result = $this->history($student, $decision, $input['riskTier'], $refs, $actor, $input['reason'] ?? '', $tx, ['universityId' => $bundle['universityId'], 'programId' => $subject['program_id'], 'year' => $bundle['year'], 'classification' => $bundle['classification']]);
                    if ($decision === 'verified') {
                        $now = $this->access->now();
                        $this->access->db()->selectCollection('student_identifiers')->insertOne(['_id' => (string) Str::uuid(), 'student_id' => $student, 'identifier_type' => 'university_id', 'identifier_value' => $bundle['universityId'], 'identifier_value_normalized' => $bundle['universityId'], 'is_current' => true, 'verified_at' => $now, 'evidence_ref' => $result['id'], 'created_at' => $now, 'schema_version' => 1], ['session' => $tx]);
                        $this->access->db()->selectCollection('program_assignments')->insertOne(['_id' => (string) Str::uuid(), 'student_id' => $student, 'program_id' => $subject['program_id'], 'classification' => $bundle['classification'], 'year_level' => $bundle['year'], 'valid_from_at' => $now, 'authorized_by' => $actor, 'evidence_ref' => $result['id'], 'is_current' => true, 'created_at' => $now, 'schema_version' => 1], ['session' => $tx]);
                    }
                    $this->registry->bump($subject, ['status' => $decision, 'verified' => $decision === 'verified', 'blocked' => $decision === 'conflict', 'university_id' => $decision === 'verified' ? $bundle['universityId'] : '', 'last_command' => $command, 'last_result' => $result['id']], $tx);
                    $this->registry->freshEvidence($bundle['rows'], $tx);
                    $this->authorize($actor, $digest, $subject, 'identity.review', $tx);
                    $this->access->audit($context, 'identity.review', $student, $tx);
                    if ($caseId) {
                        $result['caseId'] = $caseId;
                    }

                    return $result;
                });
            } catch (HttpExceptionInterface $error) {
                $current = $this->access->authority()->selectCollection('identity_subjects_v1')->findOne(['_id' => $student]);
                if ($attempt < 4 && $error->getStatusCode() === 409 && $input['decision'] === 'verified' && $current && (int) (string) $current['revision'] === $expected) {
                    usleep(25000 * ($attempt + 1));

                    continue;
                }
                throw $error;
            }
        }
        abort(409);
    }
}
