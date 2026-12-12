<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Infrastructure\Security\MongoAuthorizationRepository;
use App\Infrastructure\SyntheticM1\SyntheticIdentityController;
use App\Infrastructure\SyntheticM1\SyntheticIdentityRegistry;
use App\Infrastructure\SyntheticM1\SyntheticNoticeVersions;
use App\Infrastructure\SyntheticM1\SyntheticStaffAccess;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use MongoDB\BSON\Binary;
use MongoDB\BSON\Document;
use MongoDB\BSON\Int64;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Client;
use MongoDB\Database;
use MongoDB\Driver\Monitoring\CommandFailedEvent;
use MongoDB\Driver\Monitoring\CommandStartedEvent;
use MongoDB\Driver\Monitoring\CommandSubscriber;
use MongoDB\Driver\Monitoring\CommandSucceededEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Support\SyntheticM1TestCase;

final class SyntheticM1CommitRecoveryHttpTest extends SyntheticM1TestCase
{
    #[DataProvider('faults')]
    public function test_real_http_operation_recovers_or_returns_closed_uncertainty(string $operation, string $mode, bool $recover, string $negative = ''): void
    {
        [$cookie, $token] = $this->signIn();
        $digest = hash('sha256', $cookie);
        $authority = new Database($this->db->getManager(), 'studentity_synthetic_m1_authority');
        $notices = [];
        foreach (['privacy_notice', 'terms'] as $kind) {
            $id = (string) Str::uuid();
            $notices[] = $id;
            $hash = hash('sha256', 'SYNTHETIC HTTP COMMIT '.$this->id.$kind, true);
            $this->db->selectCollection('official_notice_versions')->insertOne([
                '_id' => $id, 'document_kind' => $kind, 'version_label' => $this->id, 'content_hash' => new Binary($hash),
                'effective_at' => new UTCDateTime((time() - 10) * 1000), 'approval_id' => (string) Str::uuid(),
                'stored_object_id' => (string) Str::uuid(), 'status' => 'active', 'schema_version' => 1,
            ]);
            $authority->selectCollection('notices')->insertOne([
                '_id' => $this->id.':'.$kind, 'version_id' => $id, 'content_hash' => bin2hex($hash),
                'metadata_hash' => SyntheticNoticeVersions::metadataHash($this->db->selectCollection('official_notice_versions')->findOne(['_id' => $id])),
                'fixture_owner' => $this->id,
            ]);
        }
        $access = app(SyntheticStaffAccess::class);
        $access->run(fn ($tx) => (new SyntheticIdentityRegistry($access))->bootstrap($this->id, (string) Str::uuid(), $tx));
        $directory = storage_path('app/private/network-fault-tests/'.$this->id);
        mkdir($directory, 0700, true);
        $control = $directory.'/enabled';
        file_put_contents($control, '1');
        $proxy = new Process([PHP_BINARY, base_path('tests/Support/synthetic-network-proxy.php')], base_path(), ['APP_ENV' => 'testing', 'STUDENTITY_SYNTHETIC_M1' => 'true']);
        $proxy->setInput(json_encode(['id' => $this->id, 'control' => $control, 'mode' => $mode, 'faultBudget' => $negative === 'refresh_uncertain' ? null : ($negative === 'refresh_inner' ? 3 : ($recover ? (str_starts_with($negative, 'inner_') ? 1 : 2) : null)), 'passCommit' => in_array($negative, ['refresh_uncertain', 'refresh_inner'], true) ? 3 : null,
            'business' => ['digest' => $digest, 'notices' => $notices]], JSON_THROW_ON_ERROR));
        $proxy->setTimeout(45);
        $onRecoveredCommit = null;
        if (in_array($negative, ['revoked', 'inner_revoked'], true)) {
            $onRecoveredCommit = fn () => $authority->selectCollection('sessions')->updateOne(['_id' => $digest, 'user' => $this->id], ['$set' => ['revoked' => true]]);
        } elseif (in_array($negative, ['fresh', 'inner_fresh'], true)) {
            $onRecoveredCommit = function () use ($authority, $digest): void {
                $this->db->selectCollection('users')->updateOne(['_id' => $this->id], ['$set' => ['account_state' => 'inactive']]);
                $context = (new MongoAuthorizationRepository($this->db))->context($this->id, $digest);
                $authority->selectCollection('accounts')->updateOne(['_id' => $this->id], ['$set' => ['authorization' => $context->authorizationDigest()]]);
                $authority->selectCollection('sessions')->updateOne(['_id' => $digest, 'user' => $this->id], ['$set' => ['authorization' => $context->authorizationDigest()]]);
            };
        }
        $observer = new class($onRecoveredCommit, str_starts_with($negative, 'inner_') ? 2 : 3) implements CommandSubscriber
        {
            public array $transactions = [];

            public int $commits = 0;

            public function __construct(private ?\Closure $revoke, private int $onCommit) {}

            public function commandStarted(CommandStartedEvent $event): void
            {
                $doc = (array) $event->getCommand();
                if (($doc['autocommit'] ?? null) === false && isset($doc['lsid'], $doc['txnNumber'])) {
                    $transaction = ['lsid' => $doc['lsid'], 'txnNumber' => new Int64((string) $doc['txnNumber'])];
                    $this->transactions[hash('sha256', (string) Document::fromPHP($transaction))] = $transaction;
                }
                if ($event->getCommandName() === 'commitTransaction' && ++$this->commits === $this->onCommit && $this->revoke !== null) {
                    ($this->revoke)();
                }
            }

            public function commandFailed(CommandFailedEvent $event): void {}

            public function commandSucceeded(CommandSucceededEvent $event): void {}
        };
        $client = null;
        $messages = [];
        Log::listen(function (MessageLogged $event) use (&$messages): void {
            $messages[] = json_encode([$event->message, $event->context], JSON_THROW_ON_ERROR);
        });
        $revision = (int) (string) ($this->db->selectCollection('users')->findOne(['_id' => $this->id])['auth_admission_revision'] ?? 0);
        try {
            $proxy->start();
            $ready = null;
            $until = microtime(true) + 8;
            while ($proxy->isRunning() && microtime(true) < $until) {
                $ready = json_decode(explode("\n", trim($proxy->getOutput()))[0] ?? '', true);
                if (isset($ready['port'])) {
                    break;
                }
                usleep(10000);
            }
            self::assertIsArray($ready);
            self::assertArrayHasKey('port', $ready);
            $client = new Client('mongodb://127.0.0.1:'.$ready['port'].'/?directConnection=true&replicaSet=rs0', [
                'appname' => 'StudentitySyntheticFault:'.$this->id, 'serverSelectionTimeoutMS' => 1500,
                'connectTimeoutMS' => 1000, 'socketTimeoutMS' => 1500, 'retryReads' => false, 'retryWrites' => false,
            ]);
            $client->getManager()->addSubscriber($observer);
            // Appended middleware runs after the real runtime/schema/auth guards.
            $this->app->instance('synthetic.commit.http.proxy', new class($client->selectDatabase('studentity_synthetic_m1_security'))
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
            $this->app['router']->aliasMiddleware('synthetic.commit.http.proxy', 'synthetic.commit.http.proxy');
            $route = $operation === 'notice'
                ? $this->app['router']->getRoutes()->getByName('synthetic.m1.notices')
                : $this->app['router']->getRoutes()->getByAction(SyntheticIdentityController::class.'@read');
            self::assertNotNull($route);
            $route->middleware('synthetic.commit.http.proxy');
            $body = ['noticeVersion' => $this->id, 'termsVersion' => $this->id, 'acknowledged' => true, '_token' => $negative === 'csrf' ? 'SYN-INVALID-CSRF' : $token];
            if ($negative === 'owner') {
                $body['userId'] = (string) Str::uuid();
            }
            $response = $operation === 'notice'
                ? $this->postJson('/api/v1/me/notice-acknowledgments', $body)
                : $this->getJson('/api/v1/students/'.$this->id);
            $status = match ($negative) {
                'csrf' => 419, 'owner' => 422, 'revoked', 'inner_revoked' => 401, 'refresh_uncertain', 'refresh_inner' => 503, default => $recover ? 200 : 503,
            };
            $response->assertStatus($status);
            self::assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            if ($status === 200) {
                $response->assertJsonPath($operation === 'notice' ? 'accepted' : 'id', $operation === 'notice' ? true : $this->id);
                self::assertGreaterThanOrEqual(3, $observer->commits, 'Recovery must retry the same commit, beyond driver-internal retries.');
                self::assertCount($operation === 'identity' ? 2 : 1, $observer->transactions, 'Recovered identity result requires fresh admission, not its old cached DTO.');
                if (in_array($negative, ['fresh', 'inner_fresh'], true)) {
                    $response->assertJsonPath('accountState', 'inactive');
                }
            } else {
                self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
                $response->assertJsonMissingPath('accepted')->assertJsonMissingPath('id')->assertJsonStructure(['type', 'title', 'status', 'code', 'correlationId']);
                self::assertTrue(Str::isUuid($response->json('correlationId')));
                self::assertSame([], $response->headers->getCookies(), 'Error must not mint or retain session transport cookies.');
                if ($status === 503) {
                    $response->assertJsonPath('code', $negative === 'refresh_inner' ? 'security_state_unavailable' : 'transaction_result_unknown');
                    self::assertGreaterThanOrEqual(3, $observer->commits);
                    self::assertLessThanOrEqual(6, $observer->commits, 'Application permits at most three commit API calls, each with bounded driver retry.');
                    if (in_array($negative, ['refresh_uncertain', 'refresh_inner'], true)) {
                        self::assertCount(2, $observer->transactions);
                        self::assertLessThanOrEqual(5, $observer->commits, 'The fresh read must not recurse into another recovery loop.');
                    }
                }
            }
            if ($status === 503) {
                $this->getJson('/api/v1/me')->assertOk(); // Original authenticated cookie remains usable.
            }
            $committed = ($recover || $mode === 'after_commit') && ! in_array($negative, ['csrf', 'owner'], true);
            $expectedAudits = $committed ? ($operation === 'notice' ? 2 : (($recover && ! in_array($negative, ['revoked', 'inner_revoked'], true)) ? 2 : 1)) : 0;
            $audits = $this->db->selectCollection('audit_events')->countDocuments(['actor_user_id' => $this->id, 'event_redacted.ability' => $operation === 'notice' ? 'notice.acknowledge' : 'student.read']);
            self::assertSame($expectedAudits, $audits);
            self::assertSame($committed && $operation === 'notice' ? 2 : 0, $this->db->selectCollection('notice_acknowledgments')->countDocuments(['user_id' => $this->id]));
            $expectedRevision = $committed ? ($operation === 'notice' ? 2 : $expectedAudits) : 0;
            self::assertSame($revision + $expectedRevision, (int) (string) ($this->db->selectCollection('users')->findOne(['_id' => $this->id])['auth_admission_revision'] ?? 0));
            if (in_array($negative, ['csrf', 'owner'], true)) {
                self::assertSame(0, $observer->commits);
            }
            self::assertStringNotContainsString('"guardFailure"', $proxy->getOutput());
            if (! in_array($negative, ['csrf', 'owner'], true)) {
                self::assertStringContainsString('"fault"', $proxy->getOutput());
            }
            foreach ([$response->getContent(), ...$messages] as $message) {
                foreach ([$cookie, $token, $digest, 'SYN-INVALID-CSRF', 'ConnectionTimeoutException', '127.0.0.1:', 'lsid', 'txnNumber'] as $canary) {
                    self::assertStringNotContainsString($canary, $message);
                }
            }
            if ($negative === 'repeat') {
                $this->postJson('/api/v1/me/notice-acknowledgments', $body)->assertOk()->assertJsonPath('accepted', true);
                self::assertSame(2, $this->db->selectCollection('notice_acknowledgments')->countDocuments(['user_id' => $this->id]));
                self::assertSame(2, $this->db->selectCollection('audit_events')->countDocuments(['actor_user_id' => $this->id, 'event_redacted.ability' => 'notice.acknowledge']));
            }
            $evidence = storage_path('app/private/commit-http-evidence');
            if (! is_dir($evidence)) {
                mkdir($evidence, 0700, true);
            }
            file_put_contents($evidence.'/'.$this->id.'.json', json_encode([
                'operation' => $operation, 'mode' => $mode, 'finiteFault' => $recover, 'negative' => $negative,
                'status' => $status, 'successAudits' => $audits, 'commitCommands' => $observer->commits,
                'transactions' => count($observer->transactions), 'scope' => 'real Laravel HTTP synthetic runtime and real MongoDB; no production acceptance',
            ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        } finally {
            try {
                foreach ($observer->transactions as $transaction) {
                    $this->abortOwnedTransaction($transaction);
                }
            } finally {
                if ($client !== null) {
                    $client->getManager()->removeSubscriber($observer);
                }
                if ($proxy->isRunning()) {
                    $proxy->stop(0);
                }
                try {
                    $authority->selectCollection('identity_subjects_v1')->deleteOne(['_id' => $this->id]);
                } finally {
                    if (is_file($control)) {
                        unlink($control);
                    }
                    rmdir($directory);
                }
            }
        }
    }

    private function abortOwnedTransaction(array $transaction): void
    {
        $socket = stream_socket_client('tcp://127.0.0.1:27017', $errno, $message, 2);
        self::assertIsResource($socket);
        stream_set_timeout($socket, 2);
        try {
            $body = pack('V', 0)."\0".(string) Document::fromPHP(['abortTransaction' => 1, 'autocommit' => false, '$db' => 'admin'] + $transaction);
            $packet = pack('V4', strlen($body) + 16, 1, 0, 2013).$body;
            self::assertSame(strlen($packet), fwrite($socket, $packet));
            $read = static function (int $bytes) use ($socket): string {
                $result = '';
                while (strlen($result) < $bytes) {
                    $chunk = fread($socket, $bytes - strlen($result));
                    if ($chunk === false || $chunk === '') {
                        throw new \RuntimeException('Owned HTTP test transaction cleanup unavailable.');
                    }
                    $result .= $chunk;
                }

                return $result;
            };
            $header = $read(16);
            $size = unpack('V', $header)[1];
            self::assertGreaterThanOrEqual(21, $size);
            self::assertLessThan(1048576, $size);
            self::assertSame(2013, unpack('V', substr($header, 12, 4))[1]);
            $reply = Document::fromBSON(substr($read($size - 16), 5))->toPHP(['root' => 'array']);
            self::assertTrue(($reply['ok'] ?? 0) == 1 || in_array($reply['code'] ?? null, [251, 256], true));
        } finally {
            fclose($socket);
        }
    }

    public static function faults(): array
    {
        return [
            ['notice', 'before_commit', true], ['notice', 'after_commit', true],
            ['identity', 'before_commit', true], ['identity', 'after_commit', true],
            ['notice', 'before_commit', false], ['notice', 'after_commit', false],
            ['identity', 'before_commit', false], ['identity', 'after_commit', false],
            ['identity', 'after_commit', true, 'revoked'],
            ['identity', 'after_commit', true, 'refresh_uncertain'],
            ['notice', 'before_commit', false, 'csrf'], ['notice', 'before_commit', false, 'owner'],
            ['identity', 'after_commit', true, 'fresh'], ['notice', 'after_commit', true, 'repeat'],
            ['identity', 'after_commit', true, 'inner_revoked'], ['identity', 'after_commit', true, 'inner_fresh'],
            ['identity', 'after_commit', true, 'refresh_inner'],
        ];
    }
}
