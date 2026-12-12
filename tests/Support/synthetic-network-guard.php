<?php

declare(strict_types=1);
use MongoDB\BSON\Binary;
use MongoDB\BSON\Document;
use MongoDB\BSON\UTCDateTime;

/** Test-only wire guard; no sockets, persistence or application runtime binding. */
function syntheticNetworkRequest(string $frame, string $id, array $business = []): array
{
    $op = unpack('V', substr($frame, 12, 4))[1];
    $documents = null;
    $sequenceName = null;
    if ($op === 2013) {
        if (unpack('V', substr($frame, 16, 4))[1] !== 0 || ord($frame[20]) !== 0) {
            throw new RuntimeException('Unsupported message flags or body.');
        }
        $offset = 21;
        $length = unpack('V', substr($frame, $offset, 4))[1];
        $doc = Document::fromBSON(substr($frame, $offset, $length))->toPHP(['root' => 'array', 'document' => 'array', 'array' => 'array']);
        $offset += $length;
        while ($offset < strlen($frame)) {
            if (ord($frame[$offset++]) !== 1 || $documents !== null) {
                throw new RuntimeException('Unsupported section.');
            }
            $size = unpack('V', substr($frame, $offset, 4))[1];
            $end = $offset + $size;
            if ($size < 5 || $end > strlen($frame)) {
                throw new RuntimeException('Invalid sequence.');
            }
            $offset += 4;
            $nameEnd = strpos($frame, "\0", $offset);
            if ($nameEnd === false || ! in_array(substr($frame, $offset, $nameEnd - $offset), ['documents', 'updates'], true)) {
                throw new RuntimeException('Unsupported sequence.');
            }
            $sequenceName = substr($frame, $offset, $nameEnd - $offset);
            $offset = $nameEnd + 1;
            $documents = [];
            while ($offset < $end) {
                $length = unpack('V', substr($frame, $offset, 4))[1];
                if ($length < 5 || $offset + $length > $end) {
                    throw new RuntimeException('Invalid sequence document.');
                }
                $documents[] = Document::fromBSON(substr($frame, $offset, $length))->toPHP(['root' => 'array', 'document' => 'array', 'array' => 'array']);
                $offset += $length;
            }
        }
        if ($documents !== null) {
            if (array_key_exists($sequenceName, $doc)) {
                throw new RuntimeException('Duplicate document source.');
            }
            $doc[$sequenceName] = $documents;
        }
    } elseif ($op === 2004) {
        $end = strpos($frame, "\0", 20);
        if ($end === false || substr($frame, 20, $end - 20) !== 'admin.$cmd') {
            throw new RuntimeException('Query namespace refused.');
        }
        $offset = $end + 9;
        $length = unpack('V', substr($frame, $offset, 4))[1];
        if ($offset + $length !== strlen($frame)) {
            throw new RuntimeException('Trailing query bytes.');
        }
        $doc = Document::fromBSON(substr($frame, $offset, $length))->toPHP(['root' => 'array', 'document' => 'array', 'array' => 'array']);
        $doc['$db'] ??= 'admin';
    } else {
        throw new RuntimeException('Request opcode refused.');
    }
    $command = array_key_first($doc);
    if ($business !== [] && ($doc['$db'] ?? null) !== 'admin') {
        return syntheticBusinessNetworkCommand($doc, $id, $business);
    }
    if (($doc['$db'] ?? null) === 'admin') {
        if (! in_array($command, ['hello', 'isMaster', 'ismaster', 'ping', 'commitTransaction', 'abortTransaction', 'endSessions'], true)) {
            throw new RuntimeException('Admin command refused.');
        }
    } elseif (($doc['$db'] ?? null) !== 'studentity_synthetic_m1_security' || $command !== 'insert' || $doc['insert'] !== 'network_fault_probes') {
        throw new RuntimeException('Namespace refused.');
    }
    if ($documents !== null && ($command !== 'insert' || $sequenceName !== 'documents')) {
        throw new RuntimeException('Unexpected documents.');
    }
    if ($command === 'insert') {
        if (! is_array($doc['documents'] ?? null) || count($doc['documents']) !== 1) {
            throw new RuntimeException('Fixture count refused.');
        }
        foreach ($doc['documents'] as $document) {
            if (! in_array($document['_id'] ?? null, [$id, $id.':audit'], true) || ($document['synthetic'] ?? null) !== true || count($document) !== 2) {
                throw new RuntimeException('Fixture refused.');
            }
        }
    }

    return $doc;
}

