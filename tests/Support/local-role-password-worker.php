<?php

use App\Infrastructure\SyntheticM1\LocalRoleAccountService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
if (getenv('APP_ENV') !== 'testing' || ! Str::isUuid($input['scope'] ?? '')) {
    exit(2);
}
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['synthetic_m1.local_accounts' => true, 'synthetic_m1.local_account_namespace' => $input['scope']]);
$directory = storage_path('app/private/local-role-race-'.$input['scope']);
if (! is_dir($directory) || is_link($directory) || ! in_array($input['index'] ?? null, [0, 1], true)) {
    exit(2);
}
$ready = $directory.'/ready'.$input['index'];
$gate = $directory.'/go';
$handle = fopen($ready, 'x');
if (! $handle) {
    exit(2);
}
fwrite($handle, 'ready');
fclose($handle);
$deadline = microtime(true) + 15;
while (! is_file($gate)) {
    if (microtime(true) > $deadline) {
        exit(3);
    }
    usleep(20000);
}
try {
    app(LocalRoleAccountService::class)->finish($input['alias'], $input['temporary'], $input['password']);
    echo '200';
} catch (HttpExceptionInterface $error) {
    echo $error->getStatusCode();
} catch (Throwable) {
    echo '503';
}
