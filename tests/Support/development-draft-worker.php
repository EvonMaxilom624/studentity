<?php

use App\Infrastructure\Development\DevelopmentSchema;
use App\Infrastructure\Development\ReviewerDraftStore;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

// Exact local test fixture only; never connects to cloud or accepted M0 databases.
require dirname(__DIR__, 2).'/vendor/autoload.php';
$input = json_decode(stream_get_contents(STDIN), true, 16, JSON_THROW_ON_ERROR);
foreach (['accountId', 'requestId'] as $key) {
    if (! Str::isUuid($input[$key] ?? null)) {
        exit(2);
    }
}
foreach (['APP_ENV' => 'testing', 'STUDENTITY_DEVELOPMENT' => 'true', 'DEVELOPMENT_DATABASE' => 'studentity_development_test', 'MONGODB_URI' => 'mongodb://127.0.0.1:27017/?replicaSet=rs0', 'STUDENTITY_SYNTHETIC_M1' => 'false', 'STUDENTITY_STUDENT_DEMO' => 'false'] as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$db = app('db')->connection('development')->getDatabase();
DevelopmentSchema::assertReady($db);
$actor = $db->selectCollection('development_accounts')->findOne(['_id' => $input['accountId'], 'email' => $input['accountId'].'@reviewer.invalid', 'enabled' => true]);
if (! $actor) {
    exit(3);
}
$dir = storage_path('framework/testing/reviewer-draft-'.$input['accountId']);
if (! is_dir($dir)) {
    exit(4);
}
file_put_contents($dir.'/'.$input['requestId'].'.ready', 'ready');
$deadline = microtime(true) + 10;
while (! is_file($dir.'/go')) {
    if (microtime(true) > $deadline) {
        exit(5);
    }usleep(10000);
}
try {
    app(ReviewerDraftStore::class)->save($input['accountId'], 0, ['revision' => 0, 'requestId' => $input['requestId'], 'formVersion' => 'reviewer-draft-v1',
        'profile' => ['name' => 'Concurrent reviewer fixture', 'city' => '', 'about' => ''], 'questionnaire' => ['preference' => '', 'goal' => '', 'note' => '']]);
    echo '200';
} catch (HttpExceptionInterface $e) {
    echo $e->getStatusCode();
} catch (Throwable) {
    echo '503';
    exit(1);
}
