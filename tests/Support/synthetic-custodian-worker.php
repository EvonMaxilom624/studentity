<?php

declare(strict_types=1);
use App\Infrastructure\SyntheticM1\SyntheticMfaCrypto;
use App\Infrastructure\SyntheticM1\SyntheticPrivilegedRecoveryService;
use App\Infrastructure\SyntheticM1\SyntheticStaffAccess;
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$input = json_decode(stream_get_contents(STDIN), true, 32, JSON_THROW_ON_ERROR);
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['synthetic_m1.mfa_key' => $input['key']]);
try {
    if (! app()->environment('testing') || config('synthetic_m1.enabled') !== true) {
        throw new RuntimeException('Worker refused.');
    }
    $access = app(SyntheticStaffAccess::class);
    $barrier = function () use ($access, $input): void {
        $db = $access->db()->selectCollection('custodian_test_barriers');
        $db->updateOne(['_id' => $input['barrier']], ['$inc' => ['ready' => 1]], ['upsert' => true]);
        $until = microtime(true) + 15;
        while (microtime(true) < $until) {
            if (($db->findOne(['_id' => $input['barrier']])['ready'] ?? 0) >= 2) {
                return;
            }usleep(10000);
        }
        throw new RuntimeException('Worker deadline.');
    };
    $service = new SyntheticPrivilegedRecoveryService($access, app(SyntheticMfaCrypto::class), $barrier);
    match ($input['kind']) {
        'approve' => $service->approve($input['case'], $input['data'], $input['proof']),
        'begin' => $service->begin($input['case'], $input['proof'], 'synthetic-race-password'),
        'complete' => $service->complete($input['case'], $input['proof'], $input['code']),
    };
    echo json_encode(['status' => 200]);
} catch (HttpExceptionInterface $e) {
    echo json_encode(['status' => $e->getStatusCode()]);
} catch (Throwable $e) {
    echo json_encode(['status' => 500, 'type' => $e::class]);
}
