<?php

namespace Tests\Unit;

use App\Infrastructure\Verification\VerificationProcessRunner;
use PHPUnit\Framework\TestCase;

final class VerificationProcessRunnerTest extends TestCase
{
    public function test_actual_success_is_recorded(): void
    {
        $this->runChild('echo "OK";', 5, 0, false);
    }

    public function test_printed_success_cannot_hide_a_failed_exit(): void
    {
        $this->runChild('echo "OK (1 test)"; exit(7);', 5, 7, false);
    }

    public function test_timeout_is_identified_without_recording_sensitive_arguments(): void
    {
        $this->runChild('$private="PRIVATE-ARGUMENT-CANARY"; usleep(2000000);', 0.2, null, true);
    }

    private function runChild(string $code, float $timeout, ?int $exit, bool $timedOut): void
    {
        $root = dirname(__DIR__, 2);
        $dir = $root.'/storage/app/private/process-runner-tests/'.bin2hex(random_bytes(8));
        mkdir($dir, 0700, true);
        $log = $dir.'/child.log';
        $caught = null;
        try {
            ob_start();
            try {
                VerificationProcessRunner::run([PHP_BINARY, '-r', $code], $root, null, $timeout, $log);
            } catch (\Throwable $e) {
                $caught = $e;
            } finally {
                ob_end_clean();
            }
            self::assertFileExists($log.'.process.json', 'Runner must retain a redacted process outcome.');
            $record = json_decode(file_get_contents($log.'.process.json'), true, 16, JSON_THROW_ON_ERROR);
            self::assertSame($timedOut, $record['timedOut']);
            if ($exit !== null) {
                self::assertSame($exit, $record['exitCode']);
            }
            self::assertSame($exit === 0 && ! $timedOut, $record['successful']);
            self::assertSame($exit === 0 && ! $timedOut, $caught === null);
            self::assertStringNotContainsString('PRIVATE-ARGUMENT-CANARY', file_get_contents($log.'.process.json'));
        } finally {
            foreach (glob($dir.'/*') as $file) {
                unlink($file);
            }
            rmdir($dir);
        }
    }
}
