<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

require_once __DIR__.'/../Support/synthetic-network-guard.php';

/** Pure packet validation: no process, socket or database is used. */
final class SyntheticM1GuardOwnershipTest extends TestCase
{
    private const ACTOR = '11111111-1111-4111-8111-111111111111';

    private const STUDENT = '22222222-2222-4222-8222-222222222222';

    private const CASE_ID = '33333333-3333-4333-8333-333333333333';

    private const OTHER = '99999999-9999-4999-8999-999999999999';

    private const SECURITY = 'studentity_synthetic_m1_security';

    private const AUTHORITY = 'studentity_synthetic_m1_authority';

    private static function profile(): array
    {
        return ['student' => self::STUDENT, 'case' => self::CASE_ID, 'digest' => str_repeat('a', 64),
            'notices' => [self::ACTOR, self::STUDENT], 'email' => ['synthetic@example.invalid'],
            'claims' => [str_repeat('c', 64)]];
    }

    #[DataProvider('insertRows')]
    public function test_insert_rejects_foreign_owner(string $db, string $collection, array $row, string $owner, mixed $foreign): void
    {
        $doc = ['insert' => $collection, 'documents' => [$row], '$db' => $db];
        self::assertSame($doc, syntheticBusinessNetworkCommand($doc, self::ACTOR, self::profile()));
        $doc['documents'][0][$owner] = $foreign;
        $this->expectException(RuntimeException::class);
        syntheticBusinessNetworkCommand($doc, self::ACTOR, self::profile());
    }

    #[DataProvider('insertRows')]
    public function test_insert_rejects_missing_owner(string $db, string $collection, array $row, string $owner, mixed $foreign): void
    {
        unset($row[$owner]);
        $this->expectException(RuntimeException::class);
        syntheticBusinessNetworkCommand(['insert' => $collection, 'documents' => [$row], '$db' => $db], self::ACTOR, self::profile());
    }

    #[DataProvider('insertRows')]
    public function test_every_batch_document_must_be_owned(string $db, string $collection, array $row, string $owner, mixed $foreign): void
    {
        $bad = $row;
        $bad[$owner] = $foreign;
        $this->expectException(RuntimeException::class);
        syntheticBusinessNetworkCommand(['insert' => $collection, 'documents' => [$row, $bad], '$db' => $db], self::ACTOR, self::profile());
    }

    public static function insertRows(): array
    {
        return [
            'identity_verifications' => [self::SECURITY, 'identity_verifications', ['student_id' => self::STUDENT, 'reviewed_by' => self::ACTOR], 'student_id', self::OTHER],
            'student_identifiers' => [self::SECURITY, 'student_identifiers', ['student_id' => self::STUDENT], 'student_id', self::OTHER],
            'program_assignments' => [self::SECURITY, 'program_assignments', ['student_id' => self::STUDENT, 'authorized_by' => self::ACTOR], 'student_id', self::OTHER],
            'identity_decisions' => [self::AUTHORITY, 'identity_decisions_v1', ['student_id' => self::STUDENT], 'student_id', self::OTHER],
            'recovery_cases' => [self::SECURITY, 'recovery_cases', ['_id' => self::CASE_ID, 'target_user_id' => self::STUDENT], 'target_user_id', self::OTHER],
            'lost_email' => [self::AUTHORITY, 'lost_email_recoveries_v1', ['_id' => self::CASE_ID, 'user_id' => self::STUDENT], 'user_id', self::OTHER],
            'privileged_recoveries' => [self::AUTHORITY, 'privileged_recoveries_v1', ['_id' => self::CASE_ID], '_id', self::OTHER],
            'mailbox' => [self::AUTHORITY, 'recovery_mailbox_v1', ['case_id' => self::CASE_ID], 'case_id', self::OTHER],
            'user_emails' => [self::SECURITY, 'user_emails', ['user_id' => self::STUDENT, 'email_normalized' => 'synthetic@example.invalid'], 'user_id', self::OTHER],
            'completion_receipts' => [self::AUTHORITY, 'recovery_completion_receipts_v1', ['case_id' => self::CASE_ID, 'user_id' => self::STUDENT], 'user_id', self::OTHER],
            'credentials' => [self::SECURITY, 'credentials', ['user_id' => self::STUDENT], 'user_id', self::OTHER],
            'duplicate_cases' => [self::SECURITY, 'duplicate_cases', ['_id' => self::CASE_ID, 'members' => [['student_id' => self::STUDENT]]], 'members', [['student_id' => self::OTHER]]],
            'identity_cases' => [self::AUTHORITY, 'identity_cases_v1', ['_id' => self::CASE_ID, 'members' => [self::STUDENT]], 'members', [self::OTHER]],
        ];
    }

    public function test_owned_in_predicate_is_accepted(): void
    {
        $doc = ['find' => 'users', 'filter' => ['_id' => ['$in' => [self::ACTOR, self::STUDENT]]], '$db' => self::SECURITY];
        self::assertSame($doc, syntheticBusinessNetworkCommand($doc, self::ACTOR, self::profile()));
    }

