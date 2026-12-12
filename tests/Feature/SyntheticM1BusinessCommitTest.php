<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Authentication\Totp;
use App\Infrastructure\SyntheticM1\SyntheticAccountState;
use App\Infrastructure\SyntheticM1\SyntheticAuthCrypto;
use App\Infrastructure\SyntheticM1\SyntheticIdentityRegistry;
use App\Infrastructure\SyntheticM1\SyntheticIdentityService;
use App\Infrastructure\SyntheticM1\SyntheticMfaCrypto;
use App\Infrastructure\SyntheticM1\SyntheticNoticeAcknowledgmentService;
use App\Infrastructure\SyntheticM1\SyntheticNoticeVersions;
use App\Infrastructure\SyntheticM1\SyntheticPrivilegedRecoveryService;
use App\Infrastructure\SyntheticM1\SyntheticRecoveryService;
use App\Infrastructure\SyntheticM1\SyntheticStaffAccess;
use Illuminate\Support\Str;
use MongoDB\BSON\Binary;
use MongoDB\BSON\Document;
use MongoDB\BSON\Int64;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Client;
use MongoDB\Database;
use MongoDB\Driver\Exception\BulkWriteException;
use MongoDB\Driver\Exception\ConnectionTimeoutException;
use MongoDB\Driver\Exception\Exception;
use MongoDB\Driver\Monitoring\CommandFailedEvent;
use MongoDB\Driver\Monitoring\CommandStartedEvent;
use MongoDB\Driver\Monitoring\CommandSubscriber;
use MongoDB\Driver\Monitoring\CommandSucceededEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Process\Process;
use Tests\Support\SyntheticM1TestCase;

final class SyntheticM1BusinessCommitTest extends SyntheticM1TestCase
{
    private array $fixtureUsers = [];

    private array $fixtureCases = [];

    private array $fixtureAppointments = [];

    protected function tearDown(): void
    {
        try {
            if (isset($this->id)) {
                $users = array_values(array_unique([$this->id, ...$this->fixtureUsers]));
                $authority = new Database($this->db->getManager(), 'studentity_synthetic_m1_authority');
                $cases = $this->fixtureCases;
                foreach ($this->db->selectCollection('recovery_cases')->find(['target_user_id' => ['$in' => $users]], ['projection' => ['_id' => 1]]) as $row) {
                    $cases[] = $row['_id'];
                }
                $cases = array_values(array_unique($cases));
                foreach (['credentials', 'user_emails', 'role_grants', 'user_sessions', 'auth_challenges', 'notice_acknowledgments'] as $name) {
                    $this->db->selectCollection($name)->deleteMany(['user_id' => ['$in' => $users]]);
                }
                foreach (['student_identifiers', 'program_assignments', 'identity_verifications'] as $name) {
                    $this->db->selectCollection($name)->deleteMany(['student_id' => ['$in' => $users]]);
                }
                $this->db->selectCollection('recovery_cases')->deleteMany(['_id' => ['$in' => $cases]]);
                $this->db->selectCollection('audit_events')->deleteMany(['$or' => [
                    ['actor_user_id' => ['$in' => $users]], ['target_id' => ['$in' => [...$users, ...$cases]]],
                ]]);
                foreach (['accounts', 'mfa_credentials_v1', 'identity_subjects_v1'] as $name) {
                    $authority->selectCollection($name)->deleteMany(['_id' => ['$in' => $users]]);
                }
                $authority->selectCollection('sessions')->deleteMany(['user' => ['$in' => $users]]);
                foreach (['identity_evidence_v1', 'identity_decisions_v1'] as $name) {
                    $authority->selectCollection($name)->deleteMany(['student_id' => ['$in' => $users]]);
                }
                $authority->selectCollection('identity_claims_v1')->deleteMany(['canonical_id' => ['$in' => $users]]);
                $authority->selectCollection('academic_catalogue')->deleteOne(['_id' => $this->id]);
                $authority->selectCollection('lost_email_recoveries_v1')->deleteMany(['user_id' => ['$in' => $users]]);
                $authority->selectCollection('privileged_evidence_v1')->deleteMany(['target_id' => ['$in' => $users]]);
                foreach (['privileged_intakes_v1', 'privileged_recoveries_v1'] as $name) {
                    $authority->selectCollection($name)->deleteMany(['_id' => ['$in' => $cases]]);
                }
                foreach (['custodian_assertions_v1', 'recovery_mailbox_v1', 'recovery_completion_receipts_v1'] as $name) {
                    $authority->selectCollection($name)->deleteMany(['case_id' => ['$in' => $cases]]);
                }
                $authority->selectCollection('custodian_appointments_v1')->deleteMany(['_id' => ['$in' => $this->fixtureAppointments]]);
                $this->db->selectCollection('users')->deleteMany(['_id' => ['$in' => $this->fixtureUsers]]);
            }
        } finally {
            parent::tearDown();
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['synthetic_m1.mfa_key' => 'base64:'.base64_encode(random_bytes(32)), 'synthetic_m1.authentication_key' => 'base64:'.base64_encode(random_bytes(32))]);
    }

