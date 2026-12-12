<?php

declare(strict_types=1);

use App\Infrastructure\SyntheticM1\SyntheticDuplicateService;
use App\Infrastructure\SyntheticM1\SyntheticIdentityRegistry;
use App\Infrastructure\SyntheticM1\SyntheticIdentityService;
use App\Infrastructure\SyntheticM1\SyntheticStaffAccess;
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$input = json_decode(stream_get_contents(STDIN), true, 32, JSON_THROW_ON_ERROR);
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['synthetic_m1.throttle_namespace' => $input['namespace'], 'synthetic_m1.notice_namespace' => $input['namespace']]);
try {
    if (! app()->environment('testing') || config('synthetic_m1.enabled') !== true) {
        throw new RuntimeException('Synthetic worker refused.');
    }
    $access = app(SyntheticStaffAccess::class);
    $registry = app(SyntheticIdentityRegistry::class);
    $barrier = function () use ($input, $access): void {
        $access->db()->selectCollection('identity_test_barriers')->updateOne(['_id' => $input['barrier']], ['$inc' => ['ready' => 1]], ['upsert' => true]);
        $until = microtime(true) + 15;
        while (microtime(true) < $until) {
            if (($access->db()->selectCollection('identity_test_barriers')->findOne(['_id' => $input['barrier']])['ready'] ?? 0) >= 2) {
                return;
            }usleep(10000);
        }throw new RuntimeException('Synthetic barrier deadline.');
    };
    if ($input['kind'] === 'verify') {
        $result = (new SyntheticIdentityService($access, $registry, $barrier))->decide($input['actor'], $input['digest'], $input['student'], $input['data']);
    } else {
        $result = (new SyntheticDuplicateService($access, $registry, $barrier))->decide($input['actor'], $input['digest'], $input['case'], $input['data'], $input['token']);
    }
    echo json_encode(['status' => 200, 'decision' => $result['decision'] ?? 'accepted', 'caseId' => $result['caseId'] ?? null]);
} catch (HttpExceptionInterface $error) {
    echo json_encode(['status' => $error->getStatusCode()]);
} catch (Throwable $error) {
    echo json_encode(['status' => 500, 'errorType' => $error::class]);
}
