<?php

declare(strict_types=1);

use App\Domain\Security\SecurityStateUnavailable;
use App\Infrastructure\SyntheticM1\SyntheticRecoveryCompletionReceipts;
use App\Infrastructure\SyntheticM1\SyntheticStaffAccess;
use Illuminate\Contracts\Console\Kernel;
use MongoDB\BSON\UTCDateTime;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$input = json_decode(stream_get_contents(STDIN), true, 16, JSON_THROW_ON_ERROR);
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
try {
    if (! app()->environment('testing') || config('synthetic_m1.enabled') !== true) {
        throw new RuntimeException('Worker refused.');
    }
    config(['synthetic_m1.authentication_key' => $input['authKey'], 'synthetic_m1.mfa_key' => $input['mfaKey']]);
    $access = ! empty($input['future']) ? new SyntheticStaffAccess(fn () => new UTCDateTime((time() + 3600) * 1000)) : new SyntheticStaffAccess;
    $result = (new SyntheticRecoveryCompletionReceipts($access))->reconcile($input['operation'], $input['case'], $input['token'], $input['command']);
    echo json_encode(['status' => $result['outcome'] === 'committed' ? 200 : 503] + $result, JSON_THROW_ON_ERROR);
} catch (HttpExceptionInterface $e) {
    echo json_encode(['status' => $e->getStatusCode()]);
} catch (SecurityStateUnavailable) {
    echo json_encode(['status' => 503]);
} catch (Throwable $e) {
    echo json_encode(['status' => 500, 'type' => $e::class]);
}
