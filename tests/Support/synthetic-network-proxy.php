<?php

declare(strict_types=1);
use MongoDB\BSON\Document;

require dirname(__DIR__, 2).'/vendor/autoload.php';
require __DIR__.'/synthetic-network-guard.php';
$input = json_decode(stream_get_contents(STDIN), true, 8, JSON_THROW_ON_ERROR);
$root = dirname(__DIR__, 2);
if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'testing' || getenv('STUDENTITY_SYNTHETIC_M1') !== 'true'
 || ! preg_match('/\A[a-f0-9-]{36}\z/D', $input['id'] ?? '') || ! in_array($input['mode'] ?? null, ['before_insert', 'before_commit', 'after_commit', 'stall_handshake', 'stall_authority_read', 'stall_delivery_read', 'stall_receipt_read', 'stall_delivery_insert', 'stall_before_commit', 'stall_after_commit'], true)) {
    exit(2);
}
$business = $input['business'] ?? [];
if ($business !== [] && (! preg_match('/\A[a-f0-9]{64}\z/D', $business['digest'] ?? '') || count($business['notices'] ?? []) !== 2)) {
    exit(2);
}
$expected = $root.'/storage/app/private/network-fault-tests/'.$input['id'].'/enabled';
if (! is_file($expected) || realpath($expected) !== realpath($input['control'] ?? '')) {
    exit(2);
}
$listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if (! $listener) {
    exit(2);
}
stream_set_blocking($listener, false);
$port = (int) substr(strrchr(stream_socket_get_name($listener, false), ':'), 1);
echo json_encode(['port' => $port])."\n";
flush();
$pairs = [];
$faults = 0;
$commitNumber = 0;
$passCommit = $input['passCommit'] ?? null;
if ($passCommit !== null && $passCommit !== 3) {
    exit(2);
}
$budget = $input['faultBudget'] ?? null;
if ($budget !== null && (! is_int($budget) || $budget < 0 || $budget > 4)) {
    exit(2);
}
$until = microtime(true) + 40;
$close = function (int $id) use (&$pairs): void {
    if (! isset($pairs[$id])) {
        return;
    }
    foreach (['client', 'server'] as $key) {
        if (is_resource($pairs[$id][$key])) {
            fclose($pairs[$id][$key]);
        }
    }
    unset($pairs[$id]);
};
$decode = function (string $frame): array {
    $op = unpack('V', substr($frame, 12, 4))[1];
    if ($op === 2013) {
        if (ord($frame[20]) !== 0) {
            throw new RuntimeException('Unsupported message.');
        }
        $offset = 21;
    } elseif ($op === 2004) {
        $end = strpos($frame, "\0", 20);
        if ($end === false) {
            throw new RuntimeException('Invalid query.');
        }
        $offset = $end + 9;
    } elseif ($op === 1) {
        $offset = 36;
    } else {
        throw new RuntimeException('Unsupported opcode.');
    }
    $length = unpack('V', substr($frame, $offset, 4))[1];

    return Document::fromBSON(substr($frame, $offset, $length))->toPHP(['root' => 'array', 'document' => 'array', 'array' => 'array']);
};
$write = function ($socket, string $frame): void {
    stream_set_blocking($socket, true);
    stream_set_timeout($socket, 1);
    $written = 0;
    while ($written < strlen($frame)) {
        $n = fwrite($socket, substr($frame, $written));
        if (! $n) {
            throw new RuntimeException('Write interrupted.');
        }
        $written += $n;
    }
    stream_set_blocking($socket, false);
};
try {
    while (microtime(true) < $until) {
        // Keep stalled sockets open without blocking unrelated guarded connections.
        foreach (array_keys($pairs) as $id) {
            if (isset($pairs[$id]['heldUntil']) && microtime(true) >= $pairs[$id]['heldUntil']) {
                $close($id);
            }
        }
        $read = [$listener];
        foreach ($pairs as $pair) {
            if (isset($pair['heldUntil'])) {
                continue;
            }
            $read[] = $pair['client'];
            $read[] = $pair['server'];
        }
        $w = null;
        $e = null;
        if (! stream_select($read, $w, $e, 0, 100000)) {
            continue;
        }
        foreach ($read as $socket) {
            if ($socket === $listener) {
                $client = stream_socket_accept($listener, 0);
                if (! $client) {
                    continue;
                }
                if (count($pairs) >= 8) {
                    fclose($client);

                    continue;
                }
                // Fixed shared-rs0 upstream; never forward to a supplied host/port.
                $server = stream_socket_client('tcp://127.0.0.1:27017', $errno, $error, 1);
                if (! $server) {
                    fclose($client);

                    continue;
                }
                stream_set_blocking($client, false);
                stream_set_blocking($server, false);
                $pairs[(int) $client] = ['client' => $client, 'server' => $server, 'cb' => '', 'sb' => '', 'identified' => false, 'commit' => false];

                continue;
            }
            foreach (array_keys($pairs) as $id) {
                if (! isset($pairs[$id])) {
                    continue;
                }
                $pair = &$pairs[$id];
                if ($socket !== $pair['client'] && $socket !== $pair['server']) {
                    unset($pair);

                    continue;
                }
                $fromClient = $socket === $pair['client'];
                $key = $fromClient ? 'cb' : 'sb';
                $data = fread($socket, 65536);
                if ($data === '' && feof($socket)) {
                    unset($pair);
                    $close($id);
                    break;
                }
                if ($data === false) {
                    unset($pair);
                    $close($id);
                    break;
                }
                $pair[$key] .= $data;
                while (isset($pairs[$id]) && strlen($pair[$key]) >= 4) {
                    $length = unpack('V', substr($pair[$key], 0, 4))[1];
                    if ($length < 16 || $length > 1048576) {
                        throw new RuntimeException('Packet refused.');
                    }
                    if (strlen($pair[$key]) < $length) {
                        break;
                    }
                    $frame = substr($pair[$key], 0, $length);
                    $pair[$key] = substr($pair[$key], $length);
                    $enabled = trim((string) file_get_contents($expected)) === '1' && ($budget === null || $faults < $budget);
                    if ($fromClient) {
                        $doc = syntheticNetworkRequest($frame, $input['id'], $business);
                        $db = $doc['$db'] ?? 'admin';
                        if (! $pair['identified']) {
                            if (($doc['client']['application']['name'] ?? null) !== 'StudentitySyntheticFault:'.$input['id']) {
                                throw new RuntimeException('Client refused.');
                            }
                            $pair['identified'] = true;
                        }
                        if ($enabled && syntheticNetworkStallTarget($input['mode'], $doc)) {
                            $faults++;
                            $pair['heldUntil'] = microtime(true) + 2.0;
                            echo json_encode(['fault' => $input['mode']])."\n";
                            flush();
                            break; // Request not forwarded; no delayed mutation is ever replayed.
                        }
                        $commit = isset($doc['commitTransaction']);
                        $insert = isset($doc['insert']);
                        if ($commit) {
                            $commitNumber++;
                        }
                        $pair['passCommit'] = $commit && $passCommit === $commitNumber;
                        if ($enabled && (($input['mode'] === 'before_insert' && $insert) || ($input['mode'] === 'before_commit' && $commit && ! $pair['passCommit']))) {
                            $faults++;
                            echo json_encode(['fault' => $input['mode']])."\n";
                            flush();
                            unset($pair);
                            $close($id);
                            break;
                        }
                        $pair['commit'] = $commit;
                        $write($pair['server'], $frame);
                    } else {
                        if ($enabled && in_array($input['mode'], ['after_commit', 'stall_after_commit'], true) && $pair['commit'] && ! $pair['passCommit']) {
                            $reply = $decode($frame);
                            if (($reply['ok'] ?? 0) != 1) {
                                throw new RuntimeException('Commit did not succeed.');
                            }
                            $faults++;
                            if ($input['mode'] === 'stall_after_commit') {
                                $pair['heldUntil'] = microtime(true) + 2.0;
                                echo json_encode(['fault' => 'stall_after_commit'])."\n";
                                flush();
                                break; // Success reached upstream; hold its reply beyond socket timeout.
                            }
                            echo json_encode(['fault' => 'committed_reply_dropped'])."\n";
                            flush();
                            unset($pair);
                            $close($id);
                            break;
                        }
                        $write($pair['client'], $frame);
                    }
                }
                unset($pair);
                break;
            }
        }
    }
} catch (Throwable $error) {
    echo json_encode(['guardFailure' => $error::class])."\n";
    flush();
} finally {
    foreach (array_keys($pairs) as $id) {
        $close($id);
    }
    fclose($listener);
}
