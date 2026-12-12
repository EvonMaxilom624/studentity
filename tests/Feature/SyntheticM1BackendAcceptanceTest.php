<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Security\AccessDecision;
use App\Domain\Security\AuthorityEvidence;
use App\Domain\Security\AuthorizationContext;
use App\Domain\Security\ResourceScope;
use App\Domain\Security\SecurityStateAuthority;
use App\Domain\Security\SecurityStateUnavailable;
use App\Infrastructure\Security\AccessDecisionAuditRecorder;
use App\Infrastructure\SyntheticM1\RequireSyntheticRuntime;
use App\Infrastructure\SyntheticM1\SyntheticAuthCrypto;
use App\Infrastructure\SyntheticM1\SyntheticNoticeAcknowledgmentService;
use App\Infrastructure\SyntheticM1\SyntheticNoticeVersions;
use App\Infrastructure\SyntheticM1\SyntheticSelfAccess;
use App\Infrastructure\SyntheticM1\SyntheticStaffAccess;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use MongoDB\BSON\Binary;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Client;
use MongoDB\Database;
use MongoDB\Driver\Session;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Process\Process;
use Tests\Support\SyntheticAuthenticatedErrorMatrix;
use Tests\Support\SyntheticM1TestCase;

require_once __DIR__.'/../Support/synthetic-authenticated-matrix.php';

final class SyntheticM1BackendAcceptanceTest extends SyntheticM1TestCase
{
    use SyntheticAuthenticatedErrorMatrix;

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

    private function notices(): array
    {
        foreach (['privacy_notice', 'terms'] as $kind) {
            $id = (string) Str::uuid();
            $hash = hash('sha256', 'SYNTHETIC NOTICE '.$kind.$this->id, true);
            $this->db->selectCollection('official_notice_versions')->insertOne(['_id' => $id, 'document_kind' => $kind, 'version_label' => $this->id, 'content_hash' => new Binary($hash), 'effective_at' => new UTCDateTime((time() - 10) * 1000), 'approval_id' => (string) Str::uuid(), 'stored_object_id' => (string) Str::uuid(), 'status' => 'active', 'schema_version' => 1]);
            $this->authority()->selectCollection('notices')->insertOne(['_id' => $this->id.':'.$kind, 'version_id' => $id, 'content_hash' => bin2hex($hash), 'metadata_hash' => SyntheticNoticeVersions::metadataHash($this->db->selectCollection('official_notice_versions')->findOne(['_id' => $id])), 'fixture_owner' => $this->id]);
        }

        return ['noticeVersion' => $this->id, 'termsVersion' => $this->id, 'acknowledged' => true];
    }

    private function interleave(\Closure $callback): void
    {
        $this->app->instance('acceptance.notice.boundary', new class($callback)
        {
            public function __construct(private \Closure $callback) {}

            public function handle($request, \Closure $next)
            {
                ($this->callback)();

                return $next($request);
            }
        });
        $this->app['router']->aliasMiddleware('acceptance.interleave', 'acceptance.notice.boundary');
        $this->app['router']->getRoutes()->getByName('synthetic.m1.notices')->middleware('acceptance.interleave');
    }

