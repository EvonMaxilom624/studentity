<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Infrastructure\SyntheticM1\SyntheticCredentialProvider;
use App\Models\AuthenticatedUser;
use Illuminate\Hashing\BcryptHasher;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Client;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SyntheticM1TestCase;

final class SyntheticM1PasswordAliasTest extends SyntheticM1TestCase
{
    private function officialAlias(string $value, array $overrides = []): void
    {
        $this->db->selectCollection('student_identifiers')->insertOne(array_replace([
            '_id' => (string) Str::uuid(), 'student_id' => $this->id,
            'identifier_type' => 'university_id', 'identifier_value' => $value,
            'identifier_value_normalized' => $value, 'is_current' => true,
            'verified_at' => new UTCDateTime, 'created_at' => new UTCDateTime, 'schema_version' => 1,
        ], $overrides));
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->id)) {
                $this->db->selectCollection('student_identifiers')->deleteMany(['student_id' => $this->id]);
            }
        } finally {
            parent::tearDown();
        }
    }

    #[DataProvider('validAliases')]
    public function test_verified_aliases_resolve_the_same_account(string $type): void
    {
        $systemId = $this->db->selectCollection('users')->findOne(['_id' => $this->id])['system_id'];
        $official = 'SYN-'.$this->id;
        $this->officialAlias($official);
        $alias = match ($type) {
            'email' => strtoupper($this->id.'@example.invalid'),
            'system' => $systemId,
            'university' => ' '.$official.' ',
        };
        $response = $this->attempt($alias)->assertOk()->assertJson(['authenticated' => true, 'mfaPending' => false]);
        $this->cookie($response);
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('id', $this->id);
    }

    public static function validAliases(): array
    {
        return [['email'], ['system'], ['university']];
    }

    #[DataProvider('ineligibleAliases')]
    public function test_unverified_retired_and_historical_ids_cannot_authenticate(string $state): void
    {
        $alias = 'SYN-'.$this->id;
        $this->officialAlias($alias, match ($state) {
            'unverified' => ['is_current' => true],
            'retired' => ['retired_at' => new UTCDateTime],
            'historical' => ['identifier_type' => 'retired_system_id'],
            'not_current' => ['is_current' => false],
        });
        if ($state === 'unverified') {
            $this->db->selectCollection('student_identifiers')->updateOne(['student_id' => $this->id], ['$unset' => ['verified_at' => '']]);
        }
        $this->attempt($alias)->assertUnauthorized();
    }

    public static function ineligibleAliases(): array
    {
        return [['unverified'], ['retired'], ['historical'], ['not_current']];
    }

    public function test_alias_collision_between_email_and_another_students_official_id_is_denied(): void
    {
        $alias = $this->id.'@example.invalid';
        $this->officialAlias($alias, ['student_id' => 'other-synthetic-'.$this->id]);
        try {
            $this->attempt($alias)->assertUnauthorized();
            self::assertSame(0, $this->db->selectCollection('user_sessions')->countDocuments(['user_id' => $this->id]));
        } finally {
            $this->db->selectCollection('student_identifiers')->deleteMany(['student_id' => 'other-synthetic-'.$this->id]);
        }
    }

    public function test_multiple_alias_namespaces_for_one_account_are_not_ambiguous(): void
    {
        $this->officialAlias($this->id.'@example.invalid');
        $this->cookie($this->attempt()->assertOk());
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('id', $this->id);
    }

    public function test_staff_cannot_use_a_student_university_alias(): void
    {
        $this->officialAlias('SYN-'.$this->id);
        $this->db->selectCollection('users')->updateOne(['_id' => $this->id], ['$set' => ['kind' => 'coordinator'], '$unset' => ['system_id' => '']]);
        $this->attempt('SYN-'.$this->id)->assertUnauthorized();
    }

    public function test_missing_alias_still_performs_password_verification_work(): void
    {
        $hasher = new class(['rounds' => 4]) extends BcryptHasher
        {
            public int $checks = 0;

            public function check(#[\SensitiveParameter] $value, $hashedValue, array $options = [])
            {
                $this->checks++;

                return parent::check($value, $hashedValue, $options);
            }
        };
        Auth::provider('synthetic-m1', fn () => new SyntheticCredentialProvider($hasher, AuthenticatedUser::class));
        $this->attempt('absent-'.$this->id.'@example.invalid')->assertUnauthorized();
        self::assertSame(1, $hasher->checks);
        $this->attempt(null, 'wrong-password')->assertUnauthorized();
        self::assertSame(2, $hasher->checks);
    }

    public function test_malformed_stored_hash_is_a_generic_rejection(): void
    {
        $this->db->selectCollection('credentials')->updateOne(['user_id' => $this->id], ['$set' => ['secret_hash' => 'invalid-synthetic-hash']]);
        $this->attempt()->assertUnauthorized();
    }

    #[DataProvider('restrictedStudentStates')]
    public function test_former_students_can_log_in_for_restricted_self_access(string $state): void
    {
        $this->db->selectCollection('users')->updateOne(['_id' => $this->id], ['$set' => ['account_state' => $state]]);
        $this->authorizeFixtureState();
        $this->cookie($this->attempt()->assertOk());
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('id', $this->id);
    }

    public static function restrictedStudentStates(): array
    {
        return [['inactive'], ['withdrawn'], ['graduated'], ['provisional']];
    }

    public function test_dummy_password_cannot_authenticate_missing_or_ambiguous_identities(): void
    {
        $this->attempt('absent-'.$this->id.'@example.invalid', 'synthetic-noncredential-placeholder')->assertUnauthorized();
        $this->officialAlias($this->id.'@example.invalid', ['student_id' => 'other-synthetic-'.$this->id]);
        try {
            $this->attempt(null, 'synthetic-noncredential-placeholder')->assertUnauthorized();
            self::assertSame(0, $this->db->selectCollection('user_sessions')->countDocuments(['user_id' => $this->id]));
        } finally {
            $this->db->selectCollection('student_identifiers')->deleteMany(['student_id' => 'other-synthetic-'.$this->id]);
        }
    }

    private function csrf(): string
    {
        $response = $this->get('/sanctum/csrf-cookie')->assertNoContent();
        $cookie = $this->cookie($response);
        $row = (new Client(config('synthetic_m1.uri')))->selectDatabase('studentity_synthetic_m1_sessions')
            ->selectCollection('envelopes_v1')->findOne(['_id' => hash('sha256', $cookie)]);

        return json_decode(json_decode(app('encrypter')->decryptString($row['payload']->getData()), true)['payload_json'], true)['_token'];
    }

    private function attempt(?string $alias = null, string $password = 'synthetic-password-only')
    {
        return $this->postJson('/api/v1/auth/sessions/password', [
            'identifier' => $alias ?? $this->id.'@example.invalid',
            'password' => $password, '_token' => $this->csrf(),
        ]);
    }

    public function test_retired_email_cannot_authenticate_even_when_current_flag_is_stale(): void
    {
        $this->db->selectCollection('user_emails')->updateOne(['user_id' => $this->id], ['$set' => ['retired_at' => new UTCDateTime]]);
        $this->attempt()->assertUnauthorized();
        self::assertSame(0, $this->db->selectCollection('user_sessions')->countDocuments(['user_id' => $this->id]));
    }

    public function test_inactive_staff_cannot_start_even_an_mfa_pending_session(): void
    {
        $this->db->selectCollection('users')->updateOne(['_id' => $this->id], ['$set' => ['kind' => 'coordinator', 'account_state' => 'inactive'], '$unset' => ['system_id' => '']]);
        $this->db->selectCollection('role_grants')->updateOne(['user_id' => $this->id], ['$set' => ['role_name' => 'coordinator', 'program_id' => (string) Str::uuid()]]);
        $this->attempt()->assertUnauthorized();
        self::assertSame(0, $this->db->selectCollection('user_sessions')->countDocuments(['user_id' => $this->id]));
    }

    public function test_duplicate_active_password_credentials_fail_closed(): void
    {
        $credential = (array) $this->db->selectCollection('credentials')->findOne(['user_id' => $this->id]);
        $credential['_id'] = (string) Str::uuid();
        $this->db->selectCollection('credentials')->insertOne($credential);
        $this->attempt()->assertUnauthorized();
    }

    public function test_invalidated_password_is_ignored_when_one_current_password_remains(): void
    {
        $credential = (array) $this->db->selectCollection('credentials')->findOne(['user_id' => $this->id]);
        $credential['_id'] = (string) Str::uuid();
        $credential['invalidated_at'] = new UTCDateTime;
        $this->db->selectCollection('credentials')->insertOne($credential);
        $response = $this->attempt()->assertOk()->assertJson(['authenticated' => true, 'mfaPending' => false]);
        $this->cookie($response);
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('id', $this->id);
    }

    public function test_failed_login_responses_do_not_disclose_account_or_alias_state(): void
    {
        $bodies = [];
        foreach (['missing', 'wrong_password', 'unverified', 'disabled'] as $state) {
            if ($state === 'unverified') {
                $this->db->selectCollection('user_emails')->updateOne(['user_id' => $this->id], ['$unset' => ['verified_at' => '']]);
            }
            if ($state === 'disabled') {
                $this->db->selectCollection('user_emails')->updateOne(['user_id' => $this->id], ['$set' => ['verified_at' => new UTCDateTime]]);
                $this->db->selectCollection('users')->updateOne(['_id' => $this->id], ['$set' => ['account_state' => 'disabled']]);
            }
            $response = $this->attempt($state === 'missing' ? 'absent-'.$this->id.'@example.invalid' : null, $state === 'wrong_password' ? 'incorrect-synthetic-password' : 'synthetic-password-only')->assertUnauthorized()->assertHeader('Cache-Control');
            $body = $response->json();
            unset($body['correlationId']);
            $bodies[] = $body;
            self::assertSame(0, $this->db->selectCollection('user_sessions')->countDocuments(['user_id' => $this->id]));
        }
        foreach ($bodies as $body) {
            self::assertSame($bodies[0], $body);
        }
    }
}