    public function test_declared_claim_upsert_is_accepted(): void
    {
        $university = 'SYN-OWNED-UNIVERSITY';
        $claim = hash('sha256', $university);
        $profile = self::profile();
        $profile['claims'] = [$claim];
        $doc = ['update' => 'identity_claims_v1', 'updates' => [['q' => ['_id' => $claim],
            'u' => ['$setOnInsert' => ['university_id' => $university, 'canonical_id' => self::STUDENT, 'case_id' => '']], 'upsert' => true]], '$db' => self::AUTHORITY];
        self::assertSame($doc, syntheticBusinessNetworkCommand($doc, self::ACTOR, $profile));
    }

    #[DataProvider('escapePackets')]
    public function test_query_and_mutation_ownership_escapes_are_rejected(array $packet): void
    {
        $this->expectException(RuntimeException::class);
        syntheticBusinessNetworkCommand($packet, self::ACTOR, self::profile());
    }

    public static function escapePackets(): array
    {
        $update = static fn (array $change): array => ['update' => 'credentials', 'updates' => [['q' => ['user_id' => self::STUDENT], 'u' => $change]], '$db' => self::SECURITY];

        return [
            'foreign_in' => [['find' => 'users', 'filter' => ['_id' => ['$in' => [self::OTHER]]], '$db' => self::SECURITY]],
            'mixed_in' => [['find' => 'users', 'filter' => ['_id' => ['$in' => [self::ACTOR, self::OTHER]]], '$db' => self::SECURITY]],
            'empty_in' => [['find' => 'users', 'filter' => ['_id' => ['$in' => []]], '$db' => self::SECURITY]],
            'operator_in' => [['find' => 'users', 'filter' => ['_id' => ['$in' => [['$ne' => self::OTHER]]]], '$db' => self::SECURITY]],
            'unbound_claim' => [['find' => 'identity_claims_v1', 'filter' => ['_id' => str_repeat('f', 64)], '$db' => self::AUTHORITY]],
            'fake_replace' => [['replace' => 'recovery_cases', 'replaces' => [['q' => ['_id' => self::CASE_ID], '$set' => ['status' => 'closed']]], '$db' => self::SECURITY]],
            'empty_insert' => [['insert' => 'credentials', 'documents' => [], '$db' => self::SECURITY]],
            'set_owner' => [$update(['$set' => ['user_id' => self::OTHER]])],
            'set_insert_owner' => [$update(['$setOnInsert' => ['user_id' => self::OTHER]])],
            'unset_owner' => [$update(['$unset' => ['user_id' => '']])],
            'rename_owner' => [$update(['$rename' => ['user_id' => 'old_user']])],
            'pipeline_owner' => [$update([['$set' => ['user_id' => self::OTHER]]])],
            'replacement_owner' => [['update' => 'recovery_cases', 'updates' => [['q' => ['_id' => self::CASE_ID], 'u' => ['_id' => self::CASE_ID, 'target_user_id' => self::OTHER]]], '$db' => self::SECURITY]],
            'find_modify_owner' => [['findAndModify' => 'lost_email_recoveries_v1', 'query' => ['_id' => self::CASE_ID], 'update' => ['$set' => ['user_id' => self::OTHER]], '$db' => self::AUTHORITY]],
            'find_modify_remove' => [['findAndModify' => 'lost_email_recoveries_v1', 'query' => ['_id' => self::CASE_ID], 'remove' => true, '$db' => self::AUTHORITY]],
            'conflicting_insert_owner' => [['insert' => 'user_emails', 'documents' => [['user_id' => self::OTHER, 'email_normalized' => 'synthetic@example.invalid']], '$db' => self::SECURITY]],
            'email_upsert_query' => [['update' => 'user_emails', 'updates' => [['q' => ['email_normalized' => 'synthetic@example.invalid', 'user_id' => self::OTHER], 'u' => ['$set' => ['is_current' => false]], 'upsert' => true]], '$db' => self::SECURITY]],
            'case_upsert_query' => [['update' => 'recovery_cases', 'updates' => [['q' => ['_id' => self::CASE_ID, 'target_user_id' => self::OTHER], 'u' => ['$set' => ['status' => 'open']], 'upsert' => true]], '$db' => self::SECURITY]],
            'claim_upsert_query' => [['update' => 'identity_claims_v1', 'updates' => [['q' => ['_id' => str_repeat('c', 64), 'target_user_id' => self::OTHER], 'u' => ['$setOnInsert' => ['canonical_id' => self::STUDENT, 'case_id' => '']], 'upsert' => true]], '$db' => self::AUTHORITY]],
            'canonical_user_link' => [['update' => 'users', 'updates' => [['q' => ['_id' => self::ACTOR], 'u' => ['$set' => ['canonical_student_id' => self::OTHER]]]], '$db' => self::SECURITY]],
            'canonical_evidence_link' => [['update' => 'identity_evidence_v1', 'updates' => [['q' => ['_id' => self::ACTOR], 'u' => ['$set' => ['canonical_student_id' => self::OTHER]]]], '$db' => self::AUTHORITY]],
            'foreign_insert_case' => [['insert' => 'lost_email_recoveries_v1', 'documents' => [['_id' => self::OTHER, 'user_id' => self::STUDENT]], '$db' => self::AUTHORITY]],
        ];
    }
}
