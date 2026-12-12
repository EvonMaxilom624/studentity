<?php

declare(strict_types=1);
use App\Infrastructure\SyntheticM1\SyntheticAuthChallengeService;
use App\Infrastructure\SyntheticM1\SyntheticAuthCrypto;
use App\Infrastructure\SyntheticM1\SyntheticIdentityRegistry;
use App\Infrastructure\SyntheticM1\SyntheticRecoveryService;
use App\Infrastructure\SyntheticM1\SyntheticStaffAccess;
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$input = json_decode(stream_get_contents(STDIN), true, 32, JSON_THROW_ON_ERROR);
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['synthetic_m1.notice_namespace' => $input['namespace'], 'synthetic_m1.authentication_key' => $input['key']]);
try {
    if (! app()->environment('testing') || config('synthetic_m1.enabled') !== true) {
        throw new RuntimeException('Worker refused.');
    }
    $access = app(SyntheticStaffAccess::class);
    $barrier = function () use ($input, $access): void {
        $collection = $access->db()->selectCollection('recovery_test_barriers');
        $collection->updateOne(['_id' => $input['barrier']], ['$inc' => ['ready' => 1]], ['upsert' => true]);
        $until = microtime(true) + 15;
        while (microtime(true) < $until) {
            if (($collection->findOne(['_id' => $input['barrier']])['ready'] ?? 0) >= 2) {
                return;
            }
            usleep(10000);
        }
        throw new RuntimeException('Worker deadline.');
    };
    $service = new SyntheticRecoveryService($access, app(SyntheticIdentityRegistry::class), app(SyntheticAuthCrypto::class), $barrier);
    if ($input['kind'] === 'decide') {
        $service->decide($input['actor'], $input['digest'], $input['case'], $input['data']);
    } elseif ($input['kind'] === 'reset') {
        (new SyntheticAuthChallengeService(app(SyntheticAuthCrypto::class), $barrier))->reset($input['token'], 'synthetic-reset-password');
    } elseif ($input['kind'] === 'confirm') {
        $service->confirmEmail($input['actor'], $input['digest'], $input['case'], $input['token']);
    } else {
        $service->complete($input['case'], $input['token'], 'synthetic-race-password');
    }
    echo json_encode(['status' => 200]);
} catch (HttpExceptionInterface $e) {
    echo json_encode(['status' => $e->getStatusCode()]);
} catch (Throwable $e) {
    echo json_encode(['status' => 500, 'type' => $e::class]);
}
