<?php

declare(strict_types=1);

namespace App\Infrastructure\Verification;

use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/** Preserve real process outcomes; printed test output is never an exit policy. */
final class VerificationProcessRunner
{
    public static function run(array $command, string $root, ?array $environment, float $timeout, string $log): void
    {
        $process = new Process($command, $root, $environment);
        $process->setTimeout($timeout);
        $started = microtime(true);
        $failure = null;
        try {
            $process->run(static function ($type, $chunk) use ($log): void {
                file_put_contents($log, $chunk, FILE_APPEND | LOCK_EX);
                echo $chunk;
            });
        } catch (\Throwable $error) {
            $failure = $error;
            if ($process->isRunning()) {
                $process->stop(0);
            }
            throw $error;
        } finally {
            // Never serialize argv, environment, exception messages or private endpoints.
            file_put_contents($log.'.process.json', json_encode([
                'exitCode' => $process->getExitCode(),
                'successful' => $failure === null && $process->isSuccessful(),
                'timedOut' => $failure instanceof ProcessTimedOutException,
                'exception' => $failure === null ? null : $failure::class,
                'seconds' => round(microtime(true) - $started, 3),
            ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), LOCK_EX);
        }
        if (! $process->isSuccessful()) {
            throw new \RuntimeException('Verification process failed; inspect retained exit evidence.');
        }
    }
}