    #[DataProvider('credentialChanges')]
    public function test_current_read_rejects_selectively_restored_or_ambiguous_credentials(string $kind): void
    {
        $this->signIn();
        $this->getJson('/api/v1/me')->assertOk();
        if ($kind === 'missing') {
            $this->db->selectCollection('credentials')->deleteMany(['user_id' => $this->id, 'credential_type' => 'password']);
        } elseif ($kind === 'restored') {
            $this->db->selectCollection('credentials')->updateOne(['user_id' => $this->id, 'credential_type' => 'password'], ['$set' => ['secret_hash' => app('hash')->make('synthetic-old-backup-password')]]);
        } else {
            $this->db->selectCollection('credentials')->insertOne(['_id' => (string) Str::uuid(), 'user_id' => $this->id, 'credential_type' => 'password', 'secret_hash' => app('hash')->make('synthetic-second-password'), 'created_at' => new UTCDateTime, 'schema_version' => 1]);
        }
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public static function credentialChanges(): array
    {
        return [['missing'], ['restored'], ['duplicate']];
    }

    #[DataProvider('revocations')]
    public function test_notice_mutation_rechecks_authorization_after_route_admission(string $kind): void
    {
        [$cookie] = $this->signIn();
        $body = $this->notices();
        $this->interleave(function () use ($kind, $cookie): void {
            if ($kind === 'grant') {
                $this->db->selectCollection('role_grants')->updateOne(['user_id' => $this->id], ['$set' => ['is_active' => false]]);
            } elseif ($kind === 'local_session') {
                $this->db->selectCollection('user_sessions')->updateOne(['user_id' => $this->id], ['$set' => ['revoked_at' => new UTCDateTime]]);
            } else {
                $this->authority()->selectCollection('sessions')->updateOne(['_id' => hash('sha256', $cookie)], ['$set' => ['revoked' => true]]);
            }
        });
        $r = $this->postJson('/api/v1/me/notice-acknowledgments', $body + ['_token' => $this->csrf()]);
        self::assertContains($r->status(), [401, 403, 409, 503]);
        self::assertSame(0, $this->db->selectCollection('notice_acknowledgments')->countDocuments(['user_id' => $this->id]));
    }

    public static function revocations(): array
    {
        return [['grant'], ['local_session'], ['authority_session']];
    }

    public function test_credential_admission_counters_do_not_invalidate_current_session(): void
    {
        $this->signIn();
        $this->db->selectCollection('credentials')->updateOne(['user_id' => $this->id], ['$inc' => ['auth_admission_revision' => 1]]);
        $this->getJson('/api/v1/me')->assertOk();
    }

    #[DataProvider('noticeChanges')]
    public function test_notice_publication_change_after_resolution_rolls_back_acknowledgment(string $kind): void
    {
        [$cookie] = $this->signIn();
        $body = $this->notices();
        $access = app(SyntheticStaffAccess::class);
        $service = new SyntheticNoticeAcknowledgmentService($access, app(SyntheticSelfAccess::class), function () use ($kind): void {
            $pin = $this->authority()->selectCollection('notices')->findOne(['_id' => $this->id.':terms']);
            if ($kind === 'pin') {
                $this->authority()->selectCollection('notices')->updateOne(['_id' => $pin['_id']], ['$set' => ['content_hash' => str_repeat('b', 64)]]);
            } else {
                $change = match ($kind) {
                    'retired' => ['status' => 'retired'],
                    'content' => ['content_hash' => new Binary(hash('sha256', 'changed-after-resolve', true))],
                    'future' => ['effective_at' => new UTCDateTime((time() + 300) * 1000)],
                };
                $this->db->selectCollection('official_notice_versions')->updateOne(['_id' => $pin['version_id']], ['$set' => $change]);
            }
        });
        $status = 200;
        try {
            $service->acknowledge($this->id, hash('sha256', $cookie), $body);
        } catch (HttpExceptionInterface $e) {
            $status = $e->getStatusCode();
        }
        self::assertSame(409, $status);
        self::assertSame(0, $this->db->selectCollection('notice_acknowledgments')->countDocuments(['user_id' => $this->id]));
    }

    public static function noticeChanges(): array
    {
        return [['pin'], ['retired'], ['content'], ['future']];
    }

    public function test_passwordless_student_session_remains_valid_with_authoritative_empty_credential_set(): void
    {
        $this->db->selectCollection('credentials')->deleteMany(['user_id' => $this->id]);
        $this->authorizeFixtureState();
        config(['synthetic_m1.authentication_key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->csrf();
        $r = $this->postJson('/api/v1/auth/sessions/otp-challenges', ['email' => $this->id.'@example.invalid', '_token' => $this->csrf()])->assertStatus(202);
        $id = $r->json('challengeId');
        try {
            $row = $this->authority()->selectCollection('authentication_mailbox_v1')->findOne(['_id' => $id]);
            $cipher = app(SyntheticAuthCrypto::class)->cipher();
            $mail = json_decode($cipher->open($row['ciphertext'], $cipher->keyId, 'synthetic.auth.mail.v1:'.$id), true);
            $this->cookie($this->postJson('/api/v1/auth/sessions/otp-verifications', ['challengeId' => $id, 'oneTimeCode' => $mail['secret'], '_token' => $this->csrf()])->assertOk());
            $this->getJson('/api/v1/me')->assertOk();
        } finally {
            $this->db->selectCollection('auth_challenges')->deleteOne(['_id' => $id]);
            $this->authority()->selectCollection('authentication_challenges_v1')->deleteOne(['_id' => $id]);
            $this->authority()->selectCollection('authentication_mailbox_v1')->deleteOne(['_id' => $id]);
        }
    }

    public function test_material_notice_renewal_retains_old_acknowledgments_and_separate_consent(): void
    {
        $this->signIn();
        $body = $this->notices();
        $this->postJson('/api/v1/me/notice-acknowledgments', $body + ['_token' => $this->csrf()])->assertOk();
        $before = $this->db->selectCollection('notice_acknowledgments')->find(['user_id' => $this->id], ['sort' => ['_id' => 1]])->toArray();
        $label = substr($this->id, 0, 30).'-v2';
        foreach (['privacy_notice', 'terms'] as $kind) {
            $old = $this->authority()->selectCollection('notices')->findOne(['_id' => $this->id.':'.$kind]);
            $this->db->selectCollection('official_notice_versions')->updateOne(['_id' => $old['version_id']], ['$set' => ['status' => 'retired']]);
            $id = (string) Str::uuid();
            $hash = hash('sha256', 'SYNTHETIC RENEWED '.$kind.$this->id, true);
            $this->db->selectCollection('official_notice_versions')->insertOne(['_id' => $id, 'document_kind' => $kind, 'version_label' => $label, 'content_hash' => new Binary($hash), 'effective_at' => new UTCDateTime((time() - 1) * 1000), 'approval_id' => (string) Str::uuid(), 'stored_object_id' => (string) Str::uuid(), 'status' => 'active', 'schema_version' => 1]);
            $this->authority()->selectCollection('notices')->updateOne(['_id' => $old['_id']], ['$set' => ['version_id' => $id, 'content_hash' => bin2hex($hash), 'metadata_hash' => SyntheticNoticeVersions::metadataHash($this->db->selectCollection('official_notice_versions')->findOne(['_id' => $id]))]]);
        }
        try {
            $new = ['noticeVersion' => $label, 'termsVersion' => $label, 'acknowledged' => true];
            $this->postJson('/api/v1/me/notice-acknowledgments', $new + ['_token' => $this->csrf()])->assertOk();
            $this->postJson('/api/v1/me/notice-acknowledgments', $new + ['_token' => $this->csrf()])->assertOk();
            $this->postJson('/api/v1/me/notice-acknowledgments', $body + ['_token' => $this->csrf()])->assertStatus(409);
            self::assertSame(4, $this->db->selectCollection('notice_acknowledgments')->countDocuments(['user_id' => $this->id]));
            foreach ($before as $row) {
                self::assertEquals($row, $this->db->selectCollection('notice_acknowledgments')->findOne(['_id' => $row['_id']]));
            }
            self::assertSame(0, $this->db->selectCollection('processing_consents')->countDocuments(['user_id' => $this->id]));
        } finally {
            $this->db->selectCollection('official_notice_versions')->deleteMany(['version_label' => $label]);
        }
    }

    private function apiRoutes(): array
    {
        $routes = [];
        foreach ($this->app['router']->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v1/') && str_contains($route->getActionName(), 'SyntheticM1')) {
                $uri = '/'.preg_replace('/\{[^}]+\}/', (string) Str::uuid(), $route->uri());
                foreach (array_diff($route->methods(), ['HEAD', 'OPTIONS']) as $method) {
                    $routes[] = [$method, $uri];
                }
            }
        }
        self::assertGreaterThanOrEqual(20, count($routes));

        return $routes;
    }

    public function test_all_registered_mutations_require_csrf_before_processing_private_payload(): void
    {
        $this->csrf();
        foreach ($this->apiRoutes() as [$method,$uri]) {
            if ($method === 'GET') {
                continue;
            }
            $this->json($method, $uri, ['password' => 'synthetic-canary-password', 'token' => 'synthetic-canary-token'])->assertStatus(419);
        }
    }

    public function test_all_registered_route_errors_omit_private_payload_canaries_and_internal_details(): void
    {
        config(['synthetic_m1.registration_key' => 'base64:'.base64_encode(random_bytes(32)), 'synthetic_m1.authentication_key' => 'base64:'.base64_encode(random_bytes(32)), 'synthetic_m1.mfa_key' => 'base64:'.base64_encode(random_bytes(32))]);
        $messages = [];
        Log::listen(function (MessageLogged $event) use (&$messages): void {
            $messages[] = json_encode([$event->message, $event->context]);
        });
        $canary = 'SYNTHETIC-PRIVATE-CANARY-'.Str::uuid();
        foreach ($this->apiRoutes() as [$method,$uri]) {
            $r = $this->json($method, $uri, ['password' => $canary, 'token' => $canary, 'oneTimeCode' => $canary, 'privateKey' => $canary, 'rawDocument' => $canary, '_token' => $this->csrf()]);
            self::assertContains($r->status(), [401, 403, 404, 409, 422, 503], $method.' '.$uri);
            self::assertStringContainsString('application/problem+json', (string) $r->headers->get('Content-Type'));
            $messages[] = $r->getContent();
        }
        foreach ($messages as $message) {
            self::assertStringNotContainsString($canary, $message);
            self::assertStringNotContainsString('vendor/laravel', $message);
            self::assertStringNotContainsString('secret_hash', $message);
        }
    }

    private function noticeRace(array $operations, string $cookie, array $body): array
    {
        $barrier = (string) Str::uuid();
        $workers = [];
        try {
            foreach ($operations as $op) {
                $worker = new Process([PHP_BINARY, base_path('tests/Support/synthetic-notice-worker.php')], base_path(), ['APP_ENV' => 'testing', 'STUDENTITY_SYNTHETIC_M1' => 'true']);
                $worker->setInput(json_encode($op + ['barrier' => $barrier, 'user' => $this->id, 'digest' => hash('sha256', $cookie), 'body' => $body], JSON_THROW_ON_ERROR));
                $worker->setTimeout(30);
                $worker->start();
                $workers[] = $worker;
            }
            $results = [];
            foreach ($workers as $worker) {
                $worker->wait();
                self::assertSame(0, $worker->getExitCode());
                $results[] = json_decode($worker->getOutput(), true, 16, JSON_THROW_ON_ERROR)['status'];
            }

            return $results;
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop(0);
                }
            }
            $this->db->selectCollection('notice_test_barriers')->deleteOne(['_id' => $barrier]);
        }
    }

