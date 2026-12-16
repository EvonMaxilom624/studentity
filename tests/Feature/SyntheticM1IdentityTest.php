<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Authentication\Totp;
use App\Domain\Security\AccessDecision;
use App\Domain\Security\AuthorizationContext;
use App\Domain\Security\ResourceScope;
use App\Domain\Security\SecurityStateUnavailable;
use App\Infrastructure\Security\AccessDecisionAuditRecorder;
use App\Infrastructure\SyntheticM1\SyntheticAccountState;
use App\Infrastructure\SyntheticM1\SyntheticDuplicateService;
use App\Infrastructure\SyntheticM1\SyntheticIdentityRegistry;
use App\Infrastructure\SyntheticM1\SyntheticIdentityService;
use App\Infrastructure\SyntheticM1\SyntheticMfaCrypto;
use App\Infrastructure\SyntheticM1\SyntheticStaffAccess;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use MongoDB\BSON\Int64;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Client;
use MongoDB\Database;
use MongoDB\Driver\Session;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Support\SyntheticAuthenticatedErrorMatrix;
use Tests\Support\SyntheticM1TestCase;

require_once __DIR__.'/../Support/synthetic-authenticated-matrix.php';

final class SyntheticM1IdentityTest extends SyntheticM1TestCase
{
    use SyntheticAuthenticatedErrorMatrix;

    private array $students = [];

    private array $evidence = [];

    private array $programs = [];

    private array $cases = [];

