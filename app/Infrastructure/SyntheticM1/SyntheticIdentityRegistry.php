<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Security\SecurityStateUnavailable;
use Illuminate\Support\Str;
use MongoDB\BSON\Int64;
use MongoDB\Driver\Session;

final class SyntheticIdentityRegistry
{
    public function __construct(private SyntheticStaffAccess $access) {}

    public static function hash(mixed $value): string
    {
        $normal = json_decode(json_encode($value, JSON_THROW_ON_ERROR), true);
        $sort = function (mixed $v) use (&$sort): mixed {
            if (! is_array($v)) {
                return $v;
            } if (array_keys($v) === ['$numberLong']) {
                return (int) $v['$numberLong'];
            } if (! array_is_list($v)) {
                ksort($v);
            } foreach ($v as $k => $item) {
                $v[$k] = $sort($item);
            }

            return $v;
        };

        return hash('sha256', json_encode($sort($normal), JSON_THROW_ON_ERROR));
    }

    public function bootstrap(string $id, string $program, Session $tx): void
    {
        $user = $this->access->db()->selectCollection('users')->findOne(['_id' => $id, 'kind' => 'student'], ['session' => $tx]);
        if (! $user || ! is_string($user['system_id'] ?? null)) {
            throw new SecurityStateUnavailable('Student identity unavailable.');
        }
        $this->access->authority()->selectCollection('identity_subjects_v1')->insertOne([
            '_id' => $id, 'system_id' => $user['system_id'], 'program_id' => $program, 'canonical_id' => $id, 'revision' => new Int64(0), 'verified' => false, 'blocked' => false,
            'status' => 'provisional', 'university_id' => '', 'last_command' => '', 'last_result' => '',
        ], ['session' => $tx]);
        $this->access->db()->selectCollection('users')->updateOne(['_id' => $id], ['$set' => ['identity_revision' => new Int64(0), 'identity_state' => 'provisional', 'identity_conflict' => false, 'canonical_student_id' => $id, 'academic_identity_verified' => false]], ['session' => $tx]);
    }

    public function subject(string $id, Session $tx): mixed
    {
        $pin = $this->access->authority()->selectCollection('identity_subjects_v1')->findOne(['_id' => $id], ['session' => $tx]);
        $user = $this->access->db()->selectCollection('users')->findOne(['_id' => $id, 'kind' => 'student'], ['session' => $tx]);
        abort_if(! $user, 404);
        if (! $pin || ($user['system_id'] ?? null) !== $pin['system_id'] || ! isset($user['identity_revision']) || (int) (string) $user['identity_revision'] !== (int) (string) $pin['revision']) {
            throw new SecurityStateUnavailable('Current identity checkpoint unavailable.');
        }
        $history = [];
        foreach ($this->access->db()->selectCollection('identity_verifications')->find(['student_id' => $id], ['session' => $tx]) as $record) {
            $history[$record['_id']] = $record;
        }
        $anchors = $this->access->authority()->selectCollection('identity_decisions_v1')->find(['student_id' => $id], ['session' => $tx])->toArray();
        if (count($anchors) !== count($history)) {
            throw new SecurityStateUnavailable('Identity history differs from its authority.');
        }
        foreach ($anchors as $anchor) {
            if (! isset($history[$anchor['_id']]) || ! hash_equals($anchor['data_hash'], self::hash($history[$anchor['_id']]))) {
                throw new SecurityStateUnavailable('Identity history unavailable.');
            }
        }
        if (($user['identity_state'] ?? null) !== $pin['status'] || ($user['identity_conflict'] ?? null) !== $pin['blocked'] || ($user['canonical_student_id'] ?? null) !== $pin['canonical_id']
            || ($user['academic_identity_verified'] ?? false) !== $pin['verified']) {
            throw new SecurityStateUnavailable('Identity projection differs from its authority.');
        }
        if ($pin['verified'] && $pin['canonical_id'] === $id) {
            $decision = $history[$pin['last_result']] ?? null;
            $facts = $decision['reviewed_facts'] ?? null;
            $aliases = $this->access->db()->selectCollection('student_identifiers')->find(['student_id' => $id, 'identifier_type' => 'university_id', 'is_current' => true], ['session' => $tx, 'limit' => 2])->toArray();
            $assignments = $this->access->db()->selectCollection('program_assignments')->find(['student_id' => $id, 'is_current' => true], ['session' => $tx, 'limit' => 2])->toArray();
            if (! $decision || ! $facts || count($aliases) !== 1 || count($assignments) !== 1
                || $aliases[0]['identifier_value_normalized'] !== $pin['university_id'] || $aliases[0]['identifier_value'] !== $pin['university_id']
                || ! isset($aliases[0]['verified_at']) || isset($aliases[0]['retired_at']) || ($aliases[0]['evidence_ref'] ?? null) !== $pin['last_result']
                || $facts['universityId'] !== $pin['university_id'] || $facts['programId'] !== $pin['program_id']
                || $assignments[0]['program_id'] !== $facts['programId'] || $assignments[0]['year_level'] !== $facts['year']
                || $assignments[0]['classification'] !== $facts['classification'] || ($assignments[0]['evidence_ref'] ?? null) !== $pin['last_result']
                || $assignments[0]['authorized_by'] !== $decision['reviewed_by']) {
                throw new SecurityStateUnavailable('Verified facts differ from the accepted decision.');
            }
        }
        if ($pin['canonical_id'] !== $id) {
            $retired = $this->access->db()->selectCollection('student_identifiers')->findOne(['student_id' => $id, 'identifier_type' => 'retired_system_id', 'identifier_value' => $pin['system_id'], 'is_current' => false, 'retired_at' => ['$exists' => true]], ['session' => $tx]);
            $issuer = $this->access->authority()->selectCollection('system_ids_v1')->findOne(['_id' => $id, 'system_id' => $pin['system_id'], 'state' => 'retired'], ['session' => $tx]);
            if (! $retired || ! $issuer) {
                throw new SecurityStateUnavailable('Retired System ID provenance unavailable.');
            }
        }

        return $pin;
    }