/** Closed test profile for notice acknowledgment, identity review, and recovery commit operations. */
function syntheticBusinessNetworkCommand(array $doc, string $id, array $business): array
{
    $command = array_key_first($doc);
    $db = $doc['$db'] ?? null;
    $collection = $doc[$command] ?? null;
    $security = 'studentity_synthetic_m1_security';
    $authority = 'studentity_synthetic_m1_authority';
    if (in_array($db, [$security, $authority], true) && $command === 'hello' && ! isset($doc['documents'], $doc['updates'])) {
        return $doc;
    }

    $allowedUsers = array_values(array_filter(array_unique([$id, $business['student'] ?? null])));
    $allowedCases = array_values(array_filter(array_unique([$id, $business['case'] ?? null])));
    $allowedNotices = $business['notices'] ?? [];
    $allowedEmails = $business['email'] ?? [];
    $allowedEvidence = array_values(array_filter(array_unique(array_merge([$id], $allowedNotices, $business['evidence'] ?? []))));
    $allowedAppointments = array_values(array_filter(array_unique(array_merge([$id], $business['appointments'] ?? []))));
    $allowedAssertions = array_values(array_filter(array_unique(array_merge([$id], $business['assertions'] ?? []))));

    $owners = [
        $security => [
            'users' => ['_id' => $allowedUsers],
            'user_sessions' => ['user_id' => $allowedUsers],
            'role_grants' => ['user_id' => $allowedUsers],
            'credentials' => ['user_id' => $allowedUsers],
            'user_emails' => ['user_id' => $allowedUsers, 'email_normalized' => $allowedEmails],
            'identity_verifications' => ['student_id' => $allowedUsers],
            'student_identifiers' => ['student_id' => $allowedUsers],
            'program_assignments' => ['student_id' => $allowedUsers],
            'official_notice_versions' => ['_id' => $allowedEvidence],
            'notice_acknowledgments' => ['user_id' => $allowedUsers],
            'recovery_cases' => ['_id' => $allowedCases],
            'duplicate_cases' => ['_id' => $allowedCases, 'case_id' => $allowedCases],
            'auth_challenges' => ['user_id' => $allowedUsers],
        ],
        $authority => [
            'accounts' => ['_id' => $allowedUsers],
            'sessions' => ['_id' => [$business['digest'] ?? ''], 'user' => $allowedUsers],
            'notices' => ['_id' => array_merge([$id.':privacy_notice', $id.':terms'], $allowedEvidence)],
            'identity_subjects_v1' => ['_id' => $allowedUsers],
            'identity_decisions_v1' => ['student_id' => $allowedUsers],
            'identity_claims_v1' => ['_id' => ($business['claims'] ?? [])],
            'identity_evidence_v1' => ['_id' => $allowedEvidence, 'student_id' => $allowedUsers],
            'academic_catalogue' => ['_id' => $allowedUsers],
            'lost_email_recoveries_v1' => ['_id' => $allowedCases, 'user_id' => $allowedUsers],
            'privileged_intakes_v1' => ['_id' => $allowedCases, 'target_id' => $allowedUsers],
            'privileged_evidence_v1' => ['_id' => $allowedEvidence, 'target_id' => $allowedUsers],
            'custodian_appointments_v1' => ['_id' => $allowedAppointments],
            'custodian_assertions_v1' => ['_id' => $allowedAssertions, 'case_id' => $allowedCases],
            'privileged_recoveries_v1' => ['_id' => $allowedCases],
            'recovery_mailbox_v1' => ['case_id' => $allowedCases],
            'recovery_completion_receipts_v1' => ['case_id' => $allowedCases, 'user_id' => $allowedUsers],
            'mfa_credentials_v1' => ['_id' => $allowedUsers],
            'mfa_enrollments_v1' => ['user_id' => $allowedUsers],
            'authentication_challenges_v1' => ['user_id' => $allowedUsers],
            'mfa_bootstrap_permits_v1' => ['_id' => $allowedUsers],
            'identity_cases_v1' => ['_id' => $allowedCases],
        ],
    ];

    if ($command === 'insert' && $db === $security && $collection === 'audit_events') {
        if (count($doc['documents'] ?? []) !== 1) {
            throw new RuntimeException('Audit batch refused.');
        }
        $row = $doc['documents'][0];
        if (($row['actor_user_id'] ?? null) === $id && ($row['action'] ?? null) === 'authentication.decision' && ($row['event_redacted'] ?? null) === ['allowed' => false] && ($row['target_type'] ?? null) === 'account' && ! isset($row['target_id'])) {
            return $doc;
        }
        $actor = $row['actor_user_id'] ?? null;
        $target = $row['target_id'] ?? null;
        $ability = $row['event_redacted']['ability'] ?? null;
        $allowedAbilities = [
            'student.read', 'notice.acknowledge', 'identity.review',
            'recovery.request', 'recovery.decision', 'recovery.email_start',
            'recovery.email_verified', 'recovery.complete',
            'privileged_recovery.custodian', 'privileged_recovery.enroll', 'privileged_recovery.complete',
            'authentication.decision',
        ];
        $validActor = ($actor === $id || in_array($actor, $allowedUsers, true) || ($actor === null && ($row['target_type'] ?? null) === 'privileged_recovery'));
        $validTarget = in_array($target, array_merge([$id], $allowedUsers, $allowedCases, $allowedNotices), true);
        if (! $validActor || ($row['action'] ?? null) !== 'authorization.decision'
            || ! in_array($ability, $allowedAbilities, true)
            || ! $validTarget) {
            throw new RuntimeException('Audit ownership refused.');
        }

        return $doc;
    }

    if (! is_string($collection) || ! isset($owners[$db][$collection]) || ! in_array($command, ['find', 'update', 'insert', 'findAndModify'], true)) {
        throw new RuntimeException('Business namespace/command refused.');
    }

    $caseIds = $allowedCases;
    $userIds = $allowedUsers;
    $claims = $business['claims'] ?? [];
    $protected = [
        'user_id' => $userIds, 'student_id' => $userIds, 'target_user_id' => $userIds,
        'target_id' => $userIds, 'user' => $userIds, 'canonical_id' => $userIds, 'canonical_student_id' => $userIds,
        'reviewed_by' => $userIds, 'authorized_by' => $userIds,
        'case_id' => $collection === 'identity_claims_v1' ? [...$caseIds, ''] : $caseIds,
        'claim_id' => $claims, 'email_normalized' => $allowedEmails,
    ];
    $assertMembers = static function (mixed $members) use ($collection, $userIds): void {
        if (! in_array($collection, ['duplicate_cases', 'identity_cases_v1'], true)
            || ! is_array($members) || ! array_is_list($members) || $members === []) {
            throw new RuntimeException('Member ownership refused.');
        }
        foreach ($members as $member) {
            $owner = $collection === 'duplicate_cases' && is_array($member) ? ($member['student_id'] ?? null) : $member;
            if (! is_string($owner) || ! in_array($owner, $userIds, true)) {
                throw new RuntimeException('Member ownership refused.');
            }
        }
    };
    $assertDocument = static function (mixed $row) use ($owners, $db, $collection, $caseIds, $userIds, $protected, $assertMembers): void {
        if (! is_array($row) || $row === []) {
            throw new RuntimeException('Document ownership refused.');
        }
        $required = match ($collection) {
            'recovery_cases' => ['_id' => $caseIds, 'target_user_id' => $userIds],
            'duplicate_cases', 'identity_cases_v1' => ['_id' => $caseIds],
            default => $owners[$db][$collection],
        };
        foreach ($required as $field => $values) {
            if (! is_string($row[$field] ?? null) || ! in_array($row[$field], $values, true)) {
                throw new RuntimeException('Document ownership refused.');
            }
        }
        foreach ($protected as $field => $values) {
            if (array_key_exists($field, $row) && (! is_string($row[$field]) || ! in_array($row[$field], $values, true))) {
                throw new RuntimeException('Document ownership override refused.');
            }
        }
        if (in_array($collection, ['duplicate_cases', 'identity_cases_v1'], true) || array_key_exists('members', $row)) {
            $assertMembers($row['members'] ?? null);
        }
    };
    if ($command === 'insert') {
        $allowedInsertCollections = [
            'identity_verifications', 'student_identifiers', 'program_assignments',
            'identity_decisions_v1', 'recovery_cases', 'lost_email_recoveries_v1',
            'privileged_recoveries_v1', 'recovery_mailbox_v1', 'recovery_completion_receipts_v1', 'user_emails', 'credentials',
            'duplicate_cases', 'identity_cases_v1',
        ];
        if (! in_array($collection, $allowedInsertCollections, true)
            || ! is_array($doc['documents'] ?? null) || ! array_is_list($doc['documents']) || $doc['documents'] === []) {
            throw new RuntimeException('Insert collection or batch refused.');
        }
        foreach ($doc['documents'] as $row) {
            $assertDocument($row);
        }

        return $doc;
    }

    if ($command === 'findAndModify') {
        if (! in_array($collection, ['lost_email_recoveries_v1', 'privileged_recoveries_v1', 'custodian_assertions_v1'], true)
            || ($doc['remove'] ?? false) !== false || ($doc['upsert'] ?? false) !== false) {
            throw new RuntimeException('findAndModify command refused.');
        }
    }
    $query = $command === 'find' ? ($doc['filter'] ?? []) : ($command === 'findAndModify' ? ($doc['query'] ?? []) : ($doc['updates'][0]['q'] ?? []));
    if ($owners[$db][$collection] !== []) {
        $matched = false;
        foreach ($owners[$db][$collection] as $key => $values) {
            $val = $query[$key] ?? null;
            if (is_array($val) && array_keys($val) === ['$in'] && is_array($val['$in']) && array_is_list($val['$in']) && $val['$in'] !== [] && array_all($val['$in'], static fn ($item) => is_string($item) && in_array($item, $values, true))) {
                $matched = true;
                break;
            }
            if (in_array($val, $values, true)) {
                $matched = true;
                break;
            }
        }
        if (! $matched) {
            throw new RuntimeException('Business owner refused.');
        }
    }

    if ($command === 'update' && ($doc['updates'][0]['upsert'] ?? false) !== false) {
        if (($doc['updates'][0]['upsert'] ?? null) !== true) {
            throw new RuntimeException('Upsert type refused.');
        }
        // MongoDB copies equality predicates into new upsert documents. Only
        // these two closed service queries/payloads may create through update.
        if ($collection === 'notice_acknowledgments') {
            if (count($query) !== 2 || array_diff(array_keys($query), ['user_id', 'notice_version_id']) !== []
                || ! is_string($query['user_id'] ?? null) || ! in_array($query['user_id'], $userIds, true)
                || ! is_string($query['notice_version_id'] ?? null) || ! in_array($query['notice_version_id'], $allowedNotices, true)) {
                throw new RuntimeException('Acknowledgment upsert query refused.');
            }
        } elseif ($collection === 'identity_claims_v1') {
            $change = $doc['updates'][0]['u'] ?? [];
            $payload = $change['$setOnInsert'] ?? [];
            if (array_keys($query) !== ['_id'] || ! is_string($query['_id']) || ! in_array($query['_id'], $claims, true)
                || array_keys($change) !== ['$setOnInsert'] || ! is_array($payload) || count($payload) !== 3
                || array_diff(array_keys($payload), ['university_id', 'canonical_id', 'case_id']) !== []
                || ! is_string($payload['university_id'] ?? null) || hash('sha256', $payload['university_id']) !== $query['_id']
                || ! is_string($payload['canonical_id'] ?? null) || ! in_array($payload['canonical_id'], $userIds, true)
                || ($payload['case_id'] ?? null) !== '') {
                throw new RuntimeException('Identity claim upsert refused.');
            }
        } else {
            throw new RuntimeException('Upsert collection refused.');
        }
    }
    if (in_array($command, ['update', 'findAndModify'], true)) {
        $change = match ($command) {
            'findAndModify' => $doc['update'] ?? null,
            default => $doc['updates'][0]['u'] ?? null,
        };
        if (! is_array($change) || $change === [] || array_is_list($change)) {
            throw new RuntimeException('Mutation payload refused.');
        }
        if (! str_starts_with((string) array_key_first($change), '$')) {
            if (! in_array($collection, ['recovery_cases', 'duplicate_cases', 'identity_cases_v1', 'mfa_credentials_v1'], true) || ($doc['updates'][0]['upsert'] ?? false) !== false || ($doc['updates'][0]['multi'] ?? false) !== false) {
                throw new RuntimeException('Replacement collection refused.');
            }
            $assertDocument($change);
            if (is_string($query['_id'] ?? null) && ($change['_id'] ?? null) !== $query['_id']) {
                throw new RuntimeException('Replacement identity refused.');
            }
        } else {
            foreach ($change as $operator => $payload) {
                if (! in_array($operator, ['$set', '$setOnInsert', '$unset', '$inc'], true) || ! is_array($payload)) {
                    throw new RuntimeException('Mutation operator refused.');
                }
                foreach ($payload as $path => $value) {
                    $field = explode('.', (string) $path)[0];
                    if ($field === '_id' && ! ($collection === 'notice_acknowledgments' && $operator === '$setOnInsert' && $path === '_id')) {
                        throw new RuntimeException('Identity mutation refused.');
                    }
                    if ($field === 'members') {
                        if ($path !== $field || ! in_array($operator, ['$set', '$setOnInsert'], true)) {
                            throw new RuntimeException('Member mutation refused.');
                        }
                        $assertMembers($value);
                    }
                    if (array_key_exists($field, $protected)
                        && ($path !== $field || ! in_array($operator, ['$set', '$setOnInsert'], true)
                            || ! is_string($value) || ! in_array($value, $protected[$field], true))) {
                        throw new RuntimeException('Mutation ownership override refused.');
                    }
                }
            }
        }
    }
    if ($command === 'update') {
        if (count($doc['updates'] ?? []) !== 1) {
            throw new RuntimeException('Business update count refused.');
        }
        $updateSpec = $doc['updates'][0];
        $isMulti = $updateSpec['multi'] ?? false;
        $change = $updateSpec['u'] ?? [];

        if ($db === $security && $collection === 'notice_acknowledgments') {
            if (! in_array($query['notice_version_id'] ?? null, $allowedNotices, true) || array_keys($change) !== ['$setOnInsert']) {
                throw new RuntimeException('Acknowledgment update refused.');
            }
            $payload = $change['$setOnInsert'];
            if (! is_array($payload) || count($payload) !== 4
                || array_diff(array_keys($payload), ['_id', 'acknowledged_at', 'schema_version', 'evidence_digest']) !== []
                || ! is_string($payload['_id'] ?? null) || ! preg_match('/\A[a-f0-9-]{36}\z/D', $payload['_id'])
                || ($payload['schema_version'] ?? null) !== 1 || ! ($payload['acknowledged_at'] ?? null) instanceof UTCDateTime
                || ! ($payload['evidence_digest'] ?? null) instanceof Binary
                || strlen($payload['evidence_digest']->getData()) !== 32 || ($updateSpec['upsert'] ?? false) !== true) {
                throw new RuntimeException('Acknowledgment payload refused.');
            }
        } else {
            if ($isMulti) {
                $allowedMultiCollections = ['user_sessions', 'sessions', 'credentials', 'user_emails', 'auth_challenges', 'authentication_challenges_v1', 'mfa_enrollments_v1'];
                if (! in_array($collection, $allowedMultiCollections, true)) {
                    throw new RuntimeException('Multi update refused.');
                }
            }
            if ($collection === 'users' && (isset($change['$set']['kind']) || ($updateSpec['upsert'] ?? false) !== false)) {
                throw new RuntimeException('Role escalation or upsert refused.');
            }
        }
    }

    return $doc;
}

/** Exact test fault targets; invoked only AFTER syntheticNetworkRequest has admitted the wire frame. */
function syntheticNetworkStallTarget(string $mode, array $doc): bool
{
    $command = array_key_first($doc);
    $db = $doc['$db'] ?? 'admin';

    return match ($mode) {
        'stall_handshake' => $db === 'admin' && in_array($command, ['hello', 'isMaster', 'ismaster'], true),
        'stall_before_commit' => $db === 'admin' && $command === 'commitTransaction',
        'stall_authority_read' => $db === 'studentity_synthetic_m1_authority' && $command === 'find' && $doc['find'] === 'accounts',
        'stall_delivery_read' => $db === 'studentity_synthetic_m1_authority' && $command === 'find' && $doc['find'] === 'recovery_mailbox_v1',
        'stall_receipt_read' => $db === 'studentity_synthetic_m1_authority' && $command === 'find' && $doc['find'] === 'recovery_completion_receipts_v1',
        'stall_delivery_insert' => $db === 'studentity_synthetic_m1_authority' && $command === 'insert' && $doc['insert'] === 'recovery_mailbox_v1',
        default => false,
    };
}
