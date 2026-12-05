<?php

declare(strict_types=1);

use App\Infrastructure\SyntheticM1\SyntheticAuthChallengeService;
use App\Infrastructure\SyntheticM1\SyntheticAuthCrypto;
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$input = json_decode(stream_get_contents(STDIN), true, 32, JSON_THROW_ON_ERROR);
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['synthetic_m1.authentication_key' => $input['key'], 'synthetic_m1.throttle_namespace' => $input['namespace']]);
try {
    if (! app()->environment('testing') || config('synthetic_m1.enabled') !== true) {
        throw new RuntimeException('Synthetic worker refused.');
    }
    $db = app('db')->connection('mongodb')->getDatabase();
    $barrier = function () use ($db, $input): void {
        $db->selectCollection('auth_test_barriers')->updateOne(['_id' => $input['barrier']], ['$inc' => ['ready' => 1]], ['upsert' => true]);
        $until = microtime(true) + 15;
        while (microtime(true) < $until) {
            if (($db->selectCollection('auth_test_barriers')->findOne(['_id' => $input['barrier']])['ready'] ?? 0) >= $input['workers']) {
                return;
            }
            usleep(10000);
        }
        throw new RuntimeException('Synthetic barrier deadline.');
    };
    if ($input['phase'] === 'before') {
        $barrier();
    }
    $service = new SyntheticAuthChallengeService(app(SyntheticAuthCrypto::class), $input['phase'] === 'after' ? $barrier : null);
    if ($input['kind'] === 'login') {
        $service->login($input['challengeId'], $input['secret'], fn () => bin2hex(random_bytes(32)));
    } else {
        $service->reset($input['secret'], 'worker-synthetic-password-only');
    }
    echo json_encode(['status' => 200]);
} catch (HttpExceptionInterface $error) {
    echo json_encode(['status' => $error->getStatusCode()]);
} catch (Throwable $error) {
    echo json_encode(['status' => 500, 'errorType' => $error::class]);
}
