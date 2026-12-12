<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Vite;
use Tests\TestCase;

final class HostedAssetUrlTest extends TestCase
{
    public function test_frontend_assets_stay_same_origin_behind_tls_termination(): void
    {
        // Render terminates HTTPS before forwarding HTTP to the container.
        // No database, proxy trust or application secret is needed for this check.
        $this->app->make(Vite::class)->useHotFile(storage_path('framework/testing/nonexistent-vite-hot'));
        $response = $this->get('http://studentity.onrender.com/');
        $response->assertOk();
        self::assertMatchesRegularExpression('~src="/build/assets/studentity-m0-[^" ]+\\.js"~', $response->getContent());
        self::assertStringNotContainsString('http://studentity.onrender.com/build/', $response->getContent());
    }
}