    public function test_concurrent_acknowledgments_preserve_one_record_and_audit_per_exact_version(): void
    {
        [$cookie] = $this->signIn();
        $body = $this->notices();
        $results = $this->noticeRace([['kind' => 'ack'], ['kind' => 'ack']], $cookie, $body);
        self::assertContains(200, $results);
        foreach ($results as $status) {
            self::assertContains($status, [200, 409]);
        }
        $this->postJson('/api/v1/me/notice-acknowledgments', $body + ['_token' => $this->csrf()])->assertOk();
        self::assertSame(2, $this->db->selectCollection('notice_acknowledgments')->countDocuments(['user_id' => $this->id]));
        self::assertSame(2, $this->db->selectCollection('audit_events')->countDocuments(['actor_user_id' => $this->id, 'event_redacted.ability' => 'notice.acknowledge']));
    }

    public function test_publication_committed_in_another_process_before_consume_rejects_stale_ack(): void
    {
        [$cookie] = $this->signIn();
        $body = $this->notices();
        $newId = (string) Str::uuid();
        try {
            $results = $this->noticeRace([['kind' => 'ack'], ['kind' => 'publish', 'newId' => $newId, 'newLabel' => 'v2-'.substr($this->id, 0, 30)]], $cookie, $body);
            self::assertSame([409, 200], $results);
            self::assertSame(0, $this->db->selectCollection('notice_acknowledgments')->countDocuments(['user_id' => $this->id]));
        } finally {
            $this->db->selectCollection('official_notice_versions')->deleteOne(['_id' => $newId]);
        }
    }