    private ?string $seed = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['synthetic_m1.mfa_key' => 'base64:'.base64_encode(random_bytes(32)), 'synthetic_m1.authentication_key' => 'base64:'.base64_encode(random_bytes(32))]);
        $one = (string) Str::uuid();
        $two = (string) Str::uuid();
        $this->programs = [$one, $two];
        $this->authority()->selectCollection('academic_catalogue')->insertOne(['_id' => $this->id, 'programDepartments' => (object) [$one => (string) Str::uuid(), $two => (string) Str::uuid()], 'yearLevels' => [1, 2, 3, 4]]);
    }

    private function authority(): Database
    {
        return new Database($this->db->getManager(), 'studentity_synthetic_m1_authority');
    }

    private function csrf(): string
    {
        $r = $this->get('/sanctum/csrf-cookie')->assertNoContent();
        $cookie = $this->cookie($r);
        $row = (new Client(config('synthetic_m1.uri')))->selectDatabase('studentity_synthetic_m1_sessions')->selectCollection('envelopes_v1')->findOne(['_id' => hash('sha256', $cookie)]);

        return json_decode(json_decode(app('encrypter')->decryptString($row['payload']->getData()), true)['payload_json'], true)['_token'];
    }

    private function actor(string $kind = 'coordinator', ?string $program = null): void
    {
        $this->db->selectCollection('users')->updateOne(['_id' => $this->id], ['$set' => ['kind' => $kind], '$unset' => ['system_id' => '']]);
        // A fixture may never revoke another account to satisfy the single-admin index.
        if ($kind === 'system_admin' && $this->db->selectCollection('role_grants')->countDocuments(
            ['user_id' => ['$ne' => $this->id], 'role_name' => 'system_admin', 'is_active' => true]
        )) {
            $this->markTestSkipped('Existing active administrator preserved; use an isolated fixture database for admin coverage.');
        }
        $set = ['role_name' => $kind, 'permission_set' => (object) ['account.read' => true, 'student.read' => true, 'identity.review' => true, 'admin.duplicates' => true], 'is_active' => true];
        if ($kind === 'coordinator') {
            $set['program_id'] = $program ?? $this->programs[0];
        } elseif ($kind === 'system_admin') {
            $set['granted_at'] = new UTCDateTime;
        }
        $this->db->selectCollection('role_grants')->updateOne(['user_id' => $this->id], ['$set' => $set]);
        $this->authorizeFixtureState();
        $this->authority()->selectCollection('mfa_bootstrap_permits_v1')->insertOne(['_id' => $this->id, 'state' => 'open', 'generation' => 1, 'expires_at' => new UTCDateTime((time() + 300) * 1000)]);
        $this->signIn();
        $r = $this->postJson('/api/v1/me/mfa-enrollments', ['password' => 'synthetic-password-only', '_token' => $this->csrf()])->assertOk();
        $id = $r->json('challengeId');
        $row = $this->db->selectCollection('auth_challenges')->findOne(['_id' => $id]);
        $cipher = app(SyntheticMfaCrypto::class)->cipher();
        $this->seed = $cipher->open($row['encrypted_secret'], $cipher->keyId, 'synthetic.mfa.enrollment.v1:'.$id.':'.$this->id.':'.hash('sha256', end($this->cookies)));
        $at = iterator_to_array($this->db->command(['hello' => 1]), false)[0]['localTime']->toDateTime()->getTimestamp();
        $this->cookie($this->postJson('/api/v1/me/mfa-enrollments/'.$id.'/confirm', ['oneTimeCode' => Totp::code($this->seed, intdiv($at, 30)), '_token' => $this->csrf()])->assertOk());
    }

    private function student(?string $program = null): string
    {
        $id = (string) Str::uuid();
        $program ??= $this->programs[0];
        $this->students[] = $id;
        $now = new UTCDateTime;
        $this->db->selectCollection('users')->insertOne(['_id' => $id, 'kind' => 'student', 'account_state' => 'provisional', 'system_id' => 'STY-2026-'.strtoupper(substr(str_replace('-', '', $id), 0, 8)), 'security_epoch' => new Int64(0), 'created_at' => $now, 'updated_at' => $now, 'schema_version' => 1, 'academic_identity_verified' => false]);
        $user = $this->db->selectCollection('users')->findOne(['_id' => $id]);
        $this->authority()->selectCollection('system_ids_v1')->insertOne(['_id' => $id, 'system_id' => $user['system_id'], 'intent_fingerprint' => hash('sha256', 'fixture:'.$id), 'state' => 'issued', 'revision' => new Int64(1), 'created_at' => $now]);
        $database = app('db')->connection('mongodb')->getDatabase();
        $tx = $database->getManager()->startSession();
        try {
            $tx->startTransaction();
            $state = new SyntheticAccountState($database);
            $state->bootstrap($state->context($id, $tx), $tx);
            app(SyntheticIdentityRegistry::class)->bootstrap($id, $program, $tx);
            $tx->commitTransaction();
        } finally {
            if ($tx->isInTransaction()) {
                $tx->abortTransaction();
            }$tx->endSession();
        }

        return $id;
    }

    private function attest(string $student, ?string $university = null, ?string $person = null, ?string $canonical = null, bool $heightened = false): array
    {
        $subject = $this->authority()->selectCollection('identity_subjects_v1')->findOne(['_id' => $student]);
        $refs = [];
        foreach ($heightened ? ['university_id', 'academic_source', 'heightened_review'] : ['university_id', 'academic_source'] as $kind) {
            $ref = (string) Str::uuid();
            $refs[] = $ref;
            $this->evidence[] = $ref;
            $this->authority()->selectCollection('identity_evidence_v1')->insertOne(['_id' => $ref, 'student_id' => $student, 'program_id' => $subject['program_id'], 'university_id' => $university ?? 'SYN-U-'.$student, 'person_key' => $person ?? 'SYN-P-'.$student, 'kind' => $kind, 'source_id' => (string) Str::uuid(), 'authorized' => true, 'revision' => new Int64(1), 'expires_at' => new UTCDateTime((time() + 600) * 1000), 'year_level' => 1, 'classification' => 'Incoming Freshman', 'canonical_student_id' => $canonical ?? $student]);
        }

        return $refs;
    }

    private function verify(string $student, array $refs, string $decision = 'verified')
    {
        return $this->postJson('/api/v1/students/'.$student.'/identity-verifications', ['decision' => $decision, 'riskTier' => 'standard', 'universityEvidenceRefs' => $refs, '_token' => $this->csrf()]);
    }

    public function test_manual_verification_links_corroborated_id_without_enrollment_or_certificate_clearance(): void
    {
        $this->actor();
        $id = $this->student();
        $refs = $this->attest($id);
        $this->verify($id, $refs)->assertOk();
        $this->getJson('/api/v1/students/'.$id)->assertOk()->assertJsonPath('identityStatus', 'verified')->assertJsonPath('certificateEligible', false);
        self::assertSame(1, $this->db->selectCollection('identity_verifications')->countDocuments(['student_id' => $id]));
        self::assertSame(1, $this->db->selectCollection('student_identifiers')->countDocuments(['student_id' => $id, 'identifier_type' => 'university_id', 'is_current' => true]));
    }

    public function test_coordinator_cannot_read_or_verify_another_program(): void
    {
        $this->actor();
        $id = $this->student($this->programs[1]);
        $refs = $this->attest($id);
        $this->getJson('/api/v1/students/'.$id)->assertForbidden();
        $this->verify($id, $refs)->assertForbidden();
    }

    public function test_same_official_id_collision_blocks_both_until_admin_review(): void
    {
        $this->actor();
        $one = $this->student();
        $two = $this->student();
        $this->verify($one, $this->attest($one, 'SYN-SHARED-'.$this->id, 'SYN-SAME-PERSON', $one))->assertOk();
        $this->verify($two, $this->attest($two, 'SYN-SHARED-'.$this->id, 'SYN-SAME-PERSON', $one))->assertOk()->assertJsonPath('decision', 'conflict');
        $this->getJson('/api/v1/students/'.$one)->assertOk()->assertJsonPath('identityStatus', 'conflict')->assertJsonPath('certificateEligible', false);
        self::assertSame(1, $this->db->selectCollection('student_identifiers')->countDocuments(['identifier_value' => 'SYN-SHARED-'.$this->id, 'is_current' => true]));
    }

    private function caseFixture(): array
    {
        $one = $this->student();
        $two = $this->student();
        $university = 'SYN-SHARED-'.$this->id;
        $first = $this->attest($one, $university, 'SYN-PERSON', $one, true);
        $second = $this->attest($two, $university, 'SYN-PERSON', $one, true);
        $this->verify($one, array_slice($first, 0, 2))->assertOk();
        $case = $this->verify($two, array_slice($second, 0, 2))->assertOk()->json('caseId');
        $this->cases[] = $case;

        return [$case, $one, $two, array_merge($first, $second)];
    }

    private function preview(string $case, array $refs, string $action = 'merge'): array
    {
        $data = ['action' => $action, 'reason' => 'Synthetic corroborated decision', 'evidenceRefs' => $refs, '_token' => $this->csrf()];
        $p = $this->postJson('/api/v1/admin/duplicate-cases/'.$case.'/preview', $data)->assertOk()->json();

        return [$p, $data];
    }

    public function test_admin_previewed_merge_preserves_system_ids_and_original_record_owners(): void
    {
        $this->actor('system_admin');
        [$case,$one,$two,$refs] = $this->caseFixture();
        $original = $this->db->selectCollection('users')->findOne(['_id' => $two])['system_id'];
        [$preview,$data] = $this->preview($case, $refs);
        $data['impactVersion'] = (string) $preview['version'];
        $this->withHeader('X-Studentity-Preview', $preview['previewToken'])->postJson('/api/v1/admin/duplicate-cases/'.$case.'/decisions', $data)->assertOk();
        self::assertSame($original, $this->db->selectCollection('users')->findOne(['_id' => $two])['system_id']);
        self::assertSame('disabled', $this->db->selectCollection('users')->findOne(['_id' => $two])['account_state']);
        self::assertSame($one, $this->authority()->selectCollection('identity_subjects_v1')->findOne(['_id' => $two])['canonical_id']);
        self::assertSame('merged', $this->db->selectCollection('duplicate_cases')->findOne(['_id' => $case])['status']);
        self::assertSame(1, $this->db->selectCollection('identity_verifications')->countDocuments(['student_id' => $two]));
        $this->withHeader('X-Studentity-Preview', $preview['previewToken'])->postJson('/api/v1/admin/duplicate-cases/'.$case.'/decisions', $data)->assertStatus(409);
    }

    public function test_coordinator_cannot_list_preview_or_decide_global_duplicates(): void
    {
        $this->actor();
        [$case,,,$refs] = $this->caseFixture();
        $this->getJson('/api/v1/admin/duplicate-cases')->assertForbidden();
        $this->postJson('/api/v1/admin/duplicate-cases/'.$case.'/preview', ['action' => 'merge', 'reason' => 'Synthetic reason', 'evidenceRefs' => $refs, '_token' => $this->csrf()])->assertForbidden();
    }

    public function test_unsupported_upload_name_or_uncorroborated_reference_cannot_verify(): void
    {
        $this->actor();
        $id = $this->student();
        $refs = $this->attest($id);
        $this->authority()->selectCollection('identity_evidence_v1')->updateOne(['_id' => $refs[0]], ['$set' => ['kind' => 'uploaded_document']]);
        $this->verify($id, $refs)->assertStatus(422);
        self::assertSame(0, $this->db->selectCollection('identity_verifications')->countDocuments(['student_id' => $id]));
        $this->getJson('/api/v1/students/'.$id)->assertOk()->assertJsonPath('identityStatus', 'provisional');
    }

    public static function invalidEvidence(): array
    {
        return [['missing'], ['expired'], ['revoked'], ['same-source'], ['person-mismatch'], ['heightened-missing']];
    }

    #[DataProvider('invalidEvidence')]
    public function test_invalid_or_incomplete_evidence_never_verifies(string $change): void
    {
        $this->actor();
        $id = $this->student();
        $refs = $this->attest($id);
        if ($change === 'missing') {
            $refs[0] = (string) Str::uuid();
        } elseif ($change === 'expired') {
            $this->authority()->selectCollection('identity_evidence_v1')->updateOne(['_id' => $refs[0]], ['$set' => ['expires_at' => new UTCDateTime(0)]]);
        } elseif ($change === 'revoked') {
            $this->authority()->selectCollection('identity_evidence_v1')->updateOne(['_id' => $refs[0]], ['$set' => ['authorized' => false]]);
        } elseif ($change === 'same-source') {
            $first = $this->authority()->selectCollection('identity_evidence_v1')->findOne(['_id' => $refs[0]]);
            $this->authority()->selectCollection('identity_evidence_v1')->updateOne(['_id' => $refs[1]], ['$set' => ['source_id' => $first['source_id']]]);
        } elseif ($change === 'person-mismatch') {
            $this->authority()->selectCollection('identity_evidence_v1')->updateOne(['_id' => $refs[1]], ['$set' => ['person_key' => 'SYN-OTHER']]);
        }
        $input = ['decision' => 'verified', 'riskTier' => $change === 'heightened-missing' ? 'heightened' : 'standard', 'universityEvidenceRefs' => $refs, '_token' => $this->csrf()];
        $this->postJson('/api/v1/students/'.$id.'/identity-verifications', $input)->assertStatus(422);
        self::assertSame(0, $this->db->selectCollection('student_identifiers')->countDocuments(['student_id' => $id, 'is_current' => true]));
    }

    public function test_idempotent_review_does_not_duplicate_history_and_cannot_replace_verified_fact(): void
    {
        $this->actor();
        $id = $this->student();
        $refs = $this->attest($id);
        $first = $this->verify($id, $refs)->assertOk()->json('id');
        $this->verify($id, $refs)->assertOk()->assertJsonPath('id', $first);
        $this->verify($id, $refs, 'rejected')->assertStatus(409);
        self::assertSame(1, $this->db->selectCollection('identity_verifications')->countDocuments(['student_id' => $id]));
    }

    public function test_stale_preview_or_changed_command_cannot_merge(): void
    {
        $this->actor('system_admin');
        [$case,$one,$two,$refs] = $this->caseFixture();
        [$preview,$data] = $this->preview($case, $refs);
        $data['impactVersion'] = (string) $preview['version'];
        $this->authority()->selectCollection('identity_evidence_v1')->updateOne(['_id' => $refs[0]], ['$inc' => ['revision' => new Int64(1)]]);
        $this->withHeader('X-Studentity-Preview', $preview['previewToken'])->postJson('/api/v1/admin/duplicate-cases/'.$case.'/decisions', $data)->assertStatus(409);
        self::assertSame('under_review', $this->db->selectCollection('duplicate_cases')->findOne(['_id' => $case])['status']);
        self::assertSame('provisional', $this->db->selectCollection('users')->findOne(['_id' => $two])['account_state']);
    }

    public function test_proof_snapshot_restore_cannot_revive_verified_identity_state(): void
    {
        $this->actor();
        $id = $this->student();
        $old = $this->db->selectCollection('users')->findOne(['_id' => $id]);
        $this->verify($id, $this->attest($id))->assertOk();
        $old['security_epoch'] = new Int64((int) (string) $old['security_epoch']);
        $old['identity_revision'] = new Int64((int) (string) $old['identity_revision']);
        $this->db->selectCollection('users')->replaceOne(['_id' => $id], $old);
        $this->getJson('/api/v1/students/'.$id)->assertStatus(503);
        self::assertTrue($this->authority()->selectCollection('identity_subjects_v1')->findOne(['_id' => $id])['verified']);
    }

    public function test_student_self_can_read_only_their_own_projection(): void
    {
        $database = app('db')->connection('mongodb')->getDatabase();
        $tx = $database->getManager()->startSession();
        try {
            $tx->startTransaction();
            app(SyntheticIdentityRegistry::class)->bootstrap($this->id, $this->programs[0], $tx);
            $tx->commitTransaction();
        } finally {
            if ($tx->isInTransaction()) {
                $tx->abortTransaction();
            }$tx->endSession();
        }
        $this->signIn();
        $other = $this->student();
        $this->getJson('/api/v1/students/'.$this->id)->assertOk()->assertJsonMissingPath('security_epoch')->assertJsonMissingPath('credentials')->assertJsonMissingPath('evidenceRefs');
        $this->getJson('/api/v1/students/'.$other)->assertForbidden();
        $this->authority()->selectCollection('identity_subjects_v1')->deleteOne(['_id' => $this->id]);
    }

    private function race(array $operations): array
    {
        $barrier = (string) Str::uuid();
        $workers = [];
        try {
            foreach ($operations as $operation) {
                $worker = new Process([PHP_BINARY, base_path('tests/Support/synthetic-identity-worker.php')], base_path(), ['APP_ENV' => 'testing', 'STUDENTITY_SYNTHETIC_M1' => 'true', 'BCRYPT_ROUNDS' => '4']);
                $worker->setInput(json_encode($operation + ['namespace' => $this->id, 'barrier' => $barrier, 'actor' => $this->id, 'digest' => hash('sha256', end($this->cookies))], JSON_THROW_ON_ERROR));
                $worker->setTimeout(30);
                $worker->start();
                $workers[] = $worker;
            }
            $results = [];
            foreach ($workers as $worker) {
                $worker->wait();
                self::assertSame(0, $worker->getExitCode());
                $results[] = json_decode($worker->getOutput(), true, 32, JSON_THROW_ON_ERROR);
            }
            self::assertSame(2, $this->db->selectCollection('identity_test_barriers')->findOne(['_id' => $barrier])['ready']);

            return $results;
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop(0);
                }
            }$this->db->selectCollection('identity_test_barriers')->deleteOne(['_id' => $barrier]);
        }
    }

    public function test_two_processes_cannot_apply_opposing_reviews_to_one_revision(): void
    {
        $this->actor();
        $id = $this->student();
        $refs = $this->attest($id);
        $base = ['kind' => 'verify', 'student' => $id, 'data' => ['decision' => 'verified', 'riskTier' => 'standard', 'universityEvidenceRefs' => $refs]];
        $other = $base;
        $other['data']['decision'] = 'rejected';
        $results = $this->race([$base, $other]);
        $statuses = array_column($results, 'status');
        sort($statuses);
        self::assertSame([200, 409], $statuses);
        self::assertSame(1, $this->db->selectCollection('identity_verifications')->countDocuments(['student_id' => $id]));
    }

    public function test_parallel_official_id_claims_become_one_manual_case_and_one_alias(): void
    {
        $this->actor();
        $one = $this->student();
        $two = $this->student();
        $uid = 'SYN-RACE-'.$this->id;
        $ops = [];
        foreach ([$one, $two] as $id) {
            $ops[] = ['kind' => 'verify', 'student' => $id, 'data' => ['decision' => 'verified', 'riskTier' => 'standard', 'universityEvidenceRefs' => $this->attest($id, $uid, 'SYN-PERSON', $one)]];
        }
        $results = $this->race($ops);
        self::assertSame([200, 200], array_column($results, 'status'));
        self::assertSame(1, $this->db->selectCollection('student_identifiers')->countDocuments(['identifier_value' => $uid, 'is_current' => true]));
        foreach ([$one, $two] as $id) {
            self::assertTrue($this->authority()->selectCollection('identity_subjects_v1')->findOne(['_id' => $id])['blocked']);
        }
        self::assertSame(1, $this->authority()->selectCollection('identity_cases_v1')->countDocuments(['members' => ['$all' => [$one, $two]]]));
    }

    public function test_two_processes_consume_one_preview_at_most_once(): void
    {
        $this->actor('system_admin');
        [$case,$one,$two,$refs] = $this->caseFixture();
        [$preview,$data] = $this->preview($case, $refs);
        unset($data['_token']);
        $data['impactVersion'] = (string) $preview['version'];
        $op = ['kind' => 'resolve', 'case' => $case, 'data' => $data, 'token' => $preview['previewToken']];
        $results = $this->race([$op, $op]);
        $statuses = array_column($results, 'status');
        sort($statuses);
        self::assertSame([200, 409], $statuses);
        self::assertSame(1, (int) $this->authority()->selectCollection('accounts')->findOne(['_id' => $two])['epoch']);
        self::assertSame('retired', $this->authority()->selectCollection('system_ids_v1')->findOne(['_id' => $two])['state']);
    }

    public static function restoredFacts(): array
    {
        return [['history'], ['alias'], ['assignment']];
    }

    #[DataProvider('restoredFacts')]
    public function test_selective_restore_of_verified_facts_never_reports_current_assurance(string $kind): void
    {
        $this->actor();
        $id = $this->student();
        $this->verify($id, $this->attest($id))->assertOk();
        if ($kind === 'history') {
            $this->db->selectCollection('identity_verifications')->deleteMany(['student_id' => $id]);
        } elseif ($kind === 'alias') {
            $this->db->selectCollection('student_identifiers')->deleteMany(['student_id' => $id]);
        } else {
            $this->db->selectCollection('program_assignments')->updateOne(['student_id' => $id], ['$set' => ['year_level' => 4]]);
        }
        $this->getJson('/api/v1/students/'.$id)->assertStatus(503);
    }

    public function test_changed_current_program_invalidates_duplicate_preview(): void
    {
        $this->actor('system_admin');
        [$case,,,$refs] = $this->caseFixture();
        [$preview,$data] = $this->preview($case, $refs);
        $data['impactVersion'] = (string) $preview['version'];
        $this->authority()->selectCollection('academic_catalogue')->updateOne(['_id' => $this->id], ['$set' => ['programDepartments' => (object) []]]);
        $this->withHeader('X-Studentity-Preview', $preview['previewToken'])->postJson('/api/v1/admin/duplicate-cases/'.$case.'/decisions', $data)->assertStatus(409);
    }

    public function test_preview_expiring_during_impact_cannot_authorize_resolution(): void
    {
        $this->actor('system_admin');
        [$case,,,$refs] = $this->caseFixture();
        [$preview,$data] = $this->preview($case, $refs);
        $data['impactVersion'] = (string) $preview['version'];
        $offset = 0;
        $access = new SyntheticStaffAccess(function () use (&$offset): UTCDateTime {
            $now = iterator_to_array($this->db->command(['hello' => 1]), false)[0]['localTime'];

            return new UTCDateTime((int) (string) $now + $offset);
        });
        $service = new SyntheticDuplicateService($access, new SyntheticIdentityRegistry($access), null, function () use (&$offset): void {
            $offset = 600000;
        });
        $this->app->instance(SyntheticDuplicateService::class, $service);
        $this->withHeader('X-Studentity-Preview', $preview['previewToken'])->postJson('/api/v1/admin/duplicate-cases/'.$case.'/decisions', $data)->assertStatus(409);
        self::assertSame('under_review', $this->db->selectCollection('duplicate_cases')->findOne(['_id' => $case])['status']);
    }

    public function test_orphan_business_revision_blocks_identity_only_merge(): void
    {
        $this->actor('system_admin');
        [$case,,,$refs] = $this->caseFixture();
        $catalogue = json_decode(file_get_contents(database_path('mongodb/collection_catalogue.json')), true);
        foreach ($catalogue['collections'] as $spec) {
            if ($spec['name'] === 'profile_revisions') {
                $shape = $spec;
            }
        }
        if (iterator_to_array($this->db->listCollections(['filter' => ['name' => 'profile_revisions']])) === []) {
            $this->db->createCollection('profile_revisions', ['validator' => $shape['validator'], 'validationLevel' => 'strict', 'validationAction' => 'error']);
            $seen = [];
            foreach ($shape['indexes'] as $index) {
                $signature = $index;
                unset($signature['name']);
                $signature = json_encode($signature);
                if (isset($seen[$signature])) {
                    continue;
                }$seen[$signature] = true;
                $keys = $index['keys'];
                unset($index['keys']);
                $this->db->selectCollection('profile_revisions')->createIndex($keys, $index);
            }
        }
        $record = (string) Str::uuid();
        $this->db->selectCollection('profile_revisions')->insertOne(['_id' => $record, 'annual_profile_id' => (string) Str::uuid(), 'answers_snapshot' => (object) [], 'created_at' => new UTCDateTime, 'field_catalogue_version_id' => (string) Str::uuid(), 'form_version_id' => (string) Str::uuid(), 'revision_no' => 1, 'schema_version' => 1, 'status' => 'draft']);
        try {
            [$preview,$data] = $this->preview($case, $refs);
            self::assertContains('dependent_business_records_require_reviewed_merge_adapter', $preview['warnings']);
            $data['impactVersion'] = (string) $preview['version'];
            $this->withHeader('X-Studentity-Preview', $preview['previewToken'])->postJson('/api/v1/admin/duplicate-cases/'.$case.'/decisions', $data)->assertStatus(409);
        } finally {
            $this->db->selectCollection('profile_revisions')->deleteOne(['_id' => $record]);
        }
    }

    public function test_high_risk_authority_marker_cannot_be_downgraded_by_the_client(): void
    {
        $this->actor();
        $student = $this->student();
        $refs = $this->attest($student, heightened: true);
        $this->authority()->selectCollection('identity_evidence_v1')->updateOne(['_id' => $refs[0]], ['$set' => ['kind' => 'heightened_university_id']]);
        $this->verify($student, $refs)->assertStatus(422);
        $this->postJson('/api/v1/students/'.$student.'/identity-verifications', ['decision' => 'verified', 'riskTier' => 'heightened', 'universityEvidenceRefs' => $refs, '_token' => $this->csrf()])->assertOk();
    }

    private function faultAudit(string $ability): void
    {
        $this->app->instance(AccessDecisionAuditRecorder::class, new class(app('db')->connection('mongodb')->getDatabase(), $ability) extends AccessDecisionAuditRecorder
        {
            public function __construct(Database $db, private string $failAbility)
            {
                parent::__construct($db);
            }

            public function record(?AuthorizationContext $context, ResourceScope $scope, string $ability, AccessDecision $decision, string $correlationId, ?Session $session = null): void
            {
                if ($ability === $this->failAbility) {
                    throw new SecurityStateUnavailable('synthetic-private-identity-fault');
                }
                parent::record($context, $scope, $ability, $decision, $correlationId, $session);
            }
        });
    }

    private function restoreAudit(): void
    {
        $this->app->instance(AccessDecisionAuditRecorder::class, new AccessDecisionAuditRecorder(app('db')->connection('mongodb')->getDatabase()));
    }

    public function test_audit_failure_rolls_back_verification_claim_alias_assignment_and_history(): void
    {
        $this->actor();
        $id = $this->student();
        $refs = $this->attest($id);
        $this->faultAudit('identity.review');
        $this->verify($id, $refs)->assertStatus(503)->assertDontSee('synthetic-private-identity-fault');
        self::assertSame(0, $this->db->selectCollection('identity_verifications')->countDocuments(['student_id' => $id]));
        self::assertSame(0, $this->db->selectCollection('student_identifiers')->countDocuments(['student_id' => $id]));
        self::assertSame(0, $this->db->selectCollection('program_assignments')->countDocuments(['student_id' => $id]));
        self::assertFalse($this->authority()->selectCollection('identity_subjects_v1')->findOne(['_id' => $id])['verified']);
        $this->restoreAudit();
        $this->verify($id, $refs)->assertOk();
    }

    public function test_resolution_audit_failure_preserves_preview_and_all_original_states_for_retry(): void
    {
        $this->actor('system_admin');
        [$case,$one,$two,$refs] = $this->caseFixture();
        [$p,$data] = $this->preview($case, $refs);
        $data['impactVersion'] = (string) $p['version'];
        $this->faultAudit('admin.duplicates.decide');
        $this->withHeader('X-Studentity-Preview', $p['previewToken'])->postJson('/api/v1/admin/duplicate-cases/'.$case.'/decisions', $data)->assertStatus(503);
        self::assertSame('under_review', $this->db->selectCollection('duplicate_cases')->findOne(['_id' => $case])['status']);
        self::assertSame('issued', $this->authority()->selectCollection('system_ids_v1')->findOne(['_id' => $two])['state']);
        self::assertSame(0, (int) $this->authority()->selectCollection('accounts')->findOne(['_id' => $two])['epoch']);
        self::assertFalse($this->authority()->selectCollection('identity_previews_v1')->findOne(['_id' => hash('sha256', $p['previewToken'])])['used']);
        $this->restoreAudit();
        $this->withHeader('X-Studentity-Preview', $p['previewToken'])->postJson('/api/v1/admin/duplicate-cases/'.$case.'/decisions', $data)->assertOk();
    }

    public function test_link_uses_the_same_preview_and_nonrecycling_safeguards(): void
    {
        $this->actor('system_admin');
        [$case,$one,$two,$refs] = $this->caseFixture();
        [$p,$data] = $this->preview($case, $refs, 'link');
        $data['impactVersion'] = (string) $p['version'];
        $this->withHeader('X-Studentity-Preview', $p['previewToken'])->postJson('/api/v1/admin/duplicate-cases/'.$case.'/decisions', $data)->assertOk();
        self::assertSame('linked', $this->db->selectCollection('duplicate_cases')->findOne(['_id' => $case])['status']);
        self::assertSame($one, $this->authority()->selectCollection('identity_subjects_v1')->findOne(['_id' => $two])['canonical_id']);
        self::assertSame('retired', $this->authority()->selectCollection('system_ids_v1')->findOne(['_id' => $two])['state']);
    }

    public function test_dismissal_requires_distinct_corroborated_identities_and_preserves_verified_facts(): void
    {
        $this->actor('system_admin');
        [$case,$one,$two,$refs] = $this->caseFixture();
        $correct = $this->attest($two, 'SYN-CORRECT-'.$two, 'SYN-DIFFERENT', $two, true);
        $refs = array_merge(array_slice($refs, 0, 3), $correct);
        [$p,$data] = $this->preview($case, $refs, 'dismiss');
        $data['impactVersion'] = (string) $p['version'];
        $this->withHeader('X-Studentity-Preview', $p['previewToken'])->postJson('/api/v1/admin/duplicate-cases/'.$case.'/decisions', $data)->assertOk();
        $this->getJson('/api/v1/students/'.$one)->assertOk()->assertJsonPath('identityStatus', 'verified');
        $this->getJson('/api/v1/students/'.$two)->assertOk()->assertJsonPath('identityStatus', 'provisional');
        $this->verify($two, array_slice($correct, 0, 2))->assertOk()->assertJsonPath('decision', 'verified');
        self::assertSame(2, $this->db->selectCollection('student_identifiers')->countDocuments(['student_id' => ['$in' => [$one, $two]], 'is_current' => true]));
    }

    public function test_preview_token_version_and_command_are_required_and_not_interchangeable(): void
    {
        $this->actor('system_admin');
        [$case,,,$refs] = $this->caseFixture();
        [$p,$data] = $this->preview($case, $refs);
        $data['impactVersion'] = (string) $p['version'];
        $this->postJson('/api/v1/admin/duplicate-cases/'.$case.'/decisions', $data)->assertStatus(409);
        $bad = $data;
        $bad['action'] = 'link';
        $this->withHeader('X-Studentity-Preview', $p['previewToken'])->postJson('/api/v1/admin/duplicate-cases/'.$case.'/decisions', $bad)->assertStatus(409);
        $data['impactVersion'] = '99999';
        $this->withHeader('X-Studentity-Preview', $p['previewToken'])->postJson('/api/v1/admin/duplicate-cases/'.$case.'/decisions', $data)->assertStatus(409);
    }

    public function test_changed_evidence_between_review_validation_and_mutation_is_rejected(): void
    {
        $this->actor();
        $id = $this->student();
        $refs = $this->attest($id);
        $service = new SyntheticIdentityService(app(SyntheticStaffAccess::class), app(SyntheticIdentityRegistry::class), function () use ($refs): void {
            $this->authority()->selectCollection('identity_evidence_v1')->updateOne(['_id' => $refs[0]], ['$set' => ['authorized' => false]]);
        });
        $this->app->instance(SyntheticIdentityService::class, $service);
        $this->verify($id, $refs)->assertStatus(422);
        self::assertSame(0, $this->db->selectCollection('identity_verifications')->countDocuments(['student_id' => $id]));
    }

    public function test_csrf_closed_input_and_safe_errors_do_not_leak_authority_evidence(): void
    {
        $this->actor();
        $id = $this->student();
        $refs = $this->attest($id);
        $this->postJson('/api/v1/students/'.$id.'/identity-verifications', ['decision' => 'verified', 'riskTier' => 'standard', 'universityEvidenceRefs' => $refs])->assertStatus(419);
        $this->postJson('/api/v1/students/'.$id.'/identity-verifications', ['decision' => 'verified', 'riskTier' => 'standard', 'universityEvidenceRefs' => $refs, 'programId' => $this->programs[1], '_token' => $this->csrf()])->assertStatus(422);
        $this->faultAudit('identity.review');
        $messages = [];
        Log::listen(function (MessageLogged $event) use (&$messages): void {
            $messages[] = json_encode([$event->message, $event->context], JSON_THROW_ON_ERROR);
        });
        $messages[] = $this->verify($id, $refs)->assertStatus(503)->getContent();
        foreach ($messages as $message) {
            self::assertStringNotContainsString('synthetic-private-identity-fault', $message);
            self::assertStringNotContainsString('SYN-P-'.$id, $message);
            self::assertStringNotContainsString('SYN-U-'.$id, $message);
        }
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->id)) {
                foreach ($this->students as $id) {
                    foreach (['identity_verifications', 'program_assignments', 'student_identifiers'] as $name) {
                        $this->db->selectCollection($name)->deleteMany(['student_id' => $id]);
                    }
                    foreach (['credentials', 'role_grants', 'user_emails', 'user_sessions', 'auth_challenges'] as $name) {
                        $this->db->selectCollection($name)->deleteMany(['user_id' => $id]);
                    }
                    $this->db->selectCollection('users')->deleteOne(['_id' => $id]);
                    foreach (['identity_subjects_v1', 'accounts', 'system_ids_v1'] as $name) {
                        $this->authority()->selectCollection($name)->deleteOne(['_id' => $id]);
                    }
                    $this->authority()->selectCollection('identity_claims_v1')->deleteMany(['canonical_id' => $id]);
                    $this->db->selectCollection('audit_events')->deleteMany(['target_id' => $id]);
                }
                foreach ($this->evidence as $id) {
                    $this->authority()->selectCollection('identity_evidence_v1')->deleteOne(['_id' => $id]);
                }
                foreach ($this->authority()->selectCollection('identity_cases_v1')->find(['members' => ['$in' => $this->students]]) as $case) {
                    $this->cases[] = $case['_id'];
                    $this->db->selectCollection('duplicate_cases')->deleteOne(['_id' => $case['_id']]);
                    $this->authority()->selectCollection('identity_previews_v1')->deleteMany(['case_id' => $case['_id']]);
                }
                foreach ($this->cases as $id) {
                    $this->authority()->selectCollection('identity_cases_v1')->deleteOne(['_id' => $id]);
                }
                foreach ($this->db->selectCollection('auth_challenges')->find(['user_id' => $this->id, 'purpose' => 'synthetic.mfa.enrollment.v1']) as $row) {
                    $this->authority()->selectCollection('mfa_enrollments_v1')->deleteOne(['_id' => $row['_id']]);
                }
                $this->db->selectCollection('auth_challenges')->deleteMany(['user_id' => $this->id]);
                foreach (['mfa_credentials_v1', 'mfa_bootstrap_permits_v1', 'academic_catalogue'] as $name) {
                    $this->authority()->selectCollection($name)->deleteOne(['_id' => $this->id]);
                }
                $this->authority()->selectCollection('mfa_attempt_limits_v1')->deleteMany(['_id' => ['$regex' => '^mfa:'.preg_quote($this->id, '/').':']]);
                $this->authority()->selectCollection('identity_decisions_v1')->deleteMany(['student_id' => ['$in' => $this->students]]);
            }
        } finally {
            parent::tearDown();
        }
    }

    #[DataProvider('matrixPrincipals')]
    public function test_authenticated_staff_error_matrix(string $kind): void
    {
        $this->actor($kind);
        $this->authenticatedErrorMatrix($kind);
    }

    public static function matrixPrincipals(): array
    {
        return [['coordinator'], ['system_admin']];
    }

    #[DataProvider('transactionMatrixAbilities')]
    public function test_authenticated_valid_resource_transaction_errors_are_safe_and_atomic(string $ability): void
    {
        $this->actor('system_admin');
        $student = $this->student();
        $refs = $this->attest($student);
        $case = null;
        $caseRefs = [];
        if ($ability === 'admin.duplicates.preview') {
            [$case,,, $caseRefs] = $this->caseFixture();
        }
        $this->faultAudit($ability);
        $messages = [];
        Log::listen(function (MessageLogged $event) use (&$messages): void {
            $messages[] = json_encode([$event->message, $event->context]);
        });
        $r = match ($ability) {
            'student.read' => $this->getJson('/api/v1/students/'.$student),
            'identity.review' => $this->verify($student, $refs),
            'admin.duplicates.list' => $this->getJson('/api/v1/admin/duplicate-cases'),
            'admin.duplicates.preview' => $this->postJson('/api/v1/admin/duplicate-cases/'.$case.'/preview', ['action' => 'merge', 'reason' => 'synthetic-safe-matrix', 'evidenceRefs' => $caseRefs, '_token' => $this->csrf()]),
        };
        $r->assertStatus(503);
        self::assertStringContainsString('no-store', (string) $r->headers->get('Cache-Control'));
        $messages[] = $r->getContent();
        foreach ($messages as $message) {
            self::assertStringNotContainsString('synthetic-private-identity-fault', $message);
            self::assertStringNotContainsString('SYN-P-'.$student, $message);
            if ($case !== null) {
                self::assertStringNotContainsString('SYN-PERSON', $message);
                self::assertStringNotContainsString('SYN-SHARED-'.$this->id, $message);
                foreach ($caseRefs as $ref) {
                    self::assertStringNotContainsString($ref, $message);
                }
            }
        }
        self::assertSame(0, $this->db->selectCollection('identity_verifications')->countDocuments(['student_id' => $student]));
        if ($case !== null) {
            self::assertSame(0, $this->authority()->selectCollection('identity_previews_v1')->countDocuments(['case_id' => $case]));
        }
        $this->restoreAudit();
        $this->getJson('/api/v1/students/'.$student)->assertOk();
    }

    public static function transactionMatrixAbilities(): array
    {
        return [['student.read'], ['identity.review'], ['admin.duplicates.list'], ['admin.duplicates.preview']];
    }
}
