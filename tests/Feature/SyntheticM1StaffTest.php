<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Authentication\Totp;
use App\Domain\Security\AccessDecision;
use App\Domain\Security\AuthorizationContext;
use App\Domain\Security\ResourceScope;
use App\Domain\Security\SecurityStateUnavailable;
use App\Infrastructure\Security\AccessDecisionAuditRecorder;
use App\Infrastructure\SyntheticM1\SyntheticAuthCrypto;
use App\Infrastructure\SyntheticM1\SyntheticMfaCrypto;
use App\Infrastructure\SyntheticM1\SyntheticMfaService;
use App\Infrastructure\SyntheticM1\SyntheticStaffAccess;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use MongoDB\BSON\Binary;
use MongoDB\BSON\Int64;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Client;
use MongoDB\Database;
use MongoDB\Driver\Exception\BulkWriteException;
use MongoDB\Driver\Session;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Support\SyntheticM1TestCase;

final class SyntheticM1StaffTest extends SyntheticM1TestCase
{
    private ?string $seed = null;

    private array $owned = [];

    private array $invites = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['synthetic_m1.mfa_key' => 'base64:'.base64_encode(random_bytes(32)), 'synthetic_m1.authentication_key' => 'base64:'.base64_encode(random_bytes(32))]);
    }

    private function authority(): Database
    {
        return new Database($this->db->getManager(), 'studentity_synthetic_m1_authority');
    }

    private function csrf(): string
    {
        $response = $this->get('/sanctum/csrf-cookie')->assertNoContent();
        $cookie = $this->cookie($response);
        $row = (new Client(config('synthetic_m1.uri')))->selectDatabase('studentity_synthetic_m1_sessions')->selectCollection('envelopes_v1')->findOne(['_id' => hash('sha256', $cookie)]);

        return json_decode(json_decode(app('encrypter')->decryptString($row['payload']->getData()), true)['payload_json'], true)['_token'];
    }

    private function staff(string $kind = 'system_admin', bool $permit = true): void
    {
        $this->db->selectCollection('users')->updateOne(['_id' => $this->id], ['$set' => ['kind' => $kind], '$unset' => ['system_id' => '']]);
        // A fixture may never revoke another account to satisfy the single-admin index.
        if ($kind === 'system_admin' && $this->db->selectCollection('role_grants')->countDocuments(
            ['user_id' => ['$ne' => $this->id], 'role_name' => 'system_admin', 'is_active' => true]
        )) {
            $this->markTestSkipped('Existing active administrator preserved; use an isolated fixture database for admin coverage.');
        }
        $permissions = $kind === 'system_admin' ? ['account.read' => true, 'admin.invite' => true, 'admin.revoke' => true] : ['account.read' => true, 'student.read' => true, 'identity.review' => true];
        $set = ['role_name' => $kind, 'permission_set' => (object) $permissions, 'is_active' => true];
        if ($kind === 'system_admin') {
            $set['granted_at'] = new UTCDateTime;
        }
        $this->db->selectCollection('role_grants')->updateOne(['user_id' => $this->id], ['$set' => $set]);
        $this->authorizeFixtureState();
        if ($permit) {
            $this->authority()->selectCollection('mfa_bootstrap_permits_v1')->insertOne(['_id' => $this->id, 'state' => 'open', 'generation' => 1, 'expires_at' => new UTCDateTime((time() + 300) * 1000)]);
        }
    }

    private function step(): int
    {
        $hello = iterator_to_array($this->db->command(['hello' => 1]), false)[0];

        return intdiv($hello['localTime']->toDateTime()->getTimestamp(), 30);
    }

    private function startEnrollment(?string $userId = null): array
    {
        $csrf = $this->csrf();
        $response = $this->postJson('/api/v1/me/mfa-enrollments', ['password' => 'synthetic-password-only', '_token' => $csrf])->assertOk();
        $id = $response->json('challengeId');
        $this->owned[] = $id;
        $row = $this->db->selectCollection('auth_challenges')->findOne(['_id' => $id]);
        $digest = hash('sha256', end($this->cookies));
        $cipher = app(SyntheticMfaCrypto::class)->cipher();
        $this->seed = $cipher->open($row['encrypted_secret'], $cipher->keyId, 'synthetic.mfa.enrollment.v1:'.$id.':'.($userId ?? $this->id).':'.$digest);

        return [$id, $csrf, $response];
    }

    private function confirm(string $id, string $csrf, ?string $code = null)
    {
        return $this->postJson('/api/v1/me/mfa-enrollments/'.$id.'/confirm', ['oneTimeCode' => $code ?? Totp::code($this->seed, $this->step()), '_token' => $csrf]);
    }

    private function enrollAdmin(): array
    {
        $this->staff();
        $this->signIn();
        [$id,$csrf] = $this->startEnrollment();
        $this->cookie($this->confirm($id, $csrf)->assertOk()->assertJson(['authenticated' => true, 'mfaPending' => false]));

        return [$id, $this->csrf()];
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->id)) {
                foreach ($this->db->selectCollection('auth_challenges')->find(['user_id' => $this->id, 'purpose' => 'synthetic.mfa.enrollment.v1']) as $row) {
                    $this->owned[] = $row['_id'];
                }
                foreach (array_unique($this->owned) as $id) {
                    $this->db->selectCollection('auth_challenges')->deleteOne(['_id' => $id]);
                    $this->authority()->selectCollection('mfa_enrollments_v1')->deleteOne(['_id' => $id]);
                }
                foreach ($this->invites as $id) {
                    foreach ($this->db->selectCollection('user_sessions')->find(['user_id' => $id]) as $row) {
                        $this->authority()->selectCollection('sessions')->deleteOne(['_id' => bin2hex($row['session_digest']->getData())]);
                    }
                    foreach (['credentials', 'role_grants', 'user_emails', 'user_sessions', 'auth_challenges'] as $name) {
                        $this->db->selectCollection($name)->deleteMany(['user_id' => $id]);
                    }
                    $this->db->selectCollection('users')->deleteOne(['_id' => $id]);
                    $this->db->selectCollection('coordinator_invitations')->deleteOne(['_id' => $id, 'invited_by' => $this->id]);
                    foreach (['accounts', 'mfa_bootstrap_permits_v1', 'mfa_credentials_v1', 'staff_invitations_v1', 'authentication_mailbox_v1'] as $name) {
                        $this->authority()->selectCollection($name)->deleteOne(['_id' => $id]);
                    }
                    $this->db->selectCollection('audit_events')->deleteMany(['target_id' => $id]);
                }
                $this->authority()->selectCollection('academic_catalogue')->deleteOne(['_id' => $this->id]);
                foreach (['mfa_bootstrap_permits_v1', 'mfa_credentials_v1'] as $name) {
                    $this->authority()->selectCollection($name)->deleteOne(['_id' => $this->id]);
                }
                $this->authority()->selectCollection('mfa_attempt_limits_v1')->deleteMany(['_id' => ['$regex' => '^mfa:'.preg_quote($this->id, '/').':']]);
                $this->db->selectCollection('audit_events')->deleteMany(['target_id' => $this->id]);
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_real_totp_enrollment_rotates_session_and_grants_verified_staff_self_access(): void
    {
        $this->staff();
        [$old] = $this->signIn();
        $this->getJson('/api/v1/me')->assertForbidden();
        [$id,$csrf,$response] = $this->startEnrollment();
        $response->assertHeader('Cache-Control', 'no-store, private');
        self::assertStringContainsString('otpauth://totp/', $response->json('provisioningUri'));
        $rotated = $this->cookie($this->confirm($id, $csrf)->assertOk()->assertJson(['authenticated' => true, 'mfaPending' => false]));
        self::assertNotSame($old, $rotated);
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('systemId', null);
        $this->withCookie('studentity_synthetic_m1', $old)->getJson('/api/v1/me')->assertStatus(409);
        self::assertSame(1, $this->db->selectCollection('credentials')->countDocuments(['user_id' => $this->id, 'credential_type' => 'totp', 'invalidated_at' => ['$exists' => false]]));
    }

    public function test_password_alone_cannot_bootstrap_mfa_without_explicit_permit(): void
    {
        $this->staff(permit: false);
        $this->signIn();
        $this->postJson('/api/v1/me/mfa-enrollments', ['password' => 'synthetic-password-only', '_token' => $this->csrf()])->assertForbidden();
    }

    public function test_fresh_login_requires_a_new_totp_step_and_rotates_again(): void
    {
        $this->enrollAdmin();
        $this->defaultCookies = [];
        [$old, $csrf] = $this->signIn();
        $usedStep = (int) (string) $this->authority()->selectCollection('mfa_credentials_v1')->findOne(['_id' => $this->id])['last_step'];
        $this->postJson('/api/v1/auth/sessions/mfa-verifications', ['oneTimeCode' => Totp::code($this->seed, $usedStep), '_token' => $csrf])->assertUnauthorized();
        $response = $this->postJson('/api/v1/auth/sessions/mfa-verifications', ['oneTimeCode' => Totp::code($this->seed, $this->step() + 1), '_token' => $csrf])->assertOk();
        self::assertNotSame($old, $this->cookie($response));
        $this->getJson('/api/v1/me')->assertOk();
    }

    private function programme(): string
    {
        $program = (string) Str::uuid();
        $this->authority()->selectCollection('academic_catalogue')->replaceOne(['_id' => $this->id], ['_id' => $this->id, 'programDepartments' => (object) [$program => (string) Str::uuid()], 'yearLevels' => [1, 2, 3, 4]], ['upsert' => true]);

        return $program;
    }

    private function invite(string $program, ?string $email = null): array
    {
        $response = $this->postJson('/api/v1/admin/coordinator-invitations', ['email' => $email ?? 'coordinator-'.$this->id.'@example.invalid', 'programId' => $program, 'permissionKeys' => ['account.read', 'student.read'], '_token' => $this->csrf()])->assertOk();
        $id = $response->json('id');
        $this->invites[] = $id;
        $mail = $this->authority()->selectCollection('authentication_mailbox_v1')->findOne(['_id' => $id]);
        $cipher = app(SyntheticAuthCrypto::class)->cipher();
        $data = json_decode($cipher->open($mail['ciphertext'], $cipher->keyId, 'synthetic.staff.invite.mail.v1:'.$id), true);

        return [$id, $data['token'], $response];
    }

    private function accept(#[\SensitiveParameter] string $token)
    {
        return $this->postJson('/api/v1/auth/coordinator-invitation-acceptances', ['token' => $token, 'newPassword' => 'synthetic-password-only', '_token' => $this->csrf()]);
    }

    public function test_invitation_acceptance_creates_only_scoped_coordinator_and_no_session(): void
    {
        $this->enrollAdmin();
        [$id,$token,$response] = $this->invite($program = $this->programme());
        self::assertStringNotContainsString($token, $response->getContent());
        $this->defaultCookies = [];
        $this->accept($token)->assertOk()->assertJson(['accepted' => true]);
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $user = $this->db->selectCollection('users')->findOne(['_id' => $id]);
        self::assertSame('coordinator', $user['kind']);
        self::assertFalse(isset($user['system_id']));
        $grant = $this->db->selectCollection('role_grants')->findOne(['user_id' => $id]);
        self::assertSame($program, $grant['program_id']);
        self::assertFalse(isset($grant['permission_set']['admin.invite']));
        self::assertSame('open', $this->authority()->selectCollection('mfa_bootstrap_permits_v1')->findOne(['_id' => $id])['state']);
        $this->accept($token)->assertUnauthorized();
        self::assertSame(1, $this->db->selectCollection('users')->countDocuments(['_id' => $id]));
    }

    public function test_password_only_admin_and_coordinator_cannot_invite_or_revoke(): void
    {
        $this->staff();
        $this->signIn();
        $program = $this->programme();
        $this->postJson('/api/v1/admin/coordinator-invitations', ['email' => 'coordinator-'.$this->id.'@example.invalid', 'programId' => $program, '_token' => $this->csrf()])->assertForbidden();
        $grant = $this->db->selectCollection('role_grants')->findOne(['user_id' => $this->id]);
        $this->postJson('/api/v1/admin/role-grants/'.$grant['_id'].'/revoke', ['decision' => 'revoke', 'reason' => 'Synthetic test', '_token' => $this->csrf()])->assertForbidden();
    }

    public function test_revoke_preserves_grant_history_and_revokes_pending_target_session(): void
    {
        $this->enrollAdmin();
        $admin = end($this->cookies);
        [$id,$token] = $this->invite($this->programme());
        $this->defaultCookies = [];
        $this->accept($token)->assertOk();
        $response = $this->postJson('/api/v1/auth/sessions/password', ['identifier' => 'coordinator-'.$this->id.'@example.invalid', 'password' => 'synthetic-password-only', '_token' => $this->csrf()])->assertOk()->assertJsonPath('mfaPending', true);
        $targetCookie = $this->cookie($response);
        $grant = $this->db->selectCollection('role_grants')->findOne(['user_id' => $id]);
        $this->withCookie('studentity_synthetic_m1', $admin);
        $this->postJson('/api/v1/admin/role-grants/'.$grant['_id'].'/revoke', ['decision' => 'revoke', 'reason' => 'Synthetic assignment ended', '_token' => $this->csrf()])->assertOk();
        $this->withCookie('studentity_synthetic_m1', $targetCookie)->getJson('/api/v1/me')->assertForbidden();
        $retained = $this->db->selectCollection('role_grants')->findOne(['_id' => $grant['_id']]);
        self::assertFalse($retained['is_active']);
        self::assertTrue(isset($retained['revoked_at']));
        self::assertSame(1, (int) (string) $this->db->selectCollection('users')->findOne(['_id' => $id])['security_epoch']);
        self::assertSame(0, $this->authority()->selectCollection('sessions')->countDocuments(['user' => $id, 'revoked' => false]));
    }

    public function test_sole_system_admin_cannot_be_removed_through_ordinary_revoke(): void
    {
        $this->enrollAdmin();
        $grant = $this->db->selectCollection('role_grants')->findOne(['user_id' => $this->id]);
        $this->postJson('/api/v1/admin/role-grants/'.$grant['_id'].'/revoke', ['decision' => 'revoke', 'reason' => 'Synthetic invalid removal', '_token' => $this->csrf()])->assertStatus(409);
        self::assertTrue($this->db->selectCollection('role_grants')->findOne(['_id' => $grant['_id']])['is_active']);
    }

    public function test_local_mfa_timestamp_cannot_upgrade_password_only_session(): void
    {
        $this->staff();
        $this->signIn();
        $this->db->selectCollection('user_sessions')->updateOne(['user_id' => $this->id], ['$set' => ['mfa_verified_at' => new UTCDateTime]]);
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->postJson('/api/v1/admin/coordinator-invitations', ['email' => 'x-'.$this->id.'@example.invalid', 'programId' => $this->programme(), '_token' => $this->csrf()])->assertForbidden();
    }

    public function test_wrong_password_expired_or_missing_permit_never_enrolls(): void
    {
        $this->staff();
        $this->signIn();
        $this->postJson('/api/v1/me/mfa-enrollments', ['password' => 'wrong-synthetic-password', '_token' => $this->csrf()])->assertUnauthorized();
        $this->authority()->selectCollection('mfa_bootstrap_permits_v1')->updateOne(['_id' => $this->id], ['$set' => ['expires_at' => new UTCDateTime(0)]]);
        $this->postJson('/api/v1/me/mfa-enrollments', ['password' => 'synthetic-password-only', '_token' => $this->csrf()])->assertForbidden();
        self::assertSame(0, $this->db->selectCollection('credentials')->countDocuments(['user_id' => $this->id, 'credential_type' => 'totp']));
    }

    public static function enrollmentChanges(): array
    {
        return [['expired'], ['cipher'], ['epoch'], ['disabled'], ['wrong-code'], ['foreign-session']];
    }

    #[DataProvider('enrollmentChanges')]
    public function test_stale_or_tampered_enrollment_never_creates_mfa(string $change): void
    {
        $this->staff();
        $this->signIn();
        [$id,$csrf] = $this->startEnrollment();
        $code = Totp::code($this->seed, $this->step());
        if ($change === 'expired') {
            $this->authority()->selectCollection('mfa_enrollments_v1')->updateOne(['_id' => $id], ['$set' => ['expires_at' => new UTCDateTime(0)]]);
        } elseif ($change === 'cipher') {
            $this->db->selectCollection('auth_challenges')->updateOne(['_id' => $id], ['$set' => ['encrypted_secret' => new Binary(random_bytes(48))]]);
        } elseif ($change === 'epoch') {
            $this->db->selectCollection('users')->updateOne(['_id' => $this->id], ['$inc' => ['security_epoch' => 1]]);
        } elseif ($change === 'disabled') {
            $this->db->selectCollection('users')->updateOne(['_id' => $this->id], ['$set' => ['account_state' => 'disabled']]);
        } elseif ($change === 'foreign-session') {
            $this->defaultCookies = [];
            [, $csrf] = $this->signIn();
        } else {
            $code = $code === '111111' ? '222222' : '111111';
        }
        $response = $this->confirm($id, $csrf, $code);
        self::assertContains($response->status(), [401, 403]);
        self::assertSame(0, $this->db->selectCollection('credentials')->countDocuments(['user_id' => $this->id, 'credential_type' => 'totp']));
    }

    public function test_freshness_is_enforced_even_with_matching_old_mfa_timestamps(): void
    {
        $this->enrollAdmin();
        $digest = hash('sha256', end($this->cookies));
        $old = new UTCDateTime((time() - 301) * 1000);
        $this->db->selectCollection('user_sessions')->updateOne(['user_id' => $this->id, 'session_digest' => new Binary(hex2bin($digest))], ['$set' => ['mfa_verified_at' => $old]]);
        $this->authority()->selectCollection('sessions')->updateOne(['_id' => $digest], ['$set' => ['mfa_verified_at' => $old]]);
        $this->postJson('/api/v1/admin/coordinator-invitations', ['email' => 'x-'.$this->id.'@example.invalid', 'programId' => $this->programme(), '_token' => $this->csrf()])->assertForbidden();
    }

    public function test_missing_key_and_duplicate_or_invalidated_totp_credential_fail_closed(): void
    {
        $this->enrollAdmin();
        $this->defaultCookies = [];
        [, $csrf] = $this->signIn();
        $code = Totp::code($this->seed, $this->step() + 1);
        config(['synthetic_m1.mfa_key' => null]);
        $this->postJson('/api/v1/auth/sessions/mfa-verifications', ['oneTimeCode' => $code, '_token' => $csrf])->assertStatus(503);
        $row = (array) $this->db->selectCollection('credentials')->findOne(['user_id' => $this->id, 'credential_type' => 'totp']);
        $row['_id'] = (string) Str::uuid();
        $this->db->selectCollection('credentials')->insertOne($row);
        $this->postJson('/api/v1/auth/sessions/mfa-verifications', ['oneTimeCode' => $code, '_token' => $csrf])->assertUnauthorized();
    }

    public function test_client_cannot_select_administrator_role_or_broaden_permissions_or_program(): void
    {
        $this->enrollAdmin();
        $program = $this->programme();
        $input = ['email' => 'x-'.$this->id.'@example.invalid', 'programId' => $program, '_token' => $this->csrf()];
        $this->postJson('/api/v1/admin/coordinator-invitations', $input + ['role' => 'system_admin'])->assertStatus(422);
        $this->postJson('/api/v1/admin/coordinator-invitations', $input + ['permissionKeys' => ['admin.invite']])->assertStatus(422);
        $input['programId'] = (string) Str::uuid();
        $this->postJson('/api/v1/admin/coordinator-invitations', $input)->assertStatus(409);
    }

    public static function invitationChanges(): array
    {
        return [['expired'], ['cipher'], ['issuer-disabled'], ['program-removed'], ['wrong-token']];
    }

    #[DataProvider('invitationChanges')]
    public function test_invalid_invitation_cannot_create_or_promote_an_account(string $change): void
    {
        $this->enrollAdmin();
        [$id,$token] = $this->invite($this->programme());
        $this->defaultCookies = [];
        if ($change === 'expired') {
            $this->authority()->selectCollection('staff_invitations_v1')->updateOne(['_id' => $id], ['$set' => ['expires_at' => new UTCDateTime(0)]]);
        } elseif ($change === 'cipher') {
            $this->db->selectCollection('coordinator_invitations')->updateOne(['_id' => $id], ['$set' => ['protected_payload' => new Binary(random_bytes(48))]]);
        } elseif ($change === 'issuer-disabled') {
            $this->db->selectCollection('users')->updateOne(['_id' => $this->id], ['$set' => ['account_state' => 'disabled']]);
        } elseif ($change === 'program-removed') {
            $this->authority()->selectCollection('academic_catalogue')->updateOne(['_id' => $this->id], ['$set' => ['programDepartments' => (object) []]]);
        } else {
            $token = substr($token, 0, -1).(substr($token, -1) === 'a' ? 'b' : 'a');
        }
        $response = $this->accept($token);
        self::assertContains($response->status(), [401, 403, 409, 503]);
        self::assertNull($this->db->selectCollection('users')->findOne(['_id' => $id]));
        self::assertSame('pending', $this->authority()->selectCollection('staff_invitations_v1')->findOne(['_id' => $id])['state']);
    }

    public function test_restore_of_accepted_invitation_does_not_revive_acceptance(): void
    {
        $this->enrollAdmin();
        [$id,$token] = $this->invite($this->programme());
        $old = $this->db->selectCollection('coordinator_invitations')->findOne(['_id' => $id]);
        $this->defaultCookies = [];
        $this->accept($token)->assertOk();
        $this->db->selectCollection('coordinator_invitations')->replaceOne(['_id' => $id], $old);
        $this->accept($token)->assertUnauthorized();
        self::assertSame(1, $this->db->selectCollection('role_grants')->countDocuments(['user_id' => $id]));
    }

    public function test_existing_student_cannot_be_promoted_by_invitation(): void
    {
        $this->enrollAdmin();
        $this->postJson('/api/v1/admin/coordinator-invitations', ['email' => $this->id.'@example.invalid', 'programId' => $this->programme(), '_token' => $this->csrf()])->assertStatus(409);
    }

    public function test_second_active_administrator_is_rejected_by_the_preserved_unique_index(): void
    {
        $this->staff();
        try {
            $this->db->selectCollection('role_grants')->insertOne(['_id' => (string) Str::uuid(), 'user_id' => $this->id, 'role_name' => 'system_admin', 'permission_set' => (object) ['admin.invite' => true], 'is_active' => true, 'granted_at' => new UTCDateTime, 'schema_version' => 1]);
            self::fail('Second active admin admitted');
        } catch (BulkWriteException $error) {
            self::assertSame(11000, $error->getCode());
        }
    }

    private function race(array $operations, string $phase = 'after'): array
    {
        $barrier = (string) Str::uuid();
        $workers = [];
        try {
            foreach ($operations as $operation) {
                $worker = new Process([PHP_BINARY, base_path('tests/Support/synthetic-staff-worker.php')], base_path(), ['APP_ENV' => 'testing', 'STUDENTITY_SYNTHETIC_M1' => 'true', 'BCRYPT_ROUNDS' => '4']);
                $worker->setInput(json_encode($operation + ['barrier' => $barrier, 'workers' => count($operations), 'phase' => $phase, 'namespace' => $this->id, 'mfaKey' => config('synthetic_m1.mfa_key'), 'authKey' => config('synthetic_m1.authentication_key')], JSON_THROW_ON_ERROR));
                $worker->setTimeout(30);
                $worker->start();
                $workers[] = $worker;
            }
            $statuses = [];
            foreach ($workers as $worker) {
                $worker->wait();
                self::assertSame(0, $worker->getExitCode());
                $statuses[] = json_decode($worker->getOutput(), true, 32, JSON_THROW_ON_ERROR)['status'];
            }
            self::assertSame(count($operations), $this->db->selectCollection('staff_test_barriers')->findOne(['_id' => $barrier])['ready']);
            sort($statuses);
            self::assertSame(200, $statuses[0]);
            self::assertContains($statuses[1], [401, 409]);

            return $statuses;
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop(0);
                }
            }
            $this->db->selectCollection('staff_test_barriers')->deleteOne(['_id' => $barrier]);
        }
    }

    public function test_two_processes_confirm_only_one_mfa_enrollment(): void
    {
        $this->staff();
        $this->signIn();
        [$id] = $this->startEnrollment();
        $operation = ['kind' => 'confirm', 'user' => $this->id, 'digest' => hash('sha256', end($this->cookies)), 'id' => $id, 'code' => Totp::code($this->seed, $this->step())];
        $this->race([$operation, $operation]);
        self::assertSame(1, $this->db->selectCollection('credentials')->countDocuments(['user_id' => $this->id, 'credential_type' => 'totp']));
        self::assertSame('consumed', $this->authority()->selectCollection('mfa_bootstrap_permits_v1')->findOne(['_id' => $this->id])['state']);
    }

    public function test_two_sessions_cannot_reuse_one_totp_step_even_in_parallel(): void
    {
        $this->enrollAdmin();
        $this->defaultCookies = [];
        [$one] = $this->signIn();
        $this->defaultCookies = [];
        [$two] = $this->signIn();
        $code = Totp::code($this->seed, $this->step() + 1);
        $before = $this->db->selectCollection('user_sessions')->countDocuments(['user_id' => $this->id, 'mfa_verified_at' => ['$exists' => true]]);
        $this->race([['kind' => 'verify', 'user' => $this->id, 'digest' => hash('sha256', $one), 'code' => $code], ['kind' => 'verify', 'user' => $this->id, 'digest' => hash('sha256', $two), 'code' => $code]]);
        self::assertSame($before + 1, $this->db->selectCollection('user_sessions')->countDocuments(['user_id' => $this->id, 'mfa_verified_at' => ['$exists' => true]]));
    }

    public function test_invitation_acceptance_has_one_winner_in_separate_processes(): void
    {
        $this->enrollAdmin();
        [$id,$token] = $this->invite($this->programme());
        $this->race([['kind' => 'accept', 'token' => $token], ['kind' => 'accept', 'token' => $token]]);
        self::assertSame(1, $this->db->selectCollection('users')->countDocuments(['_id' => $id]));
        self::assertSame(1, $this->db->selectCollection('role_grants')->countDocuments(['user_id' => $id]));
        self::assertSame(0, $this->db->selectCollection('user_sessions')->countDocuments(['user_id' => $id]));
    }

    public function test_competing_invitations_for_one_email_cannot_create_duplicate_coordinators(): void
    {
        $this->enrollAdmin();
        $program = $this->programme();
        [$one,$tokenOne] = $this->invite($program);
        [$two,$tokenTwo] = $this->invite($program);
        $this->race([['kind' => 'accept', 'token' => $tokenOne], ['kind' => 'accept', 'token' => $tokenTwo]]);
        self::assertSame(1, $this->db->selectCollection('users')->countDocuments(['_id' => ['$in' => [$one, $two]]]));
        self::assertSame(1, $this->db->selectCollection('user_emails')->countDocuments(['email_normalized' => 'coordinator-'.$this->id.'@example.invalid']));
    }

    public function test_concurrent_revocation_preserves_one_historical_transition(): void
    {
        $this->enrollAdmin();
        $digest = hash('sha256', end($this->cookies));
        [$id,$token] = $this->invite($this->programme());
        $this->defaultCookies = [];
        $this->accept($token)->assertOk();
        $grant = $this->db->selectCollection('role_grants')->findOne(['user_id' => $id]);
        $operation = ['kind' => 'revoke', 'user' => $this->id, 'digest' => $digest, 'id' => $grant['_id']];
        $this->race([$operation, $operation], 'before');
        self::assertFalse($this->db->selectCollection('role_grants')->findOne(['_id' => $grant['_id']])['is_active']);
        self::assertSame(1, (int) (string) $this->db->selectCollection('users')->findOne(['_id' => $id])['security_epoch']);
        self::assertSame(1, $this->db->selectCollection('audit_events')->countDocuments(['target_id' => $id, 'event_redacted.ability' => 'admin.revoke']));
    }

    private function faultAudit(string $ability): void
    {
        $database = app('db')->connection('mongodb')->getDatabase();
        $this->app->instance(AccessDecisionAuditRecorder::class, new class($database, $ability) extends AccessDecisionAuditRecorder
        {
            public function __construct(Database $db, private string $failAbility)
            {
                parent::__construct($db);
            }

            public function record(?AuthorizationContext $context, ResourceScope $scope, string $ability, AccessDecision $decision, string $correlationId, ?Session $session = null): void
            {
                if ($ability === $this->failAbility) {
                    throw new SecurityStateUnavailable('synthetic-private-audit-fault');
                }
                parent::record($context, $scope, $ability, $decision, $correlationId, $session);
            }
        });
    }

    private function restoreAudit(): void
    {
        $this->app->instance(AccessDecisionAuditRecorder::class, new AccessDecisionAuditRecorder(app('db')->connection('mongodb')->getDatabase()));
    }

    public function test_mfa_audit_failure_rolls_back_replay_counter_and_session_anchors(): void
    {
        $this->enrollAdmin();
        $this->defaultCookies = [];
        [, $csrf] = $this->signIn();
        $before = $this->authority()->selectCollection('mfa_credentials_v1')->findOne(['_id' => $this->id])['last_step'];
        $code = Totp::code($this->seed, $this->step() + 1);
        $count = $this->db->selectCollection('user_sessions')->countDocuments(['user_id' => $this->id]);
        $this->faultAudit('mfa.verify');
        $this->postJson('/api/v1/auth/sessions/mfa-verifications', ['oneTimeCode' => $code, '_token' => $csrf])->assertStatus(503)->assertDontSee('synthetic-private-audit-fault');
        self::assertSame((int) (string) $before, (int) (string) $this->authority()->selectCollection('mfa_credentials_v1')->findOne(['_id' => $this->id])['last_step']);
        self::assertSame($count, $this->db->selectCollection('user_sessions')->countDocuments(['user_id' => $this->id]));
        $this->restoreAudit();
        $this->defaultCookies = [];
        [, $csrf] = $this->signIn();
        $this->cookie($this->postJson('/api/v1/auth/sessions/mfa-verifications', ['oneTimeCode' => $code, '_token' => $csrf])->assertOk());
        $this->getJson('/api/v1/me')->assertOk();
    }

    public function test_invitation_acceptance_audit_failure_has_no_partial_identity_and_retries_once(): void
    {
        $this->enrollAdmin();
        [$id,$token] = $this->invite($this->programme());
        $this->defaultCookies = [];
        $this->faultAudit('coordinator.invitation.accept');
        $this->accept($token)->assertStatus(503)->assertDontSee('synthetic-private-audit-fault');
        self::assertNull($this->db->selectCollection('users')->findOne(['_id' => $id]));
        self::assertSame(0, $this->db->selectCollection('role_grants')->countDocuments(['user_id' => $id]));
        self::assertNull($this->authority()->selectCollection('accounts')->findOne(['_id' => $id]));
        self::assertSame('pending', $this->authority()->selectCollection('staff_invitations_v1')->findOne(['_id' => $id])['state']);
        $this->restoreAudit();
        $this->defaultCookies = [];
        $this->accept($token)->assertOk();
    }

    public function test_revoke_audit_failure_rolls_back_grant_epoch_and_authority(): void
    {
        $this->enrollAdmin();
        $admin = end($this->cookies);
        [$id,$token] = $this->invite($this->programme());
        $this->defaultCookies = [];
        $this->accept($token)->assertOk();
        $grant = $this->db->selectCollection('role_grants')->findOne(['user_id' => $id]);
        $this->withCookie('studentity_synthetic_m1', $admin);
        $this->faultAudit('admin.revoke');
        $this->postJson('/api/v1/admin/role-grants/'.$grant['_id'].'/revoke', ['decision' => 'revoke', 'reason' => 'Synthetic test', '_token' => $this->csrf()])->assertStatus(503);
        self::assertTrue($this->db->selectCollection('role_grants')->findOne(['_id' => $grant['_id']])['is_active']);
        self::assertSame(0, (int) (string) $this->db->selectCollection('users')->findOne(['_id' => $id])['security_epoch']);
        self::assertSame(0, (int) $this->authority()->selectCollection('accounts')->findOne(['_id' => $id])['epoch']);
        $this->restoreAudit();
    }

    public function test_independent_mfa_attempt_limit_is_not_reset_by_application_counter_restore(): void
    {
        $this->enrollAdmin();
        $this->defaultCookies = [];
        [, $csrf] = $this->signIn();
        $this->authority()->selectCollection('mfa_attempt_limits_v1')->updateMany(['_id' => ['$regex' => '^mfa:'.preg_quote($this->id, '/').':']], ['$set' => ['expires' => new UTCDateTime(0)]]);
        $bad = '000000';
        while (Totp::match($this->seed, $bad, time()) !== null) {
            $bad = str_pad((string) ((int) $bad + 1), 6, '0', STR_PAD_LEFT);
        }
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/sessions/mfa-verifications', ['oneTimeCode' => $bad, '_token' => $csrf])->assertUnauthorized();
        }
        $this->db->selectCollection('login_limits')->updateMany(['_id' => ['$regex' => preg_quote($this->id, '/')]], ['$set' => ['attempts' => 0, 'expires' => new UTCDateTime(0)]]);
        $this->postJson('/api/v1/auth/sessions/mfa-verifications', ['oneTimeCode' => Totp::code($this->seed, $this->step() + 1), '_token' => $csrf])->assertStatus(429);
    }

    public function test_invited_coordinator_can_enroll_real_mfa_and_loses_access_after_revoke(): void
    {
        $this->enrollAdmin();
        $admin = end($this->cookies);
        [$id,$token] = $this->invite($this->programme());
        $this->defaultCookies = [];
        $this->accept($token)->assertOk();
        $this->cookie($this->postJson('/api/v1/auth/sessions/password', ['identifier' => 'coordinator-'.$this->id.'@example.invalid', 'password' => 'synthetic-password-only', '_token' => $this->csrf()])->assertOk());
        [$enrollment,$csrf] = $this->startEnrollment($id);
        $targetCookie = $this->cookie($this->confirm($enrollment, $csrf)->assertOk());
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('id', $id)->assertJsonPath('effectiveRoles.0', 'coordinator');
        $grant = $this->db->selectCollection('role_grants')->findOne(['user_id' => $id]);
        $this->withCookie('studentity_synthetic_m1', $admin);
        $this->postJson('/api/v1/admin/role-grants/'.$grant['_id'].'/revoke', ['decision' => 'revoke', 'reason' => 'Synthetic assignment ended', '_token' => $this->csrf()])->assertOk();
        $this->withCookie('studentity_synthetic_m1', $targetCookie)->getJson('/api/v1/me')->assertForbidden();
    }

    public function test_a_restored_old_grant_and_user_do_not_revive_revoked_authority(): void
    {
        $this->enrollAdmin();
        $admin = end($this->cookies);
        [$id,$token] = $this->invite($this->programme());
        $this->defaultCookies = [];
        $this->accept($token)->assertOk();
        $target = $this->cookie($this->postJson('/api/v1/auth/sessions/password', ['identifier' => 'coordinator-'.$this->id.'@example.invalid', 'password' => 'synthetic-password-only', '_token' => $this->csrf()])->assertOk());
        $user = $this->db->selectCollection('users')->findOne(['_id' => $id]);
        $grant = $this->db->selectCollection('role_grants')->findOne(['user_id' => $id]);
        $session = $this->db->selectCollection('user_sessions')->findOne(['user_id' => $id]);
        $this->withCookie('studentity_synthetic_m1', $admin);
        $this->postJson('/api/v1/admin/role-grants/'.$grant['_id'].'/revoke', ['decision' => 'revoke', 'reason' => 'Synthetic test', '_token' => $this->csrf()])->assertOk();
        $user['security_epoch'] = new Int64((int) (string) $user['security_epoch']);
        $session['security_epoch'] = new Int64((int) (string) $session['security_epoch']);
        $this->db->selectCollection('users')->replaceOne(['_id' => $id], $user);
        $this->db->selectCollection('role_grants')->replaceOne(['_id' => $grant['_id']], $grant);
        $this->db->selectCollection('user_sessions')->replaceOne(['_id' => $session['_id']], $session);
        $this->withCookie('studentity_synthetic_m1', $target)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_secrets_are_not_in_failures_audits_or_logs(): void
    {
        $this->enrollAdmin();
        [$id,$token] = $this->invite($this->programme());
        $messages = [];
        Log::listen(function (MessageLogged $event) use (&$messages): void {
            $messages[] = json_encode([$event->message, $event->context], JSON_THROW_ON_ERROR);
        });
        $this->defaultCookies = [];
        $bad = substr($token, 0, -1).(substr($token, -1) === 'a' ? 'b' : 'a');
        $messages[] = $this->accept($bad)->assertUnauthorized()->getContent();
        foreach ($this->db->selectCollection('audit_events')->find(['actor_user_id' => $this->id]) as $event) {
            $messages[] = json_encode($event, JSON_THROW_ON_ERROR);
        }
        self::assertNotEmpty($messages);
        foreach ($messages as $message) {
            foreach ([$token, Totp::base32($this->seed), config('synthetic_m1.mfa_key'), config('synthetic_m1.authentication_key'), 'synthetic-password-only'] as $secret) {
                self::assertStringNotContainsString($secret, $message);
            }
        }
    }

    public static function delayedMfaKinds(): array
    {
        return [['confirm'], ['verify']];
    }

    #[DataProvider('delayedMfaKinds')]
    public function test_code_expiring_between_validation_and_consumption_cannot_become_fresh_mfa(string $kind): void
    {
        if ($kind === 'verify') {
            $this->enrollAdmin();
            $this->defaultCookies = [];
            [$cookie,$csrf] = $this->signIn();
            $id = '';
            $code = Totp::code($this->seed, $this->step() + 1);
        } else {
            $this->staff();
            [$cookie] = $this->signIn();
            [$id,$csrf] = $this->startEnrollment();
            $code = Totp::code($this->seed, $this->step());
        }
        $offset = 0;
        $clock = function () use (&$offset): UTCDateTime {
            $now = iterator_to_array($this->db->command(['hello' => 1]), false)[0]['localTime'];

            return new UTCDateTime((int) (string) $now + $offset);
        };
        $access = new SyntheticStaffAccess($clock);
        $service = new SyntheticMfaService($access, app(SyntheticMfaCrypto::class), function () use (&$offset): void {
            $offset = 120000;
        });
        $this->app->instance(SyntheticMfaService::class, $service);
        $before = $this->db->selectCollection('user_sessions')->countDocuments(['user_id' => $this->id]);
        ($kind === 'confirm' ? $this->confirm($id, $csrf, $code) : $this->postJson('/api/v1/auth/sessions/mfa-verifications', ['oneTimeCode' => $code, '_token' => $csrf]))->assertUnauthorized();
        self::assertSame($before, $this->db->selectCollection('user_sessions')->countDocuments(['user_id' => $this->id]));
    }

    public function test_rotated_session_creation_and_mfa_timestamp_share_one_server_instant(): void
    {
        $this->staff();
        $this->signIn();
        [$id,$csrf] = $this->startEnrollment();
        $access = new SyntheticStaffAccess(function (): UTCDateTime {
            $now = iterator_to_array($this->db->command(['hello' => 1]), false)[0]['localTime'];

            return new UTCDateTime((int) (string) $now - 1000);
        });
        $this->app->instance(SyntheticMfaService::class, new SyntheticMfaService($access, app(SyntheticMfaCrypto::class)));
        $this->cookie($this->confirm($id, $csrf)->assertOk());
        $this->getJson('/api/v1/me')->assertOk();
    }

    public function test_mfa_and_admin_endpoints_require_cookie_authentication(): void
    {
        $this->postJson('/api/v1/auth/sessions/mfa-verifications', ['oneTimeCode' => '123456'])->assertStatus(419);
        $response = $this->get('/sanctum/csrf-cookie')->assertNoContent();
        $cookie = $this->cookie($response);
        $row = (new Client(config('synthetic_m1.uri')))->selectDatabase('studentity_synthetic_m1_sessions')->selectCollection('envelopes_v1')->findOne(['_id' => hash('sha256', $cookie)]);
        $token = json_decode(json_decode(app('encrypter')->decryptString($row['payload']->getData()), true)['payload_json'], true)['_token'];
        $this->postJson('/api/v1/auth/sessions/mfa-verifications', ['oneTimeCode' => '123456', '_token' => $token])->assertUnauthorized();
        $this->postJson('/api/v1/admin/coordinator-invitations', ['_token' => $token])->assertUnauthorized();
    }

    #[DataProvider('additionalFaults')]
    public function test_enrollment_and_invitation_issue_faults_leave_no_partial_state(string $ability): void
    {
        if ($ability === 'mfa.enrollment.start') {
            $this->staff();
            $this->signIn();
        } else {
            $this->enrollAdmin();
        }
        $program = $ability === 'admin.invite' ? $this->programme() : null;
        $before = $this->db->selectCollection('auth_challenges')->countDocuments(['user_id' => $this->id]);
        $this->faultAudit($ability);
        $messages = [];
        Log::listen(function (MessageLogged $event) use (&$messages): void {
            $messages[] = json_encode([$event->message, $event->context]);
        });
        $response = $ability === 'mfa.enrollment.start'
            ? $this->postJson('/api/v1/me/mfa-enrollments', ['password' => 'synthetic-password-only', '_token' => $this->csrf()])
            : $this->postJson('/api/v1/admin/coordinator-invitations', ['email' => 'fault-'.$this->id.'@example.invalid', 'programId' => $program, 'permissionKeys' => ['account.read'], '_token' => $this->csrf()]);
        foreach ($this->db->selectCollection('coordinator_invitations')->find(['invited_email' => 'fault-'.$this->id.'@example.invalid']) as $row) {
            $this->invites[] = $row['_id'];
        }
        $response->assertStatus(503);
        $messages[] = $response->getContent();
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertSame($before, $this->db->selectCollection('auth_challenges')->countDocuments(['user_id' => $this->id]));
        self::assertSame(0, $this->db->selectCollection('coordinator_invitations')->countDocuments(['invited_email' => 'fault-'.$this->id.'@example.invalid']));
        foreach ($messages as $message) {
            self::assertStringNotContainsString('synthetic-password-only', $message);
            self::assertStringNotContainsString('otpauth://', $message);
        }
        $this->restoreAudit();
    }

    public static function additionalFaults(): array
    {
        return [['mfa.enrollment.start'], ['admin.invite']];
    }
}
