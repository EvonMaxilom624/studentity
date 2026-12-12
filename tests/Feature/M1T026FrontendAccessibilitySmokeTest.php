<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

/**
 * M1-T026 — Frontend UAT / accessibility smoke (NFR-UX-001/004), BOUNDED scope.
 *
 * Per the M1 acceptance CSV and docs/handoffs/handout_codex.md L237/L1080-1081,
 * the browser UAT half (keyboard/screen-reader exercise of all operations,
 * session-expiry/CSRF, MAILBOX_BLOCKER fail-closed panels) is a pending
 * accepted-M1 scenario that requires first-party browser tooling not yet in the
 * repo. This test covers only the static, verifiable half:
 *
 *   - the M0/M1/demo Vite entry points all produce build manifest + asset files,
 *   - the login/auth surface and demo markup carry the screen-reader/keyboard
 *     basis the SRS asks for: labelled live regions, alert/status roles,
 *     navigable landmarks, and accessible labels on non-text controls.
 *
 * Do not widen this into a browser-UAT claim; that remains a separate owner
 * checkpoint per fnd01_uat_ci_coordination_v1.md.
 */
final class M1T026FrontendAccessibilitySmokeTest extends TestCase
{
    /** Vite entry points that must exist in the build manifest with on-disk assets. */
    private const ENTRIES = ['resources/js/studentity-m0.tsx', 'resources/js/studentity-m1.tsx', 'resources/js/student-demo.tsx'];

    public function test_all_vite_entries_are_built_and_have_assets_on_disk(): void
    {
        $manifestPath = base_path('public/build/manifest.json');
        self::assertFileExists($manifestPath, 'Vite build manifest missing; run `npm run build` before this smoke');
        $manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);

        foreach (self::ENTRIES as $entry) {
            self::assertArrayHasKey($entry, $manifest, "Vite manifest missing entry point: $entry");
            $record = $manifest[$entry];
            self::assertTrue((bool) ($record['isEntry'] ?? false), "$entry not marked as entry point");
            // Vite manifest asset paths are relative to public/build/.
            self::assertFileExists(base_path('public/build/'.$record['file']), "built JS asset missing for $entry: {$record['file']}");
            foreach ($record['css'] ?? [] as $css) {
                self::assertFileExists(base_path('public/build/'.$css), "built CSS asset missing for $entry: $css");
            }
        }
    }

    public function test_auth_surface_has_live_regions_alerts_and_landmarks(): void
    {
        $auth = $this->source('resources/js/auth/AuthConsole.tsx');
        // Screen-reader basis: status changes and errors are announced.
        self::assertStringContainsString('role="status"', $auth, 'auth surface has no status live region');
        self::assertStringContainsString('role="alert"', $auth, 'auth surface has no error alert region');
        self::assertStringContainsString('aria-live="polite"', $auth, 'auth status region is not announced (missing aria-live)');
        // Keyboard basis: panels are labelled and forms are submit-driven.
        self::assertStringContainsString('aria-labelledby', $auth, 'auth panels are not labelled');
        self::assertStringContainsString('<form', $auth, 'auth panel is not a keyboard-submittable form');
    }

    public function test_demo_surface_has_landmarks_progress_and_error_regions(): void
    {
        $demo = $this->source('resources/js/demo/StudentDemo.tsx');
        self::assertStringContainsString('<nav aria-label=', $demo, 'demo has no labelled navigation landmark');
        self::assertStringContainsString('<main', $demo, 'demo has no main landmark');
        self::assertStringContainsString('role="alert"', $demo, 'demo has no error alert region');
        self::assertStringContainsString('role="status"', $demo, 'demo has no status region');
        self::assertStringContainsString('<progress', $demo, 'demo requirements progress is not exposed to assistive tech');
        self::assertStringContainsString('aria-current', $demo, 'demo does not mark the current page for assistive tech');
    }

    public function test_preview_markup_controls_have_accessible_labels(): void
    {
        $preview = $this->source('resources/js/preview/DashboardScreen.tsx');
        // Icon-only buttons must carry an accessible name.
        self::assertStringContainsString('aria-label=', $preview, 'preview icon buttons lack accessible labels');
        // Decorative SVGs are hidden from assistive tech.
        self::assertStringContainsString('aria-hidden="true"', $preview, 'preview decorative SVGs are not hidden from assistive tech');
        self::assertStringContainsString('aria-current="page"', $preview, 'preview does not mark the active navigation item');
    }

    private function source(string $relative): string
    {
        $path = base_path($relative);
        self::assertFileExists($path, "expected source file not found: $relative");

        return (string) file_get_contents($path);
    }
}