    public function test_notice_audit_failure_rolls_back_all_versions_and_keeps_failure_logs_closed(): void
    {
        $this->signIn();
        $body = $this->notices();
        $this->app->bind(AccessDecisionAuditRecorder::class, fn () => new class(app('db')->connection('mongodb')->getDatabase()) extends AccessDecisionAuditRecorder
        {
            public function record(?AuthorizationContext $context, ResourceScope $scope, string $ability, AccessDecision $decision, string $correlationId, ?Session $session = null): void
            {
                if ($ability === 'notice.acknowledge') {
                    throw new SecurityStateUnavailable('synthetic-private-notice-acceptance-fault');
                }
                parent::record($context, $scope, $ability, $decision, $correlationId, $session);
            }
        });
        $messages = [];
        Log::listen(function (MessageLogged $event) use (&$messages): void {
            $messages[] = json_encode([$event->message, $event->context]);
        });
        $messages[] = $this->postJson('/api/v1/me/notice-acknowledgments', $body + ['_token' => $this->csrf()])->assertStatus(503)->getContent();
        self::assertSame(0, $this->db->selectCollection('notice_acknowledgments')->countDocuments(['user_id' => $this->id]));
        self::assertSame(1, $this->db->selectCollection('audit_events')->countDocuments(['actor_user_id' => $this->id, 'action' => 'authentication.decision', 'event_redacted.allowed' => false]));
        foreach ($messages as $message) {
            self::assertStringNotContainsString('synthetic-private-notice-acceptance-fault', $message);
        }
        $this->app->instance(AccessDecisionAuditRecorder::class, new AccessDecisionAuditRecorder(app('db')->connection('mongodb')->getDatabase()));
        $this->postJson('/api/v1/me/notice-acknowledgments', $body + ['_token' => $this->csrf()])->assertOk();
    }

