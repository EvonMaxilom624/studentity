<?php

declare(strict_types=1);

namespace Tests\Feature;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

/**
 * M1-T024 — Secret / credential leakage scan (NFR-SEC-011), BOUNDED scope.
 *
 * Per docs/handoffs/handout_codex.md L1110/L1128-1130, this row is a bounded
 * redacted source/artifact scan: it checks the maintained source tree, the
 * pinned composer lockfile and the Vite build manifest for plaintext
 * credentials and key material, and writes only redacted evidence (pattern id
 * + relative file, never the matched text). It is NOT a full release or
 * production secret-management scan (no gitleaks over Git history, no
 * enumeration/timing) — those remain a separate owner checkpoint per
 * fnd01_ci_acceptance_packet_v1.md. Do not widen this test into that claim.
 */
final class M1T024SourceSecretScanTest extends TestCase
{
    /** Bounded source directories walked for PHP source. */
    private const SOURCE_DIRS = ['app', 'config', 'routes', 'database', 'bootstrap'];

    /** Pinned artifact files scanned as-is. */
    private const ARTIFACT_FILES = ['composer.lock', 'public/build/manifest.json'];

    /**
     * Deterministic plaintext-secret patterns. Each maps an id to a
     * case-sensitive regex over raw file bytes. Only *verified* hits fail the
     * test; the redacted evidence records which id matched where, nothing else.
     */
    private const PATTERNS = [
        'pem-private-key' => '~-----BEGIN [A-Z ]*PRIVATE KEY-----~',
        'aws-access-key-id' => '~\bAKIA[0-9A-Z]{16}\b~',
        'aws-secret-access-key' => '~\baws_secret_access_key["\']?\s*[:=]\s*["\'][0-9A-Za-z/+=]{40}["\']~i',
        'embedded-connection-credentials' => '~\b(mongodb(\+srv)?|mysql|redis|postgres)(\+srv)?://[^:/ @]+:[^@ ]+@~',
        'jwt-bearer' => '~\beyJ[A-Za-z0-9_-]{20,}\.[A-Za-z0-9_-]{20,}\b~',
        'slack-token' => '~\bxox[baprs]-[0-9A-Za-z-]{10,}\b~',
    ];

    public function test_no_plaintext_secrets_in_bounded_source_or_artifacts(): void
    {
        $files = $this->boundedSourceAndArtifactFiles();
        self::assertNotEmpty($files, 'bounded scan set unexpectedly empty');

        $findings = [];
        $scannedBytes = 0;
        foreach ($files as $relative => $path) {
            $bytes = (string) file_get_contents($path);
            self::assertNotSame('', $bytes, "bounded scan read empty file: $relative");
            $scannedBytes += strlen($bytes);
            foreach (self::PATTERNS as $id => $regex) {
                // Only record the match position for redacted evidence, never the content.
                if (preg_match($regex, $bytes, $m, PREG_OFFSET_CAPTURE) === 1) {
                    $findings[] = ['pattern' => $id, 'file' => $relative, 'offset' => $m[0][1]];
                }
            }
        }

        $this->writeRedactedEvidence($files, $findings, $scannedBytes);

        $this->assertSame([], $findings, 'bounded source/artifact scan found plaintext secret material');
    }

    public function test_synthetic_m1_security_keys_stay_env_driven(): void
    {
        // Positive control: the M1 security layer must source its three keys
        // from environment variables, never from a committed literal. This is
        // the regression the bounded scan is meant to catch.
        $config = (string) file_get_contents(base_path('config/synthetic_m1.php'));
        foreach (['SYNTHETIC_M1_MFA_KEY', 'SYNTHETIC_M1_AUTHENTICATION_KEY', 'SYNTHETIC_M1_REGISTRATION_KEY'] as $envName) {
            self::assertStringContainsString("env('$envName')", $config, "config/synthetic_m1.php must read $envName from env()");
        }

        // No committed .env (or the example) may carry a real base64 security key.
        foreach (['.env', '.env.example'] as $envFile) {
            $path = base_path($envFile);
            if (is_file($path)) {
                $contents = (string) file_get_contents($path);
                foreach (['SYNTHETIC_M1_MFA_KEY', 'SYNTHETIC_M1_AUTHENTICATION_KEY', 'SYNTHETIC_M1_REGISTRATION_KEY'] as $envName) {
                    // A key value, not just a blank placeholder, is the failure.
                    self::assertArrayNotHasKey(
                        $envName.'=base64:',
                        array_filter(
                            explode("\n", $contents),
                            static fn (string $line): bool => str_starts_with($line, $envName.'=base64:'),
                        ),
                        "$envFile carries a committed $envName value",
                    );
                }
            }
        }
    }

    /**
     * @return array<string,string> relative path => absolute path
     */
    private function boundedSourceAndArtifactFiles(): array
    {
        $files = [];
        foreach (self::SOURCE_DIRS as $dir) {
            $absolute = base_path($dir);
            if (! is_dir($absolute)) {
                continue;
            }
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($absolute, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $item) {
                if (! $item instanceof SplFileInfo || $item->isDir()) {
                    continue;
                }
                if ($item->getExtension() !== 'php') {
                    continue;
                }
                $relative = str_replace('\\', '/', substr($item->getPathname(), strlen(base_path($dir))));
                $files[$relative] = $item->getPathname();
            }
        }
        foreach (self::ARTIFACT_FILES as $artifact) {
            $path = base_path($artifact);
            if (is_file($path)) {
                $files[$artifact] = $path;
            }
        }

        ksort($files);

        return $files;
    }

    /**
     * @param  array<string,string>  $files
     * @param  list<array{pattern:string,file:string,offset:int}>  $findings
     */
    private function writeRedactedEvidence(array $files, array $findings, int $scannedBytes): void
    {
        $directory = storage_path('app/private/secret-scan');
        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
        $evidence = [
            'scope' => 'bounded redacted source/artifact scan; not a full release/production secret-management scan',
            'patterns' => array_keys(self::PATTERNS),
            'file_count' => count($files),
            'bytes_scanned' => $scannedBytes,
            'finding_count' => count($findings),
            'findings' => $findings, // redacted: pattern id + relative file + offset only
            'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        ];
        file_put_contents($directory.'/m1-t024-source-scan.json', json_encode($evidence, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    }
}
