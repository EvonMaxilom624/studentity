<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Infrastructure\SyntheticM1\SyntheticAccountState;
use App\Infrastructure\SyntheticM1\SyntheticSecuritySchema;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use MongoDB\BSON\Int64;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Client;
use MongoDB\Database;
use Tests\TestCase;

abstract class SyntheticM1TestCase extends TestCase
{
    protected string $id;

    protected $db;

    protected array $cookies = [];

    protected function setUp(): void
    {
        Env::getRepository()->set('STUDENTITY_SYNTHETIC_M1', 'true');
        parent::setUp();
        $this->withCredentials();
        config(['app.url' => 'http://localhost']);
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $this->db = (new Client(config('synthetic_m1.uri')))->selectDatabase('studentity_synthetic_m1_security');
        SyntheticSecuritySchema::check($this->db, true);
        $this->id = (string) Str::uuid();
        config(['synthetic_m1.throttle_namespace' => $this->id, 'synthetic_m1.notice_namespace' => $this->id]);
        $now = new UTCDateTime;
        $this->db->selectCollection('users')->insertOne(['_id' => $this->id, 'kind' => 'student', 'account_state' => 'active', 'system_id' => 'STY-2026-'.strtoupper(substr(str_replace('-', '', $this->id), 0, 8)), 'security_epoch' => new Int64(1), 'created_at' => $now, 'updated_at' => $now, 'schema_version' => 1]);
        $this->db->selectCollection('user_emails')->insertOne(['_id' => (string) Str::uuid(), 'user_id' => $this->id, 'email' => $this->id.'@example.invalid', 'email_normalized' => $this->id.'@example.invalid', 'is_current' => true, 'is_primary' => true, 'verified_at' => $now, 'created_at' => $now, 'schema_version' => 1]);
        $this->db->selectCollection('credentials')->insertOne(['_id' => (string) Str::uuid(), 'user_id' => $this->id, 'credential_type' => 'password', 'secret_hash' => Hash::make('synthetic-password-only'), 'created_at' => $now, 'schema_version' => 1]);
        $this->db->selectCollection('role_grants')->insertOne(['_id' => (string) Str::uuid(), 'user_id' => $this->id, 'role_name' => 'student', 'permission_set' => (object) ['account.read' => true], 'is_active' => true, 'granted_at' => $now, 'schema_version' => 1]);
        $this->authorizeFixtureState();
    }

    /** Explicit fixture authority, never a runtime first-login or recovery fallback. */
    protected function authorizeFixtureState(): void
    {
        $database = app('db')->connection('mongodb')->getDatabase();
        $session = $database->getManager()->startSession();
        try {
            $session->startTransaction();
            $context = (new SyntheticAccountState($database))->context($this->id, $session);
            (new Database($database->getManager(), 'studentity_synthetic_m1_authority'))->selectCollection('accounts')->replaceOne(
                ['_id' => $this->id],
                ['_id' => $this->id, 'epoch' => $context->securityEpoch, 'authorization' => $context->authorizationDigest(),
                    'credential_fingerprint' => SyntheticAccountState::credentialFingerprint($database, $this->id, $session)],
                ['session' => $session, 'upsert' => true]);
            $session->commitTransaction();
        } finally {
            if ($session->isInTransaction()) {
                $session->abortTransaction();
            }
            $session->endSession();
        }
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->id)) {
                $sessions = $this->db->selectCollection('user_sessions')->find(['user_id' => $this->id]);
                $client = new Client(config('synthetic_m1.uri'));
                $client->selectDatabase('studentity_synthetic_m1_authority')->selectCollection('accounts')->deleteOne(['_id' => $this->id]);
                foreach ($sessions as $session) {
                    $client->selectDatabase('studentity_synthetic_m1_authority')->selectCollection('sessions')->deleteOne(['_id' => bin2hex($session['session_digest']->getData())]);
                }
                foreach (['credentials', 'user_emails', 'role_grants', 'user_sessions'] as $name) {
                    $this->db->selectCollection($name)->deleteMany(['user_id' => $this->id]);
                }
                $client->selectDatabase('studentity_synthetic_m1_authority')->selectCollection('accounts')->deleteOne(['_id' => $this->id]);
                $client->selectDatabase('studentity_synthetic_m1_authority')->selectCollection('mfa_credentials_v1')->deleteOne(['_id' => $this->id]);
                $this->db->selectCollection('notice_acknowledgments')->deleteMany(['user_id' => $this->id]);
                $this->db->selectCollection('official_notice_versions')->deleteMany(['version_label' => $this->id]);
                $client->selectDatabase('studentity_synthetic_m1_authority')->selectCollection('notices')->deleteMany(['fixture_owner' => $this->id]);
                $this->db->selectCollection('audit_events')->deleteMany(['actor_user_id' => $this->id]);
                $this->db->selectCollection('users')->deleteOne(['_id' => $this->id]);
                $this->db->selectCollection('login_limits')->deleteOne(['_id' => 'synthetic-login:'.$this->id.':'.hash('sha256', '127.0.0.1')]);
                foreach ($this->cookies as $id) {
                    $client->selectDatabase('studentity_synthetic_m1_sessions')->selectCollection('envelopes_v1')->deleteOne(['_id' => hash('sha256', $id)]);
                }
            }
        } finally {
            Env::getRepository()->clear('STUDENTITY_SYNTHETIC_M1');
            parent::tearDown();
        }
    }

    protected function cookie($response): string
    {
        $id = $response->getCookie('studentity_synthetic_m1')->getValue();
        $this->cookies[] = $id;
        $this->withCookie('studentity_synthetic_m1', $id);

        return $id;
    }

    protected function signIn(): array
    {
        $response = $this->get('/sanctum/csrf-cookie')->assertNoContent();
        $old = $this->cookie($response);
        $handler = (new Client(config('synthetic_m1.uri')))->selectDatabase('studentity_synthetic_m1_sessions')->selectCollection('envelopes_v1');
        $row = $handler->findOne(['_id' => hash('sha256', $old)]);
        $json = json_decode(app('encrypter')->decryptString($row['payload']->getData()), true);
        $token = json_decode($json['payload_json'], true)['_token'];
        $response = $this->postJson('/api/v1/auth/sessions/password', ['identifier' => $this->id.'@example.invalid', 'password' => 'synthetic-password-only', '_token' => $token])->assertOk()->assertJsonStructure(['authenticated', 'mfaPending']);
        $id = $this->cookie($response);
        self::assertNotSame($old, $id);
        $row = $handler->findOne(['_id' => hash('sha256', $id)]);
        $json = json_decode(app('encrypter')->decryptString($row['payload']->getData()), true);
        $newToken = json_decode($json['payload_json'], true)['_token'];
        self::assertNotSame($token, $newToken);

        return [$id, $newToken, $old];
    }
}