    public function test_all_twenty_existing_contract_operations_are_registered_with_synthetic_guard(): void
    {
        // Read contract columns only. Proposal status/evidence is owned by the second LLM,
        // and presence here is not a claim of release/institutional acceptance.
        $handle = fopen(base_path('docs/proposals/m1_api_execution_status.csv'), 'rb');
        try {
            $header = fgetcsv($handle, 0, ',', '"', '');
            $count = 0;
            while (($values = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                $row = array_combine($header, $values);
                $path = '/api/v1'.preg_replace('/\{[^}]+\}/', (string) Str::uuid(), $row['path_from_existing_API_spec']);
                $route = $this->app['router']->getRoutes()->match(Request::create($path, $row['method']));
                self::assertStringContainsString('SyntheticM1', $route->getActionName());
                self::assertContains(RequireSyntheticRuntime::class, $route->gatherMiddleware());
                $count++;
            }
            self::assertSame(20, $count);
        } finally {
            fclose($handle);
        }
    }

    #[DataProvider('metadataFields')]
    public function test_local_publication_metadata_cannot_be_substituted_before_resolution(string $field): void
    {
        $this->signIn();
        $body = $this->notices();
        $pin = $this->authority()->selectCollection('notices')->findOne(['_id' => $this->id.':terms']);
        $value = match ($field) {
            'version_label' => 'substituted-'.substr($this->id, 0, 20),
            'effective_at' => new UTCDateTime((time() - 120) * 1000),
            default => (string) Str::uuid(),
        };
        $this->db->selectCollection('official_notice_versions')->updateOne(['_id' => $pin['version_id']], ['$set' => [$field => $value]]);
        if ($field === 'version_label') {
            $body['termsVersion'] = $value;
        }
        try {
            $this->postJson('/api/v1/me/notice-acknowledgments', $body + ['_token' => $this->csrf()])->assertStatus(409);
            self::assertSame(0, $this->db->selectCollection('notice_acknowledgments')->countDocuments(['user_id' => $this->id]));
        } finally {
            if ($field === 'version_label') {
                $this->db->selectCollection('official_notice_versions')->deleteOne(['_id' => $pin['version_id']]);
            }
        }
    }

    public static function metadataFields(): array
    {
        return [['approval_id'], ['stored_object_id'], ['version_label'], ['effective_at']];
    }

    public function test_incomplete_authority_metadata_is_not_blessed_from_local_notice_data(): void
    {
        $this->signIn();
        $body = $this->notices();
        $this->authority()->selectCollection('notices')->updateOne(['_id' => $this->id.':terms'], ['$unset' => ['metadata_hash' => '']]);
        $this->postJson('/api/v1/me/notice-acknowledgments', $body + ['_token' => $this->csrf()])->assertStatus(503);
        self::assertSame(0, $this->db->selectCollection('notice_acknowledgments')->countDocuments(['user_id' => $this->id]));
        self::assertFalse(isset($this->authority()->selectCollection('notices')->findOne(['_id' => $this->id.':terms'])['metadata_hash']));
    }

    public function test_authenticated_student_error_matrix(): void
    {
        $this->signIn();
        $this->authenticatedErrorMatrix('student');
    }

    #[DataProvider('logoutFaults')]
    public function test_logout_uncertainty_cleans_transport_and_never_reports_success(string $fault): void
    {
        [$cookie,$csrf] = $this->signIn();
        $digest = hash('sha256', $cookie);
        if ($fault === 'authority') {
            $real = app(SecurityStateAuthority::class);
            $this->app->instance(SecurityStateAuthority::class, new class($real) implements SecurityStateAuthority
            {
                public function __construct(private SecurityStateAuthority $real) {}

                public function evidence(string $u, string $d): ?AuthorityEvidence
                {
                    return $this->real->evidence($u, $d);
                }

                public function revoke(string $u, string $d): void
                {
                    throw new \RuntimeException('synthetic-private-logout-fault');
                }
            });
        } else {
            $this->app->instance(AccessDecisionAuditRecorder::class, new class(app('db')->connection('mongodb')->getDatabase()) extends AccessDecisionAuditRecorder
            {
                public function record(?AuthorizationContext $c, ResourceScope $s, string $ability, AccessDecision $d, string $id, ?Session $tx = null): void
                {
                    if ($ability === 'session.revoke') {
                        throw new SecurityStateUnavailable('synthetic-private-logout-fault');
                    }
                    parent::record($c, $s, $ability, $d, $id, $tx);
                }
            });
        }
        $messages = [];
        Log::listen(function (MessageLogged $event) use (&$messages): void {
            $messages[] = json_encode([$event->message, $event->context]);
        });
        $r = $this->deleteJson('/api/v1/auth/sessions/current', ['_token' => $csrf])->assertStatus(503);
        self::assertStringContainsString('no-store', (string) $r->headers->get('Cache-Control'));
        $messages[] = $r->getContent();
        foreach ($messages as $m) {
            self::assertStringNotContainsString('synthetic-private-logout-fault', $m);
            self::assertStringNotContainsString($cookie, $m);
        }
        $pin = $this->authority()->selectCollection('sessions')->findOne(['_id' => $digest]);
        self::assertSame($fault === 'audit', $pin['revoked']);
        self::assertFalse(isset($this->db->selectCollection('user_sessions')->findOne(['user_id' => $this->id])['revoked_at']));
        $this->withCookie('studentity_synthetic_m1', $cookie);
        self::assertContains($this->getJson('/api/v1/me')->status(), [401, 409]);
    }

    public static function logoutFaults(): array
    {
        return [['authority'], ['audit']];
    }
}
