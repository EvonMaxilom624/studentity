<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Security\AccessDecision;
use App\Domain\Security\AuthorizationContext;
use App\Domain\Security\ResourceScope;
use App\Infrastructure\Security\AccessDecisionAuditRecorder;
use App\Infrastructure\SyntheticM1\SyntheticIdentityRegistry;
use App\Infrastructure\SyntheticM1\SyntheticLoginLimiter;
use App\Infrastructure\SyntheticM1\SyntheticRecoveryReconciliationController;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use MongoDB\Client;
use MongoDB\Database;
use MongoDB\Driver\Exception\ConnectionTimeoutException;
use MongoDB\Driver\Manager;
use MongoDB\Driver\Session;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Support\SyntheticM1TestCase;

final class SyntheticM1RecoveryReconciliationHttpTest extends SyntheticM1TestCase
{
    private array $cases = [];

    private array $auditCorrelations = [];

    private array $messages = [];

    protected function setUp(): void
    {
        parent::setUp();
        Log::listen(function (MessageLogged $event): void {
            $this->messages[] = json_encode([$event->message, $event->context], JSON_THROW_ON_ERROR);
        });
        config(['synthetic_m1.authentication_key' => 'base64:'.base64_encode(random_bytes(32)), 'synthetic_m1.mfa_key' => 'base64:'.base64_encode(random_bytes(32))]);
    }

    private function csrf(): string
    {
        $cookie = $this->cookie($this->get('/sanctum/csrf-cookie')->assertNoContent());
        $row = (new Client(config('synthetic_m1.uri')))->selectDatabase('studentity_synthetic_m1_sessions')->selectCollection('envelopes_v1')->findOne(['_id' => hash('sha256', $cookie)]);

        return json_decode(json_decode(app('encrypter')->decryptString($row['payload']->getData()), true)['payload_json'], true)['_token'];
    }

    private function body(string $operation): array
    {
        $case = (string) Str::uuid();
        $this->cases[] = $case;

        return ['caseId' => $case, 'token' => str_repeat('a', 64)] + ($operation === 'lost-email'
            ? ['newPassword' => 'synthetic-reconcile-password'] : ['oneTimeCode' => '123456']);
    }

    #[DataProvider('operations')]
    public function test_reconciliation_requires_real_csrf(string $operation): void
    {
        $this->csrf();
        $this->postJson('/api/v1/auth/'.$operation.'-recovery-reconciliations', $this->body($operation))->assertStatus(419)->assertHeader('Content-Type', 'application/problem+json');
    }

