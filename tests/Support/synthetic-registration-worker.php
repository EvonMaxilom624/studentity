<?php

declare(strict_types=1);
use App\Domain\Identifiers\SystemIdIssuer;
use App\Infrastructure\SyntheticM1\SyntheticRegistrationCrypto;
use App\Infrastructure\SyntheticM1\SyntheticRegistrationService;
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$input = json_decode(stream_get_contents(STDIN), true, 32, JSON_THROW_ON_ERROR);
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['synthetic_m1.registration_key' => $input['key'], 'synthetic_m1.notice_namespace' => $input['namespace']]);
try {
    if (! app()->environment('testing') || config('synthetic_m1.enabled') !== true) {
        throw new RuntimeException('Synthetic worker refused.');
    }
    $db = app('db')->connection('mongodb')->getDatabase();
    $barrier = function () use ($db, $input): void {
        $db->selectCollection('registration_test_barriers')->updateOne(['_id' => $input['barrier']], ['$inc' => ['ready' => 1]], ['upsert' => true]);
        $until = microtime(true) + 10;
        while (microtime(true) < $until) {
            if (($db->selectCollection('registration_test_barriers')->findOne(['_id' => $input['barrier']])['ready'] ?? 0) >= 2) {
                return;
            }
            usleep(10000);
        }
        throw new RuntimeException('Synthetic barrier deadline.');
    };
    $service = new SyntheticRegistrationService(app(SyntheticRegistrationCrypto::class), app(SystemIdIssuer::class), $barrier);
    $result = $service->verify($input['challengeId'], $input['oneTimeCode']);
    echo json_encode(['status' => 200, 'id' => $result['id'], 'systemId' => $result['systemId']], JSON_THROW_ON_ERROR);
} catch (HttpExceptionInterface $error) {
    echo json_encode(['status' => $error->getStatusCode()]);
} catch (Throwable $error) {
    echo json_encode(['status' => 500, 'errorType' => $error::class]);
}
