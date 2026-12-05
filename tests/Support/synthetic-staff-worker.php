<?php

declare(strict_types=1);

use App\Infrastructure\SyntheticM1\SyntheticAuthCrypto;
use App\Infrastructure\SyntheticM1\SyntheticCoordinatorService;
use App\Infrastructure\SyntheticM1\SyntheticMfaCrypto;
use App\Infrastructure\SyntheticM1\SyntheticMfaService;
use App\Infrastructure\SyntheticM1\SyntheticStaffAccess;
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$input = json_decode(stream_get_contents(STDIN), true, 32, JSON_THROW_ON_ERROR);
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['synthetic_m1.mfa_key' => $input['mfaKey'], 'synthetic_m1.authentication_key' => $input['authKey'], 'synthetic_m1.throttle_namespace' => $input['namespace'], 'synthetic_m1.notice_namespace' => $input['namespace']]);
try {
    if (! app()->environment('testing') || config('synthetic_m1.enabled') !== true) {
        throw new RuntimeException('Synthetic worker refused.');
    }
    $access = app(SyntheticStaffAccess::class);
    $barrier = function () use ($input, $access): void {
        $access->db()->selectCollection('staff_test_barriers')->updateOne(['_id' => $input['barrier']], ['$inc' => ['ready' => 1]], ['upsert' => true]);
        $deadline = microtime(true) + 15;
        while (microtime(true) < $deadline) {
            if (($access->db()->selectCollection('staff_test_barriers')->findOne(['_id' => $input['barrier']])['ready'] ?? 0) >= $input['workers']) {
                return;
            }
            usleep(10000);
        }
        throw new RuntimeException('Synthetic barrier deadline.');
    };
    if ($input['phase'] === 'before') {
        $barrier();
    }
    $mfa = new SyntheticMfaService($access, app(SyntheticMfaCrypto::class), $input['phase'] === 'after' ? $barrier : null);
    $staff = new SyntheticCoordinatorService($access, app(SyntheticAuthCrypto::class), $input['phase'] === 'after' ? $barrier : null);
    match ($input['kind']) {
        'confirm' => $mfa->confirm($input['user'], $input['digest'], $input['id'], $input['code'], fn () => bin2hex(random_bytes(32))),
        'verify' => $mfa->verify($input['user'], $input['digest'], $input['code'], fn () => bin2hex(random_bytes(32))),
        'accept' => $staff->accept($input['token'], 'synthetic-password-only'),
        'revoke' => $staff->revoke($input['user'], $input['digest'], $input['id'], ['decision' => 'revoke', 'reason' => 'Synthetic assignment ended']),
        default => throw new RuntimeException('Unknown synthetic operation.'),
    };
    echo json_encode(['status' => 200]);
} catch (HttpExceptionInterface $error) {
    echo json_encode(['status' => $error->getStatusCode()]);
} catch (Throwable $error) {
    echo json_encode(['status' => 500, 'errorType' => $error::class]);
}