    public function bump(mixed $pin, array $changes, Session $tx): mixed
    {
        $set = $changes + ['revision' => new Int64((int) (string) $pin['revision'] + 1)];
        $r = $this->access->authority()->selectCollection('identity_subjects_v1')->updateOne(['_id' => $pin['_id'], 'revision' => $pin['revision']], ['$set' => $set], ['session' => $tx]);
        abort_unless($r->getMatchedCount() === 1, 409);
        $next = $this->access->authority()->selectCollection('identity_subjects_v1')->findOne(['_id' => $pin['_id']], ['session' => $tx]);
        $r = $this->access->db()->selectCollection('users')->updateOne(['_id' => $pin['_id'], 'identity_revision' => $pin['revision']], ['$set' => [
            'identity_revision' => $next['revision'], 'identity_state' => $next['status'], 'identity_conflict' => $next['blocked'], 'canonical_student_id' => $next['canonical_id'], 'academic_identity_verified' => $next['verified'],
        ]], ['session' => $tx]);
        abort_unless($r->getMatchedCount() === 1, 409);

        return $next;
    }

    public function bundle(array $refs, string $student, string $program, string $risk, Session $tx, bool $lock = true): array
    {
        abort_unless(count($refs) >= 2 && count($refs) <= 6 && count(array_unique($refs)) === count($refs), 422);
        $heightened = $this->access->authority()->selectCollection('identity_evidence_v1')->findOne(['student_id' => $student, 'program_id' => $program, 'kind' => 'heightened_university_id', 'authorized' => true, '$expr' => ['$gt' => ['$expires_at', '$$NOW']]], ['session' => $tx]);
        abort_if($heightened && $risk !== 'heightened', 422);
        $rows = [];
        $kinds = [];
        $sources = [];
        $facts = null;
        foreach ($refs as $ref) {
            abort_unless(is_string($ref) && Str::isUuid($ref), 422);
            $row = $this->access->authority()->selectCollection('identity_evidence_v1')->findOne(['_id' => $ref, 'student_id' => $student, 'program_id' => $program, 'authorized' => true, '$expr' => ['$gt' => ['$expires_at', '$$NOW']]], ['session' => $tx]);
            abort_if(! $row, 422);
            abort_unless(in_array($row['kind'], ['university_id', 'heightened_university_id', 'cor', 'approved_equivalent', 'academic_source', 'heightened_review'], true) && str_starts_with($row['university_id'], 'SYN-'), 422);
            $key = [$row['university_id'], $row['person_key'], $row['canonical_student_id']];
            abort_unless($facts === null || $facts === $key, 422);
            $facts = $key;
            $kinds[] = $row['kind'];
            $sources[] = $row['source_id'];
            if ($lock) {
                $filter = (array) $row;
                unset($filter['usage_revision']);
                $filter['$expr'] = ['$gt' => ['$expires_at', '$$NOW']];
                $r = $this->access->authority()->selectCollection('identity_evidence_v1')->updateOne($filter, ['$inc' => ['usage_revision' => new Int64(1)]], ['session' => $tx]);
                abort_unless($r->getMatchedCount() === 1, 409);
            }
            $rows[] = $row;
        }
        abort_unless(count(array_unique($sources)) === count($sources) && array_intersect($kinds, ['university_id', 'heightened_university_id', 'cor', 'approved_equivalent']) && in_array('academic_source', $kinds, true), 422);
        if ($risk === 'heightened') {
            abort_unless(in_array('heightened_review', $kinds, true), 422);
        }
        foreach ($rows as $row) {
            if ($row['kind'] === 'academic_source') {
                $academic = $row;
            }
        }

        return ['universityId' => $facts[0], 'personKey' => $facts[1], 'canonicalId' => $facts[2], 'year' => $academic['year_level'], 'classification' => $academic['classification'], 'rows' => $rows];
    }

    public function freshEvidence(array $rows, Session $tx): void
    {
        $now = $this->access->now();
        foreach ($rows as $row) {
            abort_unless((int) (string) $row['expires_at'] > (int) (string) $now, 409);
            $filter = (array) $row;
            unset($filter['usage_revision']);
            $filter['$expr'] = ['$gt' => ['$expires_at', '$$NOW']];
            $r = $this->access->authority()->selectCollection('identity_evidence_v1')->updateOne($filter, ['$inc' => ['usage_revision' => new Int64(1)]], ['session' => $tx]);
            abort_unless($r->getMatchedCount() === 1, 409);
        }
    }

    public function lockProgram(string $program, int $year, Session $tx): void
    {
        $r = $this->access->authority()->selectCollection('academic_catalogue')->updateOne([
            '_id' => config('synthetic_m1.notice_namespace', 'runtime'), 'programDepartments.'.$program => ['$type' => 'string'], 'yearLevels' => $year,
        ], ['$inc' => ['admission_revision' => 1]], ['session' => $tx]);
        abort_unless($r->getMatchedCount() === 1, 409);
    }
}