    #[DataProvider('operations')]
    public function test_unknown_case_and_extra_owner_fields_are_closed(string $operation): void
    {
        $token = $this->csrf();
        $body = $this->body($operation) + ['_token' => $token];
        $route = '/api/v1/auth/'.$operation.'-recovery-reconciliations';
        $r = $this->postJson($route, $body)->assertUnauthorized()->assertJsonMissingPath('outcome')->assertJsonStructure(['code', 'correlationId']);
        self::assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        self::assertSame([], $r->headers->getCookies());
        self::assertStringNotContainsString($body['token'], $r->getContent());
        $this->assertClosedAudit($r, $body['caseId']);
        $invalid = $this->postJson($route, $body + ['userId' => $this->id])->assertStatus(422);
        $this->assertClosedAudit($invalid, $body['caseId']);
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    #[DataProvider('operations')]
    public function test_audit_failure_closes_reconciliation_without_exposing_proof(string $operation): void
    {
        $token = $this->csrf();
        $body = $this->body($operation) + ['_token' => $token];
        $this->app->instance(AccessDecisionAuditRecorder::class, new class($this->db) extends AccessDecisionAuditRecorder
        {
            public function record(?AuthorizationContext $context, ResourceScope $scope, string $ability, AccessDecision $decision, string $correlationId, ?Session $session = null): void
            {
                throw new \RuntimeException('synthetic-private-receipt-audit-fault');
            }
        });
        $r = $this->postJson('/api/v1/auth/'.$operation.'-recovery-reconciliations', $body)->assertStatus(503)->assertJsonMissingPath('outcome');
        self::assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        self::assertSame([], $r->headers->getCookies());
        self::assertStringNotContainsString($body['token'], $r->getContent());
        self::assertStringNotContainsString('synthetic-private-receipt-audit-fault', $r->getContent());
    }

    private function assertClosedAudit($response, ?string $case): void
    {
        $correlation = $response->json('correlationId');
        self::assertTrue(Str::isUuid($correlation));
        $this->auditCorrelations[] = $correlation;
        $rows = $this->db->selectCollection('audit_events')->find(['correlation_id' => $correlation])->toArray();
        self::assertCount(1, $rows, 'Exactly one durable event must match the public error correlation.');
        $row = $rows[0];
        self::assertSame('recovery_reconciliation', $row['target_type']);
        self::assertFalse($row['event_redacted']['allowed']);
        self::assertArrayNotHasKey('actor_user_id', (array) $row);
        if ($case === null) {
            self::assertArrayNotHasKey('target_id', (array) $row);
        } else {
            self::assertSame($case, $row['target_id']);
        }
        self::assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        self::assertSame([], $response->headers->getCookies());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
    }

    #[DataProvider('invalidInputs')]
    public function test_validation_denials_have_closed_correlated_audits(string $operation, string $invalid): void
    {
        $csrf = $this->csrf();
        $body = $this->body($operation) + ['_token' => $csrf];
        $canary = 'SYNTHETIC-PRIVATE-RECONCILIATION-'.Str::uuid();
        $case = $body['caseId'];
        match ($invalid) {
            'extra' => $body['rawDocument'] = $canary,
            'case' => $body['caseId'] = $canary,
            'command' => $body[$operation === 'lost-email' ? 'newPassword' : 'oneTimeCode'] = [$canary],
        };
        $r = $this->postJson('/api/v1/auth/'.$operation.'-recovery-reconciliations', $body)->assertStatus(422);
        $this->assertClosedAudit($r, $invalid === 'case' ? null : $case);
        foreach (array_merge($this->messages, [$r->getContent()], array_map(fn ($row) => json_encode($row), $this->db->selectCollection('audit_events')->find(['correlation_id' => $r->json('correlationId')])->toArray())) as $wire) {
            self::assertStringNotContainsString($canary, $wire);
            self::assertStringNotContainsString($body['token'], $wire);
        }
        self::assertSame(0, $this->db->selectCollection('recovery_cases')->countDocuments(['_id' => $case]));
    }

    public static function invalidInputs(): array
    {
        $rows = [];
        foreach (['lost-email', 'privileged'] as $operation) {
            foreach (['extra', 'case', 'command'] as $invalid) {
                $rows[] = [$operation, $invalid];
            }
        }

        return $rows;
    }

    #[DataProvider('operations')]
    public function test_throttled_proof_checks_have_retry_guidance_and_durable_deny_audit(string $operation): void
    {
        $body = $this->body($operation) + ['_token' => $this->csrf()];
        $route = '/api/v1/auth/'.$operation.'-recovery-reconciliations';
        $before = SyntheticIdentityRegistry::hash($this->db->selectCollection('credentials')->find(['user_id' => $this->id])->toArray());
        for ($i = 0; $i < 5; $i++) {
            $r = $this->postJson($route, $body)->assertUnauthorized();
            $this->assertClosedAudit($r, $body['caseId']);
        }
        $r = $this->postJson($route, $body)->assertStatus(429)->assertHeader('Retry-After', '60');
        $this->assertClosedAudit($r, $body['caseId']);
        self::assertSame(6, $this->db->selectCollection('audit_events')->countDocuments(['target_id' => $body['caseId']]));
        self::assertSame($before, SyntheticIdentityRegistry::hash($this->db->selectCollection('credentials')->find(['user_id' => $this->id])->toArray()));
        self::assertSame(0, (new Database($this->db->getManager(), 'studentity_synthetic_m1_authority'))->selectCollection('recovery_completion_receipts_v1')->countDocuments(['case_id' => $body['caseId']]));
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    #[DataProvider('operations')]
    public function test_unavailable_dedicated_key_has_correlated_unavailable_audit(string $operation): void
    {
        $body = $this->body($operation) + ['_token' => $this->csrf()];
        config(['synthetic_m1.'.($operation === 'lost-email' ? 'authentication_key' : 'mfa_key') => null]);
        $r = $this->postJson('/api/v1/auth/'.$operation.'-recovery-reconciliations', $body)->assertStatus(503);
        $this->assertClosedAudit($r, $body['caseId']);
        self::assertStringNotContainsString($body['token'], $r->getContent());
    }

    #[DataProvider('operations')]
    public function test_validation_and_throttle_audit_failures_stay_unavailable(string $operation): void
    {
        $body = $this->body($operation) + ['_token' => $this->csrf()];
        $route = '/api/v1/auth/'.$operation.'-recovery-reconciliations';
        $this->app->instance(AccessDecisionAuditRecorder::class, new class($this->db) extends AccessDecisionAuditRecorder
        {
            public function record(?AuthorizationContext $context, ResourceScope $scope, string $ability, AccessDecision $decision, string $correlationId, ?Session $session = null): void
            {
                throw new \RuntimeException('synthetic-private-reconciliation-audit-fault');
            }
        });
        $this->postJson($route, $body + ['rawDocument' => 'SYNTHETIC-PRIVATE-PAYLOAD'])->assertStatus(503)->assertJsonMissingPath('outcome');
        $key = 'reconciliation:'.$this->id.':'.($operation === 'lost-email' ? 'lost_email' : 'privileged').':'.hash('sha256', '127.0.0.1');
        for ($i = 0; $i < 5; $i++) {
            self::assertTrue((new SyntheticLoginLimiter($this->db))->attempt($key));
        }
        $r = $this->postJson($route, $body)->assertStatus(503)->assertJsonMissingPath('outcome');
        self::assertSame([], $r->headers->getCookies());
        self::assertSame(0, $this->db->selectCollection('audit_events')->countDocuments(['target_id' => $body['caseId']]));
        foreach (array_merge($this->messages, [$r->getContent()]) as $wire) {
            self::assertStringNotContainsString('synthetic-private-reconciliation-audit-fault', $wire);
            self::assertStringNotContainsString($body['token'], $wire);
        }
    }

    #[DataProvider('operations')]
    public function test_two_http_processes_share_the_last_remaining_proof_check_slot(string $operation): void
    {
        $body = $this->body($operation) + ['_token' => $this->csrf()];
        $route = '/api/v1/auth/'.$operation.'-recovery-reconciliations';
        for ($i = 0; $i < 4; $i++) {
            $r = $this->postJson($route, $body)->assertUnauthorized();
            $this->assertClosedAudit($r, $body['caseId']);
        }
        $barrier = (string) Str::uuid();
        $barriers = $this->db->selectCollection('recovery_test_barriers');
        $barriers->insertOne(['_id' => $barrier, 'ready' => 0]);
        $workers = [];
        try {
            for ($i = 0; $i < 2; $i++) {
                $worker = new Process([PHP_BINARY, base_path('tests/Support/synthetic-reconciliation-worker.php')], base_path(), ['APP_ENV' => 'testing', 'STUDENTITY_SYNTHETIC_M1' => 'true']);
                $worker->setInput(json_encode(['namespace' => $this->id, 'barrier' => $barrier, 'case' => $body['caseId'], 'operation' => $operation,
                    'authKey' => config('synthetic_m1.authentication_key'), 'mfaKey' => config('synthetic_m1.mfa_key')], JSON_THROW_ON_ERROR));
                $worker->setTimeout(30);
                $worker->start();
                $workers[] = $worker;
            }
            $statuses = [];
            foreach ($workers as $worker) {
                $worker->wait();
                self::assertSame(0, $worker->getExitCode());
                $lines = explode("\n", trim($worker->getOutput()));
                $result = json_decode(end($lines), true, 16, JSON_THROW_ON_ERROR);
                self::assertContains($result['status'], [401, 429], $worker->getOutput());
                self::assertSame(0, $result['cookieCount']);
                self::assertTrue($result['noStore']);
                self::assertFalse($result['secretLeaked']);
                self::assertSame(401, $result['meStatus']);
                self::assertTrue(Str::isUuid($result['correlation']));
                self::assertSame(1, $this->db->selectCollection('audit_events')->countDocuments(['correlation_id' => $result['correlation'], 'target_id' => $body['caseId'], 'event_redacted.allowed' => false]));
                if ($result['status'] === 429) {
                    self::assertSame('60', $result['retryAfter']);
                }
                $statuses[] = $result['status'];
            }
            sort($statuses);
            self::assertSame([401, 429], $statuses);
            self::assertSame(2, $barriers->findOne(['_id' => $barrier])['ready']);
            self::assertSame(6, $this->db->selectCollection('audit_events')->countDocuments(['target_id' => $body['caseId']]));
            $key = 'reconciliation:'.$this->id.':'.($operation === 'lost-email' ? 'lost_email' : 'privileged').':'.hash('sha256', '127.0.0.1');
            self::assertSame(6, $this->db->selectCollection('login_limits')->findOne(['_id' => $key])['attempts']);
        } finally {
            $sessions = (new Database($this->db->getManager(), 'studentity_synthetic_m1_sessions'))->selectCollection('envelopes_v1');
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop(0);
                }
                foreach (explode("\n", trim($worker->getOutput())) as $line) {
                    $row = json_decode($line, true);
                    if (is_array($row) && ($row['ready'] ?? false) === true && is_string($row['sessionDigest'] ?? null) && preg_match('/\A[a-f0-9]{64}\z/D', $row['sessionDigest'])) {
                        $sessions->deleteOne(['_id' => $row['sessionDigest']]);
                    }
                }
            }
            $barriers->deleteOne(['_id' => $barrier]);
        }
    }

