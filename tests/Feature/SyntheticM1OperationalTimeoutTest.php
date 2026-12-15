<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Security\SecurityStateAuthority;
use App\Infrastructure\SyntheticM1\SyntheticAuthCrypto;
use App\Infrastructure\SyntheticM1\SyntheticAuthority;
use App\Infrastructure\SyntheticM1\SyntheticRecoveryCompletionReceipts;
use Illuminate\Support\Str;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Client;
use MongoDB\Database;
use MongoDB\Driver\Exception\ConnectionTimeoutException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Support\SyntheticM1TestCase;

final class SyntheticM1OperationalTimeoutTest extends SyntheticM1TestCase
{
    #[DataProvider('boundaries')]
    public function test_real_timeout_is_bounded_and_recovery_does_not_revive_revoked_authority(string $mode): void
    {
        config(['synthetic_m1.authentication_key' => 'base64:'.base64_encode(random_bytes(32))]);
        [$cookie] = $this->signIn();
        $digest = hash('sha256', $cookie);
        $authority = new Database($this->db->getManager(), 'studentity_synthetic_m1_authority');
        $mail = (string) Str::uuid();
        $secret = 'SYNTHETIC-DELIVERY-CANARY-'.$this->id;
        $cipher = app(SyntheticAuthCrypto::class)->cipher();
        $ciphertext = $cipher->seal(json_encode(['recipient' => $this->id.'@example.invalid', 'secret' => $secret], JSON_THROW_ON_ERROR), 'synthetic.recovery.mail.v1:'.$mail);
        $authority->selectCollection('recovery_mailbox_v1')->insertOne(['_id' => $mail, 'case_id' => $this->id, 'created_at' => new UTCDateTime, 'ciphertext' => $ciphertext]);
        $directory = storage_path('app/private/network-fault-tests/'.$this->id);
        mkdir($directory, 0700, true);
        $control = $directory.'/enabled';
        file_put_contents($control, '1');
        $proxy = new Process([PHP_BINARY, base_path('tests/Support/synthetic-network-proxy.php')], base_path(), ['APP_ENV' => 'testing', 'STUDENTITY_SYNTHETIC_M1' => 'true']);
        $proxy->setInput(json_encode(['id' => $this->id, 'control' => $control, 'mode' => $mode,
            'business' => ['digest' => $digest, 'notices' => [(string) Str::uuid(), (string) Str::uuid()]]], JSON_THROW_ON_ERROR));
        $proxy->setTimeout(45);
        $connection = app('db')->connection('mongodb');
        $original = $connection->getDatabase();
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
                'appname' => 'StudentitySyntheticFault:'.$this->id, 'serverSelectionTimeoutMS' => 500,
                'connectTimeoutMS' => 250, 'socketTimeoutMS' => 250, 'heartbeatFrequencyMS' => 500, 'retryReads' => false, 'retryWrites' => false,
            ]);
            $db = $client->selectDatabase('studentity_synthetic_m1_security');
            $remote = $client->selectDatabase('studentity_synthetic_m1_authority');
            $readMailbox = fn () => $remote->selectCollection('recovery_mailbox_v1')->findOne(['case_id' => $this->id]);
            $evidence = fn () => (new SyntheticAuthority($remote))->evidence($this->id, $digest);
            $connection->setDatabase($db);
            $action = match ($mode) {
                'stall_authority_read' => $evidence,
                'stall_delivery_read' => $readMailbox,
                'stall_receipt_read' => fn () => app(SyntheticRecoveryCompletionReceipts::class)->reconcile('lost_email', $this->id, str_repeat('a', 64), 'synthetic-password-only'),
                default => fn () => $db->selectCollection('users')->findOne(['_id' => $this->id]),
            };
            $started = microtime(true);
            $error = null;
            try {
                $action();
            } catch (ConnectionTimeoutException $e) {
                $error = $e;
            }
            $elapsed = microtime(true) - $started;
            self::assertNotNull($error, 'A real driver timeout is required, not an immediate dropped socket.');
            self::assertGreaterThanOrEqual(0.15, $elapsed);
            self::assertLessThan(8.0, $elapsed);
            self::assertFalse($error->hasErrorLabel('UnknownTransactionCommitResult'), 'Read/selection timeouts cannot establish a commit outcome.');
            $connection->setDatabase($original);
            // A stalled authority or delivery namespace must not stall this client's application reads.
            if ($mode !== 'stall_handshake') {
                self::assertSame($this->id, $db->selectCollection('users')->findOne(['_id' => $this->id])['_id']);
                if ($mode === 'stall_delivery_read') {
                    self::assertFalse($evidence()->revoked);
                } else {
                    self::assertSame($ciphertext->getData(), $readMailbox()['ciphertext']->getData());
                }
            }
            if ($mode === 'stall_authority_read') {
                $this->app->instance(SecurityStateAuthority::class, new SyntheticAuthority($remote));
                $r = $this->getJson('/api/v1/me')->assertStatus(503)->assertJsonMissingPath('user');
                self::assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
                self::assertSame([], $r->headers->getCookies());
                self::assertStringNotContainsString($this->id.'@example.invalid', $r->getContent());
            }
            // Revoke during the outage through the unaffected direct authority channel.
            (new SyntheticAuthority($authority))->revoke($this->id, $digest);
            file_put_contents($control, '0');
            $recovered = null;
            // Single-threaded SDAM has a five-second failed-handshake cooldown.
            // Observe recovery beyond that cooldown; per-call 250/500ms I/O bounds,
            // genuine timeout evidence and current-revocation assertions are unchanged.
            $until = microtime(true) + ($mode === 'stall_handshake' ? 8 : 5);
            do {
                try {
                    $recovered = $db->selectCollection('users')->findOne(['_id' => $this->id]);
                    break;
                } catch (ConnectionTimeoutException) {
                    usleep(50000); // Bounded read-only polling through driver heartbeat cooldown.
                }
            } while (microtime(true) < $until);
            self::assertNotNull($recovered, 'Transport must recover within the bounded read-only poll.');
            self::assertSame($this->id, $recovered['_id']);
            self::assertTrue($evidence()->revoked, 'A revocation made during the outage survives recovery.');
            self::assertNull($remote->selectCollection('recovery_completion_receipts_v1')->findOne(['case_id' => $this->id]));
            $row = $readMailbox();
            self::assertSame($secret, json_decode($cipher->open($row['ciphertext'], $cipher->keyId, 'synthetic.recovery.mail.v1:'.$mail), true)['secret']);
            self::assertSame(1, $authority->selectCollection('recovery_mailbox_v1')->countDocuments(['case_id' => $this->id]));
            self::assertTrue($evidence()->revoked, 'Repeated recovery reads cannot revive revoked authority.');
            if ($mode === 'stall_authority_read') {
                $this->getJson('/api/v1/me')->assertUnauthorized();
            }
            $events = $proxy->getOutput();
            self::assertStringContainsString('"fault":"'.$mode.'"', $events);
            self::assertStringNotContainsString('"guardFailure"', $events);
            self::assertStringNotContainsString($secret, $events);
            self::assertStringNotContainsString($this->id.'@example.invalid', $events);
        } finally {
            $connection->setDatabase($original);
            if ($proxy->isRunning()) {
                $proxy->stop(0);
            }
            $authority->selectCollection('recovery_mailbox_v1')->deleteOne(['_id' => $mail, 'case_id' => $this->id]);
            if (is_file($control)) {
                unlink($control);
            }
            rmdir($directory);
        }
    }

    public static function boundaries(): array
    {
        return [['stall_handshake'], ['stall_authority_read'], ['stall_delivery_read'], ['stall_receipt_read']];
    }
}