    #[DataProvider('operations')]
    public function test_actual_business_operation_preserves_uncertain_commit_and_replay_semantics(string $operation, string $mode): void
    {
        [$cookie] = $this->signIn();
        $digest = hash('sha256', $cookie);
        $authority = new Database($this->db->getManager(), 'studentity_synthetic_m1_authority');
        $noticeIds = [];
        foreach (['privacy_notice', 'terms'] as $kind) {
            $id = (string) Str::uuid();
            $noticeIds[] = $id;
            $hash = hash('sha256', 'SYNTHETIC BUSINESS COMMIT '.$this->id.$kind, true);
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
        $proxy->setInput(json_encode(['id' => $this->id, 'control' => $control, 'mode' => $mode,
            'business' => ['digest' => $digest, 'notices' => $noticeIds]], JSON_THROW_ON_ERROR));
        $proxy->setTimeout(45);
        $connection = app('db')->connection('mongodb');
        $original = $connection->getDatabase();
        $observer = new class implements CommandSubscriber
        {
            public ?array $transaction = null;

            public int $commitAttempts = 0;

            public function commandStarted(CommandStartedEvent $event): void
            {
                $doc = (array) $event->getCommand();
                if (($doc['autocommit'] ?? null) === false && isset($doc['lsid'], $doc['txnNumber'])) {
                    $this->transaction = ['lsid' => $doc['lsid'], 'txnNumber' => new Int64((string) $doc['txnNumber'])];
                }
                if ($event->getCommandName() === 'commitTransaction') {
                    $this->commitAttempts++;
                }
            }

            public function commandFailed(CommandFailedEvent $event): void {}

            public function commandSucceeded(CommandSucceededEvent $event): void {}
        };
        $abortOwned = function () use ($observer, $mode): void {
            if ($observer->transaction !== null) {
                // Raw test-only command prevents the PHP driver from adding a
                // second implicit lsid. Values come only from this proxy client.
                $socket = stream_socket_client('tcp://127.0.0.1:27017', $errno, $message, 2);
                self::assertIsResource($socket);
                stream_set_timeout($socket, 2);
                try {
                    $document = (string) Document::fromPHP(['abortTransaction' => 1, 'autocommit' => false, '$db' => 'admin'] + $observer->transaction);
                    $body = pack('V', 0)."\0".$document;
                    $packet = pack('V4', strlen($body) + 16, 1, 0, 2013).$body;
                    self::assertSame(strlen($packet), fwrite($socket, $packet));
                    $read = static function (int $bytes) use ($socket): string {
                        $result = '';
                        while (strlen($result) < $bytes) {
                            $chunk = fread($socket, $bytes - strlen($result));
                            if ($chunk === false || $chunk === '') {
                                throw new \RuntimeException('Owned transaction cleanup response unavailable.');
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
                    $reply = $read($size - 16);
                    $row = Document::fromBSON(substr($reply, 5))->toPHP(['root' => 'array']);
                    self::assertTrue(($row['ok'] ?? 0) == 1 || (($row['code'] ?? null) === 251 || ($mode === 'after_commit' && ($row['code'] ?? null) === 256)), 'Owned cleanup numeric code: '.($row['code'] ?? -1));
                } finally {
                    fclose($socket);
                }
                $observer->transaction = null;
            }
        };
        $invoke = fn () => $operation === 'notice'
            ? app(SyntheticNoticeAcknowledgmentService::class)->acknowledge($this->id, $digest, ['noticeVersion' => $this->id, 'termsVersion' => $this->id])
            : app(SyntheticIdentityService::class)->read($this->id, $digest, $this->id);
        $auditFilter = ['actor_user_id' => $this->id, 'event_redacted.ability' => $operation === 'notice' ? 'notice.acknowledge' : 'student.read'];
        $revision = (int) (string) ($this->db->selectCollection('users')->findOne(['_id' => $this->id])['auth_admission_revision'] ?? 0);
        $client = null;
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
            $connection->setDatabase($client->selectDatabase('studentity_synthetic_m1_security'));
            $result = null;
            $error = null;
            try {
                $result = $invoke();
            } catch (Exception $e) {
                $error = $e;
            } finally {
                $connection->setDatabase($original);
            }
            self::assertNull($result, 'Uncertain service result must never claim accepted data or disclose identity');
            self::assertNotNull($error, $proxy->getOutput());
            self::assertTrue($error->hasErrorLabel('UnknownTransactionCommitResult'), $proxy->getOutput());
            self::assertGreaterThanOrEqual(1, $observer->commitAttempts);
            self::assertStringNotContainsString('"guardFailure"', $proxy->getOutput());
            self::assertStringContainsString('"fault"', $proxy->getOutput());
            $committed = $mode === 'after_commit';
            self::assertSame($revision + ($committed ? ($operation === 'notice' ? 2 : 1) : 0), (int) (string) ($this->db->selectCollection('users')->findOne(['_id' => $this->id])['auth_admission_revision'] ?? 0));
            $initialAudits = $this->db->selectCollection('audit_events')->countDocuments($auditFilter);
            $initialAcks = $this->db->selectCollection('notice_acknowledgments')->countDocuments(['user_id' => $this->id]);
            self::assertSame($committed ? ($operation === 'notice' ? 2 : 1) : 0, $initialAudits);
            self::assertSame($committed && $operation === 'notice' ? 2 : 0, $initialAcks);
            $pendingReplay = null;
            if (! $committed) {
                try {
                    $invoke();
                } catch (HttpExceptionInterface $e) {
                    $pendingReplay = $e->getStatusCode();
                }
                self::assertSame(409, $pendingReplay, 'A still-pending transaction must conflict rather than replay successfully.');
                self::assertSame(0, $this->db->selectCollection('audit_events')->countDocuments($auditFilter));
            }
            // A dropped request may leave this exact synthetic transaction pending.
            // Abort only the captured client transaction, never any other session.
            $abortOwned();
            file_put_contents($control, '0');
            $replayed = $invoke();
            self::assertSame($operation === 'notice' ? ['accepted' => true] : $this->id, $operation === 'notice' ? $replayed : $replayed['id']);
            $expectedAudits = $operation === 'notice' ? 2 : ($committed ? 2 : 1);
            self::assertSame($expectedAudits, $this->db->selectCollection('audit_events')->countDocuments($auditFilter));
            self::assertSame($operation === 'notice' ? 2 : 0, $this->db->selectCollection('notice_acknowledgments')->countDocuments(['user_id' => $this->id]));
            // Existing uniqueness makes notice replay idempotent. Every successful
            // identity read is separately audited, so read replay has a new event.
            $authority->selectCollection('sessions')->updateOne(['_id' => $digest, 'user' => $this->id], ['$set' => ['revoked' => true]]);
            $denied = null;
            try {
                $invoke();
            } catch (HttpExceptionInterface $e) {
                $denied = $e->getStatusCode();
            }
            self::assertSame(401, $denied, 'Replay must check current authority, including revocation');
            self::assertSame($expectedAudits, $this->db->selectCollection('audit_events')->countDocuments($auditFilter));
            $evidence = storage_path('app/private/business-commit-evidence');
            if (! is_dir($evidence)) {
                mkdir($evidence, 0700, true);
            }
            file_put_contents($evidence.'/'.$this->id.'.json', json_encode([
                'operation' => $operation, 'mode' => $mode, 'unknownCommit' => true, 'driverError' => $error::class,
                'initialAudits' => $initialAudits, 'initialAcknowledgments' => $initialAcks,
                'pendingReplay' => $pendingReplay, 'recoveryIntervention' => 'exact owned transaction abort; not application recovery', 'auditsAfterReplay' => $expectedAudits, 'revokedReplay' => $denied,
                'scope' => 'actual business services; not full HTTP transport or automatic business recovery',
            ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        } finally {
            $connection->setDatabase($original);
            try {
                $abortOwned();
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

    #[DataProvider('modes')]
    public function test_identity_decision_mutation_uncertain_commit_and_replay_convergence(string $mode): void
    {
        [$cookie, $digest] = $this->setupStaffActor();
        $programId = (string) Str::uuid();
        $studentId = $this->setupStudentUser($programId);
        $refs = $this->setupEvidence($studentId, $programId);
        $this->setupAcademicCatalogue($programId);

        $authority = new Database($this->db->getManager(), 'studentity_synthetic_m1_authority');
        $directory = storage_path('app/private/network-fault-tests/'.$this->id);
        mkdir($directory, 0700, true);
        $control = $directory.'/enabled';
        file_put_contents($control, '1');

        $proxy = new Process([PHP_BINARY, base_path('tests/Support/synthetic-network-proxy.php')], base_path(), ['APP_ENV' => 'testing', 'STUDENTITY_SYNTHETIC_M1' => 'true']);
        $proxy->setInput(json_encode([
            'id' => $this->id, 'control' => $control, 'mode' => $mode,
            'business' => ['digest' => $digest, 'student' => $studentId, 'evidence' => $refs, 'claims' => [hash('sha256', 'SYN-U-'.$studentId)], 'notices' => [(string) Str::uuid(), (string) Str::uuid()]],
        ], JSON_THROW_ON_ERROR));
        $proxy->setTimeout(45);

        $connection = app('db')->connection('mongodb');
        $original = $connection->getDatabase();
        $observer = new class implements CommandSubscriber
        {
            public ?array $transaction = null;

            public int $commitAttempts = 0;

            public function commandStarted(CommandStartedEvent $event): void
            {
                $doc = (array) $event->getCommand();
                if (($doc['autocommit'] ?? null) === false && isset($doc['lsid'], $doc['txnNumber'])) {
                    $this->transaction = ['lsid' => $doc['lsid'], 'txnNumber' => new Int64((string) $doc['txnNumber'])];
                }
                if ($event->getCommandName() === 'commitTransaction') {
                    $this->commitAttempts++;
                }
            }

            public function commandFailed(CommandFailedEvent $event): void {}

            public function commandSucceeded(CommandSucceededEvent $event): void {}
        };

        $abortOwned = function () use ($observer, $mode): void {
            if ($observer->transaction !== null) {
                $socket = stream_socket_client('tcp://127.0.0.1:27017', $errno, $message, 2);
                self::assertIsResource($socket);
                stream_set_timeout($socket, 2);
                try {
                    $document = (string) Document::fromPHP(['abortTransaction' => 1, 'autocommit' => false, '$db' => 'admin'] + $observer->transaction);
                    $body = pack('V', 0)."\0".$document;
                    $packet = pack('V4', strlen($body) + 16, 1, 0, 2013).$body;
                    fwrite($socket, $packet);
                    $read = static function (int $bytes) use ($socket): string {
                        $result = '';
                        while (strlen($result) < $bytes) {
                            $chunk = fread($socket, $bytes - strlen($result));
                            if ($chunk === false || $chunk === '') {
                                throw new \RuntimeException('Owned transaction cleanup response unavailable.');
                            }
                            $result .= $chunk;
                        }

                        return $result;
                    };
                    $header = $read(16);
                    $size = unpack('V', $header)[1];
                    $reply = $read($size - 16);
                    $row = Document::fromBSON(substr($reply, 5))->toPHP(['root' => 'array']);
                    self::assertTrue(($row['ok'] ?? 0) == 1 || (($row['code'] ?? null) === 251 || ($mode === 'after_commit' && ($row['code'] ?? null) === 256)));
                } finally {
                    fclose($socket);
                }
                $observer->transaction = null;
            }
        };

        $invoke = fn () => app(SyntheticIdentityService::class)->decide($this->id, $digest, $studentId, [
            'decision' => 'verified', 'riskTier' => 'standard', 'universityEvidenceRefs' => $refs, 'reason' => 'Synthetic fault test',
        ]);

        $auditFilter = ['actor_user_id' => $this->id, 'event_redacted.ability' => 'identity.review'];
        $client = null;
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
            $connection->setDatabase($client->selectDatabase('studentity_synthetic_m1_security'));

            $result = null;
            $error = null;
            try {
                $result = $invoke();
            } catch (Exception $e) {
                $error = $e;
            } finally {
                $connection->setDatabase($original);
            }

            self::assertNull($result, 'Uncertain decision result must not claim accepted data');
            self::assertNotNull($error, $proxy->getOutput());
            self::assertTrue($error->hasErrorLabel('UnknownTransactionCommitResult'), $proxy->getOutput());
            self::assertGreaterThanOrEqual(1, $observer->commitAttempts);

            $committed = $mode === 'after_commit';
            $initialAudits = $this->db->selectCollection('audit_events')->countDocuments($auditFilter);
            self::assertSame($committed ? 1 : 0, $initialAudits);
            self::assertSame($committed ? 1 : 0, $this->db->selectCollection('identity_verifications')->countDocuments(['student_id' => $studentId]));

            $pendingReplay = null;
            if (! $committed) {
                try {
                    $invoke();
                } catch (HttpExceptionInterface $e) {
                    $pendingReplay = $e->getStatusCode();
                }
                self::assertSame(409, $pendingReplay, 'Pending transaction must conflict.');
                self::assertSame(0, $this->db->selectCollection('audit_events')->countDocuments($auditFilter));
            }

            $abortOwned();
            file_put_contents($control, '0');

            $replayed = $invoke();
            self::assertIsArray($replayed);
            self::assertSame('verified', $replayed['decision'] ?? null);

            // Deduplication ensures audits stay exact (1) whether after_commit or before_commit replay
            self::assertSame(1, $this->db->selectCollection('audit_events')->countDocuments($auditFilter));
            self::assertSame(1, $this->db->selectCollection('identity_verifications')->countDocuments(['student_id' => $studentId]));

            // Authority Revocation test: revoked authority denies replay with 401 and creates NO new audit
            $authority->selectCollection('sessions')->updateOne(['_id' => $digest, 'user' => $this->id], ['$set' => ['revoked' => true]]);
            $denied = null;
            try {
                $invoke();
            } catch (HttpExceptionInterface $e) {
                $denied = $e->getStatusCode();
            }
            self::assertSame(401, $denied, 'Revoked authority must deny replay with 401.');
            self::assertSame(1, $this->db->selectCollection('audit_events')->countDocuments($auditFilter));

            $evidenceDir = storage_path('app/private/business-commit-evidence');
            if (! is_dir($evidenceDir)) {
                mkdir($evidenceDir, 0700, true);
            }
            file_put_contents($evidenceDir.'/'.$this->id.'-identity-'.$mode.'.json', json_encode([
                'operation' => 'identity_decision', 'mode' => $mode, 'unknownCommit' => true,
                'initialAudits' => $initialAudits, 'auditsAfterReplay' => 1, 'revokedReplay' => $denied,
            ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        } finally {
            $connection->setDatabase($original);
            try {
                $abortOwned();
            } finally {
                if ($client !== null) {
                    $client->getManager()->removeSubscriber($observer);
                }
                if ($proxy->isRunning()) {
                    $proxy->stop(0);
                }
                try {
                    $authority->selectCollection('identity_subjects_v1')->deleteOne(['_id' => $studentId]);
                } finally {
                    if (is_file($control)) {
                        unlink($control);
                    }
                    rmdir($directory);
                }
            }
        }
    }

    #[DataProvider('recoveryModes')]
    public function test_lost_email_recovery_completion_uncertain_commit_and_replay_convergence(string $mode): void
    {
        [$cookie, $digest] = $this->setupStaffActor();
        $programId = (string) Str::uuid();
        $studentId = $this->setupStudentUser($programId);
        $refs = $this->setupEvidence($studentId, $programId);
        $this->setupAcademicCatalogue($programId);

        $studentCookie = $this->signInAsStudent($studentId);
        $studentDigest = hash('sha256', $studentCookie);

        $authority = new Database($this->db->getManager(), 'studentity_synthetic_m1_authority');

        $recService = app(SyntheticRecoveryService::class);
        $caseId = $recService->request($studentId, $studentDigest, ['reason' => 'Synthetic lost email', 'evidenceRefs' => $refs])['id'];
        $this->fixtureCases[] = $caseId;
        $recService->decide($this->id, $digest, $caseId, ['decision' => 'approve', 'reason' => 'Approved', 'evidenceRef' => $refs[2]]);
        $recService->startEmail($studentId, $studentDigest, $caseId, 'replacement-'.$studentId.'@example.invalid');

        $cipher = app(SyntheticAuthCrypto::class)->cipher();
        $otpDoc = $authority->selectCollection('recovery_mailbox_v1')->findOne(['case_id' => $caseId]);
        $otpSecret = json_decode($cipher->open($otpDoc['ciphertext'], $cipher->keyId, 'synthetic.recovery.mail.v1:'.$otpDoc['_id']), true)['secret'];

        $recService->confirmEmail($studentId, $studentDigest, $caseId, $otpSecret);

        $compToken = null;
        foreach ($authority->selectCollection('recovery_mailbox_v1')->find(['case_id' => $caseId]) as $mbDoc) {
            $data = json_decode($cipher->open($mbDoc['ciphertext'], $cipher->keyId, 'synthetic.recovery.mail.v1:'.$mbDoc['_id']), true);
            if ($data['kind'] === 'completion') {
                $compToken = $data['secret'];
                break;
            }
        }
        self::assertNotNull($compToken);

        $directory = storage_path('app/private/network-fault-tests/'.$this->id);
        mkdir($directory, 0700, true);
        $control = $directory.'/enabled';
        file_put_contents($control, '1');

        $proxy = new Process([PHP_BINARY, base_path('tests/Support/synthetic-network-proxy.php')], base_path(), ['APP_ENV' => 'testing', 'STUDENTITY_SYNTHETIC_M1' => 'true']);
        $proxy->setInput(json_encode([
            'id' => $this->id, 'control' => $control, 'mode' => $mode,
            'business' => ['digest' => $digest, 'student' => $studentId, 'case' => $caseId, 'notices' => [(string) Str::uuid(), (string) Str::uuid()],
                'email' => ['replacement-'.$studentId.'@example.invalid']],
        ], JSON_THROW_ON_ERROR));
        $proxy->setTimeout(45);

        $connection = app('db')->connection('mongodb');
        $original = $connection->getDatabase();
        $observer = new class implements CommandSubscriber
        {
            public ?array $transaction = null;

            public int $commitAttempts = 0;

            public array $transactionKeys = [];

            public function commandStarted(CommandStartedEvent $event): void
            {
                $doc = (array) $event->getCommand();
                if (($doc['autocommit'] ?? null) === false && isset($doc['lsid'], $doc['txnNumber'])) {
                    $this->transaction = ['lsid' => $doc['lsid'], 'txnNumber' => new Int64((string) $doc['txnNumber'])];
                    $this->transactionKeys[hash('sha256', (string) Document::fromPHP($this->transaction))] = true;
                }
                if ($event->getCommandName() === 'commitTransaction') {
                    $this->commitAttempts++;
                }
            }

            public function commandFailed(CommandFailedEvent $event): void {}

            public function commandSucceeded(CommandSucceededEvent $event): void {}
        };

        $abortOwned = function () use ($observer, $mode): void {
            if ($observer->transaction !== null) {
                $socket = stream_socket_client('tcp://127.0.0.1:27017', $errno, $message, 2);
                self::assertIsResource($socket);
                stream_set_timeout($socket, 2);
                try {
                    $document = (string) Document::fromPHP(['abortTransaction' => 1, 'autocommit' => false, '$db' => 'admin'] + $observer->transaction);
                    $body = pack('V', 0)."\0".$document;
                    $packet = pack('V4', strlen($body) + 16, 1, 0, 2013).$body;
                    fwrite($socket, $packet);
                    $read = static function (int $bytes) use ($socket): string {
                        $result = '';
                        while (strlen($result) < $bytes) {
                            $chunk = fread($socket, $bytes - strlen($result));
                            if ($chunk === false || $chunk === '') {
                                throw new \RuntimeException('Owned transaction cleanup response unavailable.');
                            }
                            $result .= $chunk;
                        }

                        return $result;
                    };
                    $header = $read(16);
                    $size = unpack('V', $header)[1];
                    $reply = $read($size - 16);
                    $row = Document::fromBSON(substr($reply, 5))->toPHP(['root' => 'array']);
                    self::assertTrue(($row['ok'] ?? 0) == 1 || (($row['code'] ?? null) === 251 || (in_array($mode, ['after_commit', 'stall_after_commit'], true) && ($row['code'] ?? null) === 256)));
                } finally {
                    fclose($socket);
                }
                $observer->transaction = null;
            }
        };

        $beforeState = $this->completionState($studentId, $caseId);
        $invoke = fn () => app(SyntheticRecoveryService::class)->complete($caseId, $compToken, 'synthetic-new-password');

        $client = null;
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
            $connection->setDatabase($client->selectDatabase('studentity_synthetic_m1_security'));

            $result = null;
            $error = null;
            try {
                $started = microtime(true);
                $result = $invoke();
            } catch (Exception $e) {
                $error = $e;
            } finally {
                $connection->setDatabase($original);
            }

            self::assertNull($result);
            self::assertNotNull($error, $proxy->getOutput());
            self::assertSame($mode !== 'stall_delivery_insert', $error->hasErrorLabel('UnknownTransactionCommitResult'), $proxy->getOutput());
            if (str_starts_with($mode, 'stall_')) {
                if ($mode === 'stall_delivery_insert') {
                    self::assertInstanceOf(BulkWriteException::class, $error);
                    self::assertInstanceOf(ConnectionTimeoutException::class, $error->getPrevious());
                } else {
                    self::assertInstanceOf(ConnectionTimeoutException::class, $error);
                }
                self::assertStringContainsString('"fault":"'.$mode.'"', $proxy->getOutput());
                self::assertStringNotContainsString('"guardFailure"', $proxy->getOutput());
                self::assertGreaterThanOrEqual(1.0, microtime(true) - $started);
                self::assertLessThan(12.0, microtime(true) - $started);
            }

            self::assertCount(1, $observer->transactionKeys, 'Never replay the mutation body in another transaction.');
            if ($mode === 'stall_delivery_insert') {
                self::assertSame(0, $observer->commitAttempts);
                self::assertSame(1, substr_count($proxy->getOutput(), '"fault":"stall_delivery_insert"'));
            }
            $committed = in_array($mode, ['after_commit', 'stall_after_commit'], true);
            if (! $committed) {
                self::assertSame($beforeState, $this->completionState($studentId, $caseId), 'No partial business effects before any test cleanup or explicit replay.');
            }
            self::assertSame(['status' => $committed ? 200 : 503, 'outcome' => $committed ? 'committed' : 'unknown', 'retryable' => false], $this->receiptProbe('lost_email', $caseId, $compToken, 'synthetic-new-password'));
            $this->receiptHttp('lost_email', $caseId, $compToken, 'synthetic-new-password')->assertStatus($committed ? 200 : 503);

            $abortOwned();
            file_put_contents($control, '0');

            $replayed = null;
            $replayStatus = null;
            try {
                $replayed = $invoke();
            } catch (HttpExceptionInterface $e) {
                $replayStatus = $e->getStatusCode();
            }

            if ($committed) {
                self::assertSame(409, $replayStatus);
            } else {
                self::assertSame(['accepted' => true], $replayed);
            }

            $mailDocs = $authority->selectCollection('recovery_mailbox_v1')->find(['case_id' => $caseId])->toArray();
            $kinds = [];
            foreach ($mailDocs as $mbDoc) {
                $d = json_decode($cipher->open($mbDoc['ciphertext'], $cipher->keyId, 'synthetic.recovery.mail.v1:'.$mbDoc['_id']), true);
                $kinds[] = $d['kind'];
            }
            self::assertContains('security_old', $kinds);
            self::assertContains('security_new', $kinds);
            self::assertSame(1, array_sum(array_map(fn ($k) => $k === 'security_old' ? 1 : 0, $kinds)));
            self::assertSame(1, array_sum(array_map(fn ($k) => $k === 'security_new' ? 1 : 0, $kinds)));
            self::assertSame(1, $authority->selectCollection('recovery_completion_receipts_v1')->countDocuments(['case_id' => $caseId, 'operation' => 'lost_email']));
            $this->assertReceiptEvidence('lost_email', $caseId, $compToken, 'synthetic-new-password');

        } finally {
            $connection->setDatabase($original);
            try {
                $abortOwned();
            } finally {
                if ($client !== null) {
                    $client->getManager()->removeSubscriber($observer);
                }
                if ($proxy->isRunning()) {
                    $proxy->stop(0);
                }
                if (is_file($control)) {
                    unlink($control);
                }
                rmdir($directory);
            }
        }
    }

    #[DataProvider('recoveryModes')]
    public function test_privileged_recovery_completion_uncertain_commit_and_replay_convergence(string $mode): void
    {
        // Setup staff actor with privileged recovery permissions
        [$cookie, $digest] = $this->setupStaffActor();

        // Create privileged recovery intake and approvals
        $authority = new Database($this->db->getManager(), 'studentity_synthetic_m1_authority');
        $caseId = (string) Str::uuid();
        $this->fixtureCases[] = $caseId;
        $now = new UTCDateTime;
        $expires = new UTCDateTime((time() + 240) * 1000);

        // Create 3 evidence rows with required kinds
        $refs = [];
        $evidence = [];
        foreach (['university_appointment', 'official_identity', 'independent_review'] as $kind) {
            $ref = (string) Str::uuid();
            $refs[] = $ref;
            $row = ['_id' => $ref, 'target_id' => $this->id, 'kind' => $kind, 'person_key' => 'SYN-P-'.$this->id, 'source_id' => (string) Str::uuid(), 'authorized' => true, 'revision' => new Int64(1), 'expires_at' => $expires];
            $authority->selectCollection('privileged_evidence_v1')->insertOne($row);
            $evidence[] = $row;
        }

        // Create intake document with all required fingerprints
        $checkpoint = $authority->selectCollection('accounts')->findOne(['_id' => $this->id]);
        $owner = bin2hex(random_bytes(32));
        $oldCredentialRef = $this->db->selectCollection('credentials')->findOne(['user_id' => $this->id, 'credential_type' => 'totp'])['_id'];
        $oldEncrypted = $this->db->selectCollection('credentials')->findOne(['_id' => $oldCredentialRef])['encrypted_secret'];
        $intake = [
            '_id' => $caseId, 'target_id' => $this->id, 'person_key' => 'SYN-P-'.$this->id, 'evidence_refs' => $refs,
            'authorized' => true, 'expires_at' => $expires, 'revision' => new Int64(1),
            'epoch' => new Int64(1),  // User already has epoch 1 from setupStaffActor
            'authorization' => $checkpoint['authorization'], 'credential_fingerprint' => $checkpoint['credential_fingerprint'],
            'email_fingerprint' => SyntheticRecoveryService::emails($this->db, $this->id),
            'mfa_fingerprint' => SyntheticIdentityRegistry::hash([$oldCredentialRef, 1, hash('sha256', $oldEncrypted->getData())]),
            'recipient' => $this->id.'@example.invalid', 'owner_digest' => hash('sha256', 'privileged-owner:'.$caseId.':'.$owner),
        ];
        $authority->selectCollection('privileged_intakes_v1')->insertOne($intake);
        $sourceHash = SyntheticIdentityRegistry::hash([$intake, $evidence]);

        // Create 2 appointments with independent principals/designations
        $appointments = [];
        $assertions = [];
        $proofs = [];
        for ($i = 0; $i < 2; $i++) {
            $aptRef = (string) Str::uuid();
            $appointments[] = $aptRef;
            $this->fixtureAppointments[] = $aptRef;
            $appointment = ['_id' => $aptRef, 'principal_id' => (string) Str::uuid(), 'designation_id' => (string) Str::uuid(), 'authorized' => true, 'expires_at' => $expires, 'revision' => new Int64(1)];
            $authority->selectCollection('custodian_appointments_v1')->insertOne($appointment);

            $assertRef = (string) Str::uuid();
            $secret = bin2hex(random_bytes(32));
            $assertions[] = $assertRef;
            $proofs[] = $assertRef.'.'.$secret;
            $authority->selectCollection('custodian_assertions_v1')->insertOne([
                '_id' => $assertRef, 'case_id' => $caseId, 'appointment_ref' => $aptRef, 'decision' => 'approve', 'evidence_ref' => $refs[2],
                'source_hash' => $sourceHash, 'proof_digest' => hash('sha256', 'custodian:'.$assertRef.':'.$secret),
                'mfa_at' => $now, 'expires_at' => $expires, 'used' => false,
            ]);
        }

        // Approve both appointments
        $service = app(SyntheticPrivilegedRecoveryService::class);
        $service->approve($caseId, ['custodianAppointmentRef' => $appointments[0], 'decision' => 'approve', 'evidenceRef' => $refs[2]], $proofs[0]);
        $service->approve($caseId, ['custodianAppointmentRef' => $appointments[1], 'decision' => 'approve', 'evidenceRef' => $refs[2]], $proofs[1]);

        // Begin the recovery
        $cipher = app(SyntheticMfaCrypto::class)->cipher();
        $service->begin($caseId, $owner, 'synthetic-new-admin-password');

        // Get the draft and create TOTP code
        $pin = $authority->selectCollection('privileged_recoveries_v1')->findOne(['_id' => $caseId]);
        $draftData = json_decode($cipher->open($pin['draft'], $cipher->keyId, 'synthetic.privileged.draft.v1:'.$caseId), true);
        $seed = base64_decode($draftData['seed'], true);
        $totpCode = Totp::code($seed, intdiv(time(), 30));

        $directory = storage_path('app/private/network-fault-tests/'.$this->id);
        mkdir($directory, 0700, true);
        $control = $directory.'/enabled';
        file_put_contents($control, '1');

        $proxy = new Process([PHP_BINARY, base_path('tests/Support/synthetic-network-proxy.php')], base_path(), ['APP_ENV' => 'testing', 'STUDENTITY_SYNTHETIC_M1' => 'true']);
        $proxy->setInput(json_encode([
            'id' => $this->id, 'control' => $control, 'mode' => $mode,
            'business' => ['digest' => $digest, 'student' => $this->id, 'case' => $caseId, 'notices' => [(string) Str::uuid(), (string) Str::uuid()],
                'evidence' => $refs, 'appointments' => $appointments, 'assertions' => $assertions],
        ], JSON_THROW_ON_ERROR));
        $proxy->setTimeout(45);

        $connection = app('db')->connection('mongodb');
        $original = $connection->getDatabase();
        $observer = new class implements CommandSubscriber
        {
            public ?array $transaction = null;

            public int $commitAttempts = 0;

            public array $transactionKeys = [];

            public function commandStarted(CommandStartedEvent $event): void
            {
                $doc = (array) $event->getCommand();
                if (($doc['autocommit'] ?? null) === false && isset($doc['lsid'], $doc['txnNumber'])) {
                    $this->transaction = ['lsid' => $doc['lsid'], 'txnNumber' => new Int64((string) $doc['txnNumber'])];
                    $this->transactionKeys[hash('sha256', (string) Document::fromPHP($this->transaction))] = true;
                }
                if ($event->getCommandName() === 'commitTransaction') {
                    $this->commitAttempts++;
                }
            }

            public function commandFailed(CommandFailedEvent $event): void {}

            public function commandSucceeded(CommandSucceededEvent $event): void {}
        };

        $abortOwned = function () use ($observer, $mode): void {
            if ($observer->transaction !== null) {
                $socket = stream_socket_client('tcp://127.0.0.1:27017', $errno, $message, 2);
                self::assertIsResource($socket);
                stream_set_timeout($socket, 2);
                try {
                    $document = (string) Document::fromPHP(['abortTransaction' => 1, 'autocommit' => false, '$db' => 'admin'] + $observer->transaction);
                    $body = pack('V', 0)."\0".$document;
                    $packet = pack('V4', strlen($body) + 16, 1, 0, 2013).$body;
                    fwrite($socket, $packet);
                    $read = static function (int $bytes) use ($socket): string {
                        $result = '';
                        while (strlen($result) < $bytes) {
                            $chunk = fread($socket, $bytes - strlen($result));
                            if ($chunk === false || $chunk === '') {
                                throw new \RuntimeException('Owned transaction cleanup response unavailable.');
                            }
                            $result .= $chunk;
                        }

                        return $result;
                    };
                    $header = $read(16);
                    $size = unpack('V', $header)[1];
                    $reply = $read($size - 16);
                    $row = Document::fromBSON(substr($reply, 5))->toPHP(['root' => 'array']);
                    self::assertTrue(($row['ok'] ?? 0) == 1 || (($row['code'] ?? null) === 251 || (in_array($mode, ['after_commit', 'stall_after_commit'], true) && ($row['code'] ?? null) === 256)));
                } finally {
                    fclose($socket);
                }
                $observer->transaction = null;
            }
        };

        $beforeState = $this->completionState($this->id, $caseId);
        $invoke = fn () => $service->complete($caseId, $owner, $totpCode);

        $client = null;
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
            $connection->setDatabase($client->selectDatabase('studentity_synthetic_m1_security'));

            $result = null;
            $error = null;
            try {
                $started = microtime(true);
                $result = $invoke();
            } catch (Exception $e) {
                $error = $e;
            } finally {
                $connection->setDatabase($original);
            }

            self::assertNull($result, 'Uncertain completion result must not claim accepted data');
            self::assertNotNull($error, $proxy->getOutput());
            self::assertSame($mode !== 'stall_delivery_insert', $error->hasErrorLabel('UnknownTransactionCommitResult'), $proxy->getOutput());
            if (str_starts_with($mode, 'stall_')) {
                if ($mode === 'stall_delivery_insert') {
                    self::assertInstanceOf(BulkWriteException::class, $error);
                    self::assertInstanceOf(ConnectionTimeoutException::class, $error->getPrevious());
                } else {
                    self::assertInstanceOf(ConnectionTimeoutException::class, $error);
                }
                self::assertStringContainsString('"fault":"'.$mode.'"', $proxy->getOutput());
                self::assertStringNotContainsString('"guardFailure"', $proxy->getOutput());
                self::assertGreaterThanOrEqual(1.0, microtime(true) - $started);
                self::assertLessThan(12.0, microtime(true) - $started);
            }
            self::assertGreaterThanOrEqual($mode === 'stall_delivery_insert' ? 0 : 1, $observer->commitAttempts);
            self::assertStringNotContainsString('"guardFailure"', $proxy->getOutput());
            self::assertStringContainsString('"fault"', $proxy->getOutput());

            self::assertCount(1, $observer->transactionKeys, 'Never replay the mutation body in another transaction.');
            if ($mode === 'stall_delivery_insert') {
                self::assertSame(0, $observer->commitAttempts);
                self::assertSame(1, substr_count($proxy->getOutput(), '"fault":"stall_delivery_insert"'));
            }
            $committed = in_array($mode, ['after_commit', 'stall_after_commit'], true);
            if (! $committed) {
                self::assertSame($beforeState, $this->completionState($this->id, $caseId), 'No partial business effects before any test cleanup or explicit replay.');
            }
            self::assertSame(['status' => $committed ? 200 : 503, 'outcome' => $committed ? 'committed' : 'unknown', 'retryable' => false], $this->receiptProbe('privileged', $caseId, $owner, $totpCode));
            $this->receiptHttp('privileged', $caseId, $owner, $totpCode)->assertStatus($committed ? 200 : 503);

            $abortOwned();
            file_put_contents($control, '0');

            $replayed = null;
            $replayStatus = null;
            try {
                $replayed = $invoke();
            } catch (HttpExceptionInterface $e) {
                $replayStatus = $e->getStatusCode();
            }

            if ($committed) {
                self::assertSame(409, $replayStatus, 'After-commit fault must conflict on replay');
            } else {
                self::assertSame(['accepted' => true], $replayed, 'Before-commit fault must replay successfully');
            }

            // Post-state assertions
            $mfa = $authority->selectCollection('mfa_credentials_v1')->findOne(['_id' => $this->id]);
            self::assertSame(2, $mfa['generation'], 'MFA generation must be 2 after completion');
            self::assertNotSame($oldCredentialRef, $mfa['credential_id'], 'New MFA credential must be generated');

            $oldCred = $this->db->selectCollection('credentials')->findOne(['_id' => $oldCredentialRef]);
            self::assertNotNull($oldCred['invalidated_at'], 'Old TOTP must be invalidated');

            $newPassword = $this->db->selectCollection('credentials')->findOne(['user_id' => $this->id, 'credential_type' => 'password', 'schema_version' => 1]);
            self::assertNotNull($newPassword, 'New password credential must exist');

            $user = $this->db->selectCollection('users')->findOne(['_id' => $this->id]);
            self::assertSame(2, (int) (string) $user['security_epoch'], 'Security epoch must be 2');

            $recoveryCase = $this->db->selectCollection('recovery_cases')->findOne(['_id' => $caseId]);
            self::assertSame('closed', $recoveryCase['status'], 'Recovery case must be closed');

            $mailDocs = $authority->selectCollection('recovery_mailbox_v1')->find(['case_id' => $caseId])->toArray();
            self::assertCount(1, $mailDocs, 'Exactly one mailbox document must exist');
            $mailData = json_decode($cipher->open($mailDocs[0]['ciphertext'], $cipher->keyId, 'synthetic.privileged.mail.v1:'.$mailDocs[0]['_id']), true);
            self::assertSame('privileged_security', $mailData['kind'], 'Mailbox must contain privileged_security message');

            $audits = $this->db->selectCollection('audit_events')->find(['target_id' => $caseId])->toArray();
            self::assertGreaterThanOrEqual(1, count($audits), 'At least one audit event must exist');
            $completeAudit = null;
            foreach ($audits as $audit) {
                if (($audit['event_redacted']['ability'] ?? null) === 'privileged_recovery.complete') {
                    $completeAudit = $audit;
                    break;
                }
            }
            self::assertNotNull($completeAudit, 'privileged_recovery.complete audit must exist');
            self::assertSame(1, $authority->selectCollection('recovery_completion_receipts_v1')->countDocuments(['case_id' => $caseId, 'operation' => 'privileged']));
            $this->assertReceiptEvidence('privileged', $caseId, $owner, $totpCode);

            // Authority Revocation test
            $authority->selectCollection('sessions')->updateOne(['_id' => $digest, 'user' => $this->id], ['$set' => ['revoked' => true]]);
            $denied = null;
            try {
                $invoke();
            } catch (HttpExceptionInterface $e) {
                $denied = $e->getStatusCode();
            }
            self::assertSame(409, $denied, 'Closed privileged recovery case must conflict on post-revocation replay.');

            $auditDir = storage_path('app/private/business-commit-evidence');
            if (! is_dir($auditDir)) {
                mkdir($auditDir, 0700, true);
            }
            file_put_contents($auditDir.'/'.$this->id.'-privileged-'.$mode.'.json', json_encode([
                'operation' => 'privileged_recovery_completion', 'mode' => $mode, 'unknownCommit' => $mode !== 'stall_delivery_insert',
                'committed' => $committed, 'finalGeneration' => (int) (string) $mfa['generation'],
                'securityEpoch' => (int) (string) $user['security_epoch'],
            ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

        } finally {
            $connection->setDatabase($original);
            try {
                $abortOwned();
            } finally {
                if ($client !== null) {
                    $client->getManager()->removeSubscriber($observer);
                }
                if ($proxy->isRunning()) {
                    $proxy->stop(0);
                }
                if (is_file($control)) {
                    unlink($control);
                }
                rmdir($directory);
            }
        }
    }

    public function test_business_guard_rejects_other_owners_and_unapproved_mutations(): void
    {
        require_once base_path('tests/Support/synthetic-network-guard.php');
        $id = (string) Str::uuid();
        $notice = (string) Str::uuid();
        $profile = ['digest' => str_repeat('a', 64), 'notices' => [$notice, (string) Str::uuid()]];
        $db = 'studentity_synthetic_m1_security';
        $find = ['find' => 'users', 'filter' => ['_id' => $id], '$db' => $db];
        self::assertSame($find, syntheticBusinessNetworkCommand($find, $id, $profile));
        $update = ['update' => 'users', 'updates' => [['q' => ['_id' => $id], 'u' => ['$inc' => ['auth_admission_revision' => 1]]]], '$db' => $db];
        self::assertSame($update, syntheticBusinessNetworkCommand($update, $id, $profile));
        $otherOwner = $find;
        $otherOwner['filter']['_id'] = (string) Str::uuid();
        $acceptedDb = $find;
        $acceptedDb['$db'] = 'studentity_test_m0';
        $multi = $update;
        $multi['updates'][0]['multi'] = true;
        $escalation = $update;
        $escalation['updates'][0]['u'] = ['$set' => ['kind' => 'system_admin']];
        $upsert = $update;
        $upsert['updates'][0]['upsert'] = true;
        $delete = ['delete' => 'users', 'deletes' => [['q' => ['_id' => $id], 'limit' => 1]], '$db' => $db];
        $ackOverride = ['update' => 'notice_acknowledgments', 'updates' => [['q' => ['user_id' => $id, 'notice_version_id' => $notice], 'u' => ['$setOnInsert' => ['user_id' => (string) Str::uuid()]], 'upsert' => true]], '$db' => $db];
        $versionOverride = $ackOverride;
        $versionOverride['updates'][0]['u']['$setOnInsert'] = ['notice_version_id' => (string) Str::uuid()];
        foreach ([$otherOwner, $acceptedDb, $multi, $escalation, $upsert, $delete, $ackOverride, $versionOverride] as $doc) {
            $error = null;
            try {
                syntheticBusinessNetworkCommand($doc, $id, $profile);
            } catch (\RuntimeException $e) {
                $error = $e;
            }
            self::assertNotNull($error, 'Refuse cross-owner, accepted-database and unapproved writes before forwarding.');
        }

        // MongoDB encodes replaceOne as update/u with a full replacement document.
        $acceptedReplace = ['update' => 'recovery_cases', 'updates' => [['q' => ['_id' => $id], 'u' => ['_id' => $id, 'target_user_id' => $id, 'status' => 'closed']]], '$db' => $db];
        self::assertSame($acceptedReplace, syntheticBusinessNetworkCommand($acceptedReplace, $id, $profile));
        $authReplace = ['update' => 'mfa_credentials_v1', 'updates' => [['q' => ['_id' => $id], 'u' => ['_id' => $id, 'generation' => 2]]], '$db' => 'studentity_synthetic_m1_authority'];
        self::assertSame($authReplace, syntheticBusinessNetworkCommand($authReplace, $id, $profile));

        $wrongOwnerReplace = $acceptedReplace;
        $wrongOwnerReplace['updates'][0]['q']['_id'] = (string) Str::uuid();
        $upsertReplace = $acceptedReplace;
        $upsertReplace['updates'][0]['upsert'] = true;
        $multiReplace = $acceptedReplace;
        $multiReplace['updates'][] = $acceptedReplace['updates'][0];
        $otherCollectionReplace = ['update' => 'users', 'updates' => [['q' => ['_id' => $id], 'u' => ['_id' => $id, 'kind' => 'system_admin']]], '$db' => $db];
        foreach ([$wrongOwnerReplace, $upsertReplace, $multiReplace, $otherCollectionReplace] as $doc) {
            $error = null;
            try {
                syntheticBusinessNetworkCommand($doc, $id, $profile);
            } catch (\RuntimeException $e) {
                $error = $e;
            }
            self::assertNotNull($error, 'Refuse wrong-owner, upsert, multi or unauthorized replacement.');
        }
    }

    private function completionState(string $user, string $case): string
    {
        $state = [];
        foreach (['users', 'credentials', 'user_emails', 'user_sessions', 'recovery_cases'] as $name) {
            $filter = match ($name) {
                'users' => ['_id' => $user], 'recovery_cases' => ['_id' => $case], default => ['user_id' => $user],
            };
            $state['local:'.$name] = $this->db->selectCollection($name)->find($filter, ['sort' => ['_id' => 1]])->toArray();
        }
        $authority = new Database($this->db->getManager(), 'studentity_synthetic_m1_authority');
        foreach (['accounts', 'sessions', 'recovery_mailbox_v1', 'recovery_completion_receipts_v1'] as $name) {
            $filter = match ($name) {
                'accounts' => ['_id' => $user], 'sessions' => ['user' => $user], default => ['case_id' => $case],
            };
            $state['authority:'.$name] = $authority->selectCollection($name)->find($filter, ['sort' => ['_id' => 1]])->toArray();
        }

        return SyntheticIdentityRegistry::hash($state);
    }

    private function receiptHttp(string $operation, string $case, string $token, string $command)
    {
        unset($this->defaultCookies['studentity_synthetic_m1']);
        app('auth')->forgetGuards();
        app('session')->forgetDrivers();
        $cookie = $this->cookie($this->get('/sanctum/csrf-cookie')->assertNoContent());
        $row = (new Client(config('synthetic_m1.uri')))->selectDatabase('studentity_synthetic_m1_sessions')->selectCollection('envelopes_v1')->findOne(['_id' => hash('sha256', $cookie)]);
        $csrf = json_decode(json_decode(app('encrypter')->decryptString($row['payload']->getData()), true)['payload_json'], true)['_token'];
        $body = ['caseId' => $case, 'token' => $token, '_token' => $csrf] + ($operation === 'lost_email' ? ['newPassword' => $command] : ['oneTimeCode' => $command]);
        $response = $this->postJson('/api/v1/auth/'.($operation === 'lost_email' ? 'lost-email' : 'privileged').'-recovery-reconciliations', $body);
        self::assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        self::assertStringNotContainsString($token, $response->getContent());
        if ($response->status() === 200) {
            $response->assertExactJson(['outcome' => 'committed', 'retryable' => false]);
        } else {
            $response->assertJsonPath('code', 'recovery_outcome_unknown')->assertJsonMissingPath('outcome');
            self::assertSame([], $response->headers->getCookies());
        }
        $this->getJson('/api/v1/me')->assertUnauthorized(); // A receipt never authenticates.

        return $response;
    }

    private function receiptProbe(string $operation, string $case, string $token, string $command, bool $future = false, bool $wrongKey = false): array
    {
        $key = 'base64:'.base64_encode(random_bytes(32));
        $process = new Process([PHP_BINARY, base_path('tests/Support/synthetic-receipt-reader.php')], base_path(), ['APP_ENV' => 'testing', 'STUDENTITY_SYNTHETIC_M1' => 'true']);
        $process->setInput(json_encode(['operation' => $operation, 'case' => $case, 'token' => $token, 'command' => $command, 'future' => $future,
            'authKey' => $wrongKey && $operation === 'lost_email' ? $key : config('synthetic_m1.authentication_key'),
            'mfaKey' => $wrongKey && $operation === 'privileged' ? $key : config('synthetic_m1.mfa_key')], JSON_THROW_ON_ERROR));
        $process->setTimeout(20);
        $process->mustRun();

        return json_decode($process->getOutput(), true, 16, JSON_THROW_ON_ERROR);
    }

    private function assertReceiptEvidence(string $operation, string $case, string $token, string $command): void
    {
        self::assertSame(['status' => 200, 'outcome' => 'committed', 'retryable' => false], $this->receiptProbe($operation, $case, $token, $command));
        $this->receiptHttp($operation, $case, $token, $command)->assertOk();
        self::assertSame(401, $this->receiptProbe($operation, $case, str_repeat('0', 64), $command)['status']);
        $wrong = $operation === 'lost_email' ? 'different-synthetic-password' : ($command === '000000' ? '111111' : '000000');
        self::assertSame(401, $this->receiptProbe($operation, $case, $token, $wrong)['status']);
        self::assertSame(401, $this->receiptProbe($operation, $case, $token, $command, true)['status']);
        self::assertSame(503, $this->receiptProbe($operation, $case, $token, $command, false, true)['status']);
        $authority = new Database($this->db->getManager(), 'studentity_synthetic_m1_authority');
        $receipts = $authority->selectCollection('recovery_completion_receipts_v1');
        $receipt = $receipts->findOne(['case_id' => $case, 'operation' => $operation]);
        $encoded = json_encode($receipt, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString($token, $encoded);
        foreach (['token', 'newPassword', 'oneTimeCode', 'password', 'seed', 'draft'] as $field) {
            self::assertArrayNotHasKey($field, (array) $receipt);
        }
        $receipts->updateOne(['_id' => $receipt['_id']], ['$set' => ['post_state' => str_repeat('0', 64)]]);
        try {
            self::assertSame(503, $this->receiptProbe($operation, $case, $token, $command)['status']);
        } finally {
            $receipts->updateOne(['_id' => $receipt['_id']], ['$set' => ['post_state' => $receipt['post_state']]]);
        }
        $local = $this->db->selectCollection('recovery_cases')->findOne(['_id' => $case]);
        $this->db->selectCollection('recovery_cases')->updateOne(['_id' => $case], ['$set' => ['status' => 'open']]);
        try {
            self::assertSame(['status' => 503, 'outcome' => 'unknown', 'retryable' => false], $this->receiptProbe($operation, $case, $token, $command));
        } finally {
            $this->db->selectCollection('recovery_cases')->updateOne(['_id' => $case], ['$set' => ['status' => $local['status']]]);
        }
        $first = $receipt['sources'][0];
        $source = $authority->selectCollection($first['collection'])->findOne(['_id' => $first['id']]);
        $authority->selectCollection($first['collection'])->updateOne(['_id' => $first['id']], ['$set' => ['authorized' => false]]);
        try {
            self::assertSame(['status' => 503, 'outcome' => 'unknown', 'retryable' => false], $this->receiptProbe($operation, $case, $token, $command));
        } finally {
            $authority->selectCollection($first['collection'])->updateOne(['_id' => $first['id']], ['$set' => ['authorized' => $source['authorized']]]);
        }
        if ($operation === 'lost_email') {
            $pin = $authority->selectCollection('lost_email_recoveries_v1')->findOne(['_id' => $case]);
            $adminSession = $this->db->selectCollection('user_sessions')->findOne(['user_id' => $pin['admin_id'], 'session_digest' => new Binary(hex2bin($pin['admin_session']))]);
            $adminMfa = $authority->selectCollection('mfa_credentials_v1')->findOne(['_id' => $pin['admin_id']]);
            foreach ([
                [$authority->selectCollection('identity_subjects_v1'), $receipt['user_id'], 'blocked', true],
                [$this->db->selectCollection('user_sessions'), $adminSession['_id'], 'revoked_at', new UTCDateTime],
                [$this->db->selectCollection('credentials'), $adminMfa['credential_id'], 'invalidated_at', new UTCDateTime],
            ] as [$collection, $id, $field, $value]) {
                $before = $collection->findOne(['_id' => $id]);
                $collection->updateOne(['_id' => $id], ['$set' => [$field => $value]]);
                try {
                    self::assertSame(['status' => 503, 'outcome' => 'unknown', 'retryable' => false], $this->receiptProbe($operation, $case, $token, $command), $field);
                } finally {
                    $collection->updateOne(['_id' => $id], isset($before[$field]) ? ['$set' => [$field => $before[$field]]] : ['$unset' => [$field => '']]);
                }
            }
        }
        self::assertSame(1, $receipts->countDocuments(['case_id' => $case, 'operation' => $operation]));
        self::assertSame(['status' => 200, 'outcome' => 'committed', 'retryable' => false], $this->receiptProbe($operation, $case, $token, $command));
        $this->receiptHttp($operation, $case, $token, $command)->assertOk();
    }

    private function setupStaffActor(): array
    {
        // Ensure existing student role is removed before adding system_admin
        $this->db->selectCollection('users')->updateOne(['_id' => $this->id], ['$set' => ['kind' => 'system_admin'], '$unset' => ['system_id' => '']]);
        $this->db->selectCollection('role_grants')->deleteMany(['user_id' => $this->id]);
        $this->db->selectCollection('role_grants')->insertOne([
            '_id' => (string) Str::uuid(),
            'user_id' => $this->id,
            'role_name' => 'system_admin',
            'permission_set' => (object) [
                'account.read' => true, 'student.read' => true, 'identity.review' => true,
                'admin.duplicates' => true, 'admin.recovery' => true,
            ],
            'is_active' => true,
            'granted_at' => new UTCDateTime,
            'schema_version' => 1,
        ]);
        $this->authorizeFixtureState();
        [$cookie] = $this->signIn();
        $digest = hash('sha256', $cookie);
        $this->setupMfaTrust($this->id, $digest);

        return [$cookie, $digest];
    }

    /** Establishes the exact MFA-trust state SyntheticMfaTrust::valid inspects: one active TOTP
     * credential, a matching authority pin, and identical mfa_* markers on both session rows. */
    private function setupMfaTrust(string $userId, string $digest, int $generation = 1): void
    {
        $now = new UTCDateTime;
        $step = intdiv($now->toDateTime()->getTimestamp(), 30);
        $credentialId = (string) Str::uuid();
        $cipher = app(SyntheticMfaCrypto::class)->cipher();
        $secret = $cipher->seal(random_bytes(20), 'synthetic.mfa.credential.v1:'.$userId.':'.$credentialId.':'.$generation);
        $this->db->selectCollection('credentials')->insertOne([
            '_id' => $credentialId, 'user_id' => $userId, 'credential_type' => 'totp',
            'encrypted_secret' => $secret, 'payload_key_id' => $cipher->keyId,
            'mfa_generation' => $generation, 'created_at' => $now, 'schema_version' => 1,
        ]);
        $authority = new Database($this->db->getManager(), 'studentity_synthetic_m1_authority');
        $authority->selectCollection('mfa_credentials_v1')->insertOne([
            '_id' => $userId, 'credential_id' => $credentialId, 'generation' => $generation,
            'secret_hash' => hash('sha256', $secret->getData()), 'last_step' => new Int64($step),
        ]);
        $mfa = ['mfa_verified_at' => $now, 'mfa_credential_id' => $credentialId, 'mfa_generation' => $generation, 'mfa_step' => new Int64($step)];
        $this->db->selectCollection('user_sessions')->updateOne(
            ['user_id' => $userId, 'session_digest' => new Binary(hex2bin($digest))], ['$set' => $mfa]);
        $authority->selectCollection('sessions')->updateOne(['_id' => $digest, 'user' => $userId], ['$set' => $mfa]);
    }

    private function setupStudentUser(?string $programId = null): string
    {
        $studentId = (string) Str::uuid();
        $this->fixtureUsers[] = $studentId;
        $now = new UTCDateTime;
        $this->db->selectCollection('users')->insertOne([
            '_id' => $studentId, 'kind' => 'student', 'account_state' => 'provisional',
            'system_id' => 'STY-2026-'.strtoupper(substr(str_replace('-', '', $studentId), 0, 8)),
            'security_epoch' => new Int64(0), 'created_at' => $now, 'updated_at' => $now,
            'schema_version' => 1, 'academic_identity_verified' => false,
        ]);
        $authority = new Database($this->db->getManager(), 'studentity_synthetic_m1_authority');
        $authority->selectCollection('system_ids_v1')->insertOne([
            '_id' => $studentId, 'system_id' => 'STY-2026-'.strtoupper(substr(str_replace('-', '', $studentId), 0, 8)),
            'intent_fingerprint' => hash('sha256', 'fixture:'.$studentId), 'state' => 'issued',
            'revision' => new Int64(1), 'created_at' => $now,
        ]);
        $this->db->selectCollection('user_emails')->insertOne([
            '_id' => (string) Str::uuid(), 'user_id' => $studentId, 'email' => $studentId.'@example.invalid',
            'email_normalized' => $studentId.'@example.invalid', 'is_current' => true, 'is_primary' => true,
            'verified_at' => $now, 'created_at' => $now, 'schema_version' => 1,
        ]);
        $this->db->selectCollection('credentials')->insertOne([
            '_id' => (string) Str::uuid(), 'user_id' => $studentId, 'credential_type' => 'password',
            'secret_hash' => app('hash')->make('synthetic-password-only'), 'created_at' => $now, 'schema_version' => 1,
        ]);
        $this->db->selectCollection('role_grants')->insertOne([
            '_id' => (string) Str::uuid(), 'user_id' => $studentId, 'role_name' => 'student',
            'permission_set' => (object) ['account.read' => true], 'is_active' => true,
            'granted_at' => $now, 'schema_version' => 1,
        ]);

        $database = app('db')->connection('mongodb')->getDatabase();
        $tx = $database->getManager()->startSession();
        try {
            $tx->startTransaction();
            $state = new SyntheticAccountState($database);
            $state->bootstrap($state->context($studentId, $tx), $tx);
            app(SyntheticIdentityRegistry::class)->bootstrap($studentId, $programId ?? (string) Str::uuid(), $tx);
            $tx->commitTransaction();
        } finally {
            if ($tx->isInTransaction()) {
                $tx->abortTransaction();
            }
            $tx->endSession();
        }

        return $studentId;
    }

    private function setupEvidence(string $studentId, string $programId): array
    {
        $authority = new Database($this->db->getManager(), 'studentity_synthetic_m1_authority');
        $refs = [];
        foreach (['university_id', 'academic_source', 'heightened_review'] as $kind) {
            $ref = (string) Str::uuid();
            $refs[] = $ref;
            $authority->selectCollection('identity_evidence_v1')->insertOne([
                '_id' => $ref, 'student_id' => $studentId, 'program_id' => $programId,
                'university_id' => 'SYN-U-'.$studentId, 'person_key' => 'SYN-P-'.$studentId,
                'kind' => $kind, 'source_id' => (string) Str::uuid(), 'authorized' => true,
                'revision' => new Int64(1), 'expires_at' => new UTCDateTime((time() + 600) * 1000),
                'year_level' => 1, 'classification' => 'Incoming Freshman', 'canonical_student_id' => $studentId,
            ]);
        }

        return $refs;
    }

    private function setupAcademicCatalogue(string $programId): void
    {
        $authority = new Database($this->db->getManager(), 'studentity_synthetic_m1_authority');
        $authority->selectCollection('academic_catalogue')->insertOne([
            '_id' => $this->id,
            'programDepartments' => (object) [$programId => (string) Str::uuid()],
            'yearLevels' => [1, 2, 3, 4],
        ]);
    }

    private function signInAsStudent(string $studentId): string
    {
        $owner = $this->id;
        $this->id = $studentId;
        unset($this->defaultCookies['studentity_synthetic_m1']);
        app('auth')->forgetGuards();
        app('session')->forgetDrivers();
        try {
            [$cookie] = $this->signIn();

            return $cookie;
        } finally {
            $this->id = $owner;
        }
    }

    public static function operations(): array
    {
        return [['notice', 'before_commit'], ['notice', 'after_commit'], ['identity', 'before_commit'], ['identity', 'after_commit']];
    }

    public static function recoveryModes(): array
    {
        return [['before_commit'], ['after_commit'], ['stall_before_commit'], ['stall_after_commit'], ['stall_delivery_insert']];
    }

    public static function modes(): array
    {
        return [['before_commit'], ['after_commit']];
    }
}