    #[DataProvider('driverSignals')]
    public function test_driver_failure_signals_keep_distinct_closed_correlated_responses(string $operation, bool $unknown): void
    {
        // Adapter signal injection only; real dropped-request/reply evidence lives in the network suites.
        $body = $this->body($operation) + ['_token' => $this->csrf()];
        $canary = 'SYNTHETIC-PRIVATE-DRIVER-'.Str::uuid();
        $error = $unknown ? new \MongoDB\Driver\Exception\RuntimeException($canary) : new ConnectionTimeoutException($canary);
        if ($unknown) {
            (new \ReflectionProperty($error, 'errorLabels'))->setValue($error, ['UnknownTransactionCommitResult']);
        }
        $database = new class($this->db->getManager(), $error) extends Database
        {
            public function __construct(Manager $manager, private \Throwable $fault)
            {
                parent::__construct($manager, 'studentity_synthetic_m1_security');
            }

            public function getManager(): Manager
            {
                throw $this->fault;
            }
        };
        $this->app->instance('synthetic.reconciliation.driver.signal', new class($database)
        {
            public function __construct(private Database $database) {}

            public function handle($request, \Closure $next)
            {
                $connection = app('db')->connection('mongodb');
                $original = $connection->getDatabase();
                $connection->setDatabase($this->database);
                try {
                    return $next($request);
                } finally {
                    $connection->setDatabase($original);
                }
            }
        });
        $this->app['router']->aliasMiddleware('synthetic.reconciliation.driver.signal', 'synthetic.reconciliation.driver.signal');
        $route = $this->app['router']->getRoutes()->getByAction(SyntheticRecoveryReconciliationController::class.'@'.($operation === 'lost-email' ? 'lostEmail' : 'privileged'));
        self::assertNotNull($route);
        $route->middleware('synthetic.reconciliation.driver.signal');
        $r = $this->postJson('/api/v1/auth/'.$operation.'-recovery-reconciliations', $body)->assertStatus(503)
            ->assertJsonPath('code', $unknown ? 'transaction_result_unknown' : 'security_state_unavailable')->assertJsonMissingPath('outcome');
        $this->assertClosedAudit($r, $body['caseId']);
        foreach (array_merge($this->messages, [$r->getContent()]) as $wire) {
            self::assertStringNotContainsString($canary, $wire);
            self::assertStringNotContainsString($body['token'], $wire);
        }
    }

    public static function driverSignals(): array
    {
        return [['lost-email', false], ['lost-email', true], ['privileged', false], ['privileged', true]];
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->db)) {
                $this->db->selectCollection('audit_events')->deleteMany(['target_id' => ['$in' => $this->cases]]);
                $this->db->selectCollection('audit_events')->deleteMany(['correlation_id' => ['$in' => $this->auditCorrelations]]);
                foreach (['lost_email', 'privileged'] as $op) {
                    $this->db->selectCollection('login_limits')->deleteOne(['_id' => 'reconciliation:'.$this->id.':'.$op.':'.hash('sha256', '127.0.0.1')]);
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    public static function operations(): array
    {
        return [['lost-email'], ['privileged']];
    }
}
