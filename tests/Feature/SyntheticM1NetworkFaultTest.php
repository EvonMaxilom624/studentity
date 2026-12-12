<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Str;
use MongoDB\BSON\Document;
use MongoDB\Client;
use MongoDB\Driver\Exception\Exception;
use MongoDB\Driver\ReadConcern;
use MongoDB\Driver\WriteConcern;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Support\SyntheticM1TestCase;

final class SyntheticM1NetworkFaultTest extends SyntheticM1TestCase
{
    #[DataProvider('modes')]
    public function test_real_network_fault_has_bounded_observable_outcome(string $mode): void
    {
        $id = (string) Str::uuid();
        $directory = storage_path('app/private/network-fault-tests/'.$id);
        mkdir($directory, 0700, true);
        $control = $directory.'/enabled';
        file_put_contents($control, '1');
        $collection = $this->db->selectCollection('network_fault_probes');
        $collection->insertOne(['_id' => $id.':seed', 'synthetic' => true]);
        $proxy = new Process([PHP_BINARY, base_path('tests/Support/synthetic-network-proxy.php')], base_path(), ['APP_ENV' => 'testing', 'STUDENTITY_SYNTHETIC_M1' => 'true']);
        $proxy->setInput(json_encode(['id' => $id, 'control' => $control, 'mode' => $mode], JSON_THROW_ON_ERROR));
        $proxy->setTimeout(45);
        $session = null;
        try {
            $hello = iterator_to_array($this->db->command(['hello' => 1]), false)[0];
            self::assertSame('rs0', $hello['setName']);
            self::assertTrue($hello['isWritablePrimary']);
            $proxy->start();
            $ready = null;
            $until = microtime(true) + 8;
            while (microtime(true) < $until && $proxy->isRunning()) {
                $first = explode("\n", trim($proxy->getOutput()))[0] ?? '';
                $ready = json_decode($first, true);
                if (isset($ready['port'])) {
                    break;
                }
                usleep(10000);
            }
            self::assertIsArray($ready);
            self::assertArrayHasKey('port', $ready);
            $client = new Client('mongodb://127.0.0.1:'.$ready['port'].'/?directConnection=true&replicaSet=rs0', [
                'appname' => 'StudentitySyntheticFault:'.$id, 'serverSelectionTimeoutMS' => 1500, 'connectTimeoutMS' => 1000, 'socketTimeoutMS' => 1500,
                'retryWrites' => false, 'retryReads' => false,
            ]);
            $db = $client->selectDatabase('studentity_synthetic_m1_security');
            try {
                $session = $client->getManager()->startSession();
            } catch (\Throwable $e) {
                self::fail($proxy->getOutput());
            }
            $session->startTransaction(['readConcern' => new ReadConcern('snapshot'), 'writeConcern' => new WriteConcern('majority', 1500)]);
            $error = null;
            $callbacks = 0;
            try {
                $callbacks++;
                $db->selectCollection('network_fault_probes')->insertOne(['_id' => $id, 'synthetic' => true], ['session' => $session]);
                $db->selectCollection('network_fault_probes')->insertOne(['_id' => $id.':audit', 'synthetic' => true], ['session' => $session]);
                $session->commitTransaction();
            } catch (Exception $e) {
                $error = $e;
            }
            self::assertNotNull($error, 'Network injection must produce a real driver error');
            $observed = $collection->countDocuments(['_id' => ['$in' => [$id, $id.':audit']]]);
            if ($mode === 'before_insert') {
                self::assertSame(0, $observed);
            } else {
                self::assertTrue($error->hasErrorLabel('UnknownTransactionCommitResult'));
                self::assertSame($mode === 'after_commit' ? 2 : 0, $observed);
                file_put_contents($control, '0');
                $session->commitTransaction();
                self::assertSame(2, $collection->countDocuments(['_id' => ['$in' => [$id, $id.':audit']]]));
                self::assertSame(1, $callbacks, 'Retry commit only, never replay the mutation callback');
            }
            $events = $proxy->getOutput();
            self::assertStringNotContainsString('"guardFailure"', $events);
            self::assertStringContainsString('"fault"', $events);
            self::assertStringNotContainsString('password', $events);
            $evidence = storage_path('app/private/network-fault-evidence');
            if (! is_dir($evidence)) {
                mkdir($evidence, 0700, true);
            }
            file_put_contents($evidence.'/'.$id.'.json', json_encode([
                'mode' => $mode, 'driverError' => $error::class,
                'unknownCommit' => $error->hasErrorLabel('UnknownTransactionCommitResult'),
                'rowsBeforeRecovery' => $observed,
                'rowsAfterRecovery' => $collection->countDocuments(['_id' => ['$in' => [$id, $id.':audit']]]),
                'mutationCallbacks' => $callbacks,
                'scope' => 'single loopback test client, synthetic probe collection; no server failpoints',
            ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        } finally {
            if ($session) {
                try {
                    if ($session->isInTransaction()) {
                        $session->abortTransaction();
                    }
                } catch (\Throwable) {
                }
                $session->endSession();
            }
            if ($proxy->isRunning()) {
                $proxy->stop(0);
            }
            $collection->deleteMany(['_id' => ['$in' => [$id, $id.':audit', $id.':seed']]]);
            if (is_file($control)) {
                unlink($control);
            }
            rmdir($directory);
        }
    }

    public function test_wire_guard_validates_actual_commands_namespaces_and_sequence_documents(): void
    {
        require_once base_path('tests/Support/synthetic-network-guard.php');
        $id = (string) Str::uuid();
        $bson = static fn (array $doc): string => (string) Document::fromPHP($doc);
        $frame = static fn (string $body, int $opcode): string => pack('V4', strlen($body) + 16, 1, 0, $opcode).$body;
        $message = static fn (array $doc, string $extra = ''): string => $frame(pack('V', 0)."\0".$bson($doc).$extra, 2013);
        $sequence = static function (array $document) use ($bson): string {
            $payload = "documents\0".$bson($document);

            return "\1".pack('V', strlen($payload) + 4).$payload;
        };
        $insert = ['insert' => 'network_fault_probes', '$db' => 'studentity_synthetic_m1_security'];
        $owned = ['_id' => $id, 'synthetic' => true];
        self::assertSame([$owned], syntheticNetworkRequest($message($insert, $sequence($owned)), $id)['documents']);
        $rejected = [
            $message(['find' => 'network_fault_probes', 'ping' => 1, '$db' => 'admin']),
            $message($insert, $sequence(['_id' => $id.':unowned', 'synthetic' => true])),
            $message($insert + ['documents' => [$owned]], $sequence($owned)),
            $frame(pack('V', 0)."other.\$cmd\0".pack('V2', 0, 1).$bson(['hello' => 1]), 2004),
        ];
        foreach ($rejected as $packet) {
            $error = null;
            try {
                syntheticNetworkRequest($packet, $id);
            } catch (\RuntimeException $e) {
                $error = $e;
            }
            self::assertNotNull($error, 'Unsafe wire command must be rejected before any forwarding');
        }
    }

    public static function modes(): array
    {
        return [['before_insert'], ['before_commit'], ['after_commit']];
    }
}
