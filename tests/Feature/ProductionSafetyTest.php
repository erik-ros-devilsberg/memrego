<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use App\Support\ProductionSafety;
use RuntimeException;
use Tests\TestCase;

/**
 * In production the app refuses to boot with debug on or a session cookie
 * that may travel over plain http; elsewhere it does not care.
 */
class ProductionSafetyTest extends TestCase
{
    private function production(bool $debug, ?bool $secure): void
    {
        $this->app['env'] = 'production';
        config(['app.debug' => $debug, 'session.secure' => $secure]);
    }

    public function test_a_safe_production_boots(): void
    {
        $this->production(debug: false, secure: true);

        ProductionSafety::check();
        $this->addToAssertionCount(1);
    }

    public function test_production_with_debug_on_refuses(): void
    {
        $this->production(debug: true, secure: true);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('APP_DEBUG');
        ProductionSafety::check();
    }

    public function test_production_without_secure_cookies_refuses(): void
    {
        $this->production(debug: false, secure: null);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('SESSION_SECURE_COOKIE');
        ProductionSafety::check();
    }

    public function test_other_environments_are_not_checked(): void
    {
        config(['app.debug' => true, 'session.secure' => false]);

        foreach (['local', 'testing', 'staging'] as $env) {
            $this->app['env'] = $env;
            ProductionSafety::check();
        }
        $this->addToAssertionCount(1);
    }

    public function test_booting_runs_the_check(): void
    {
        $this->production(debug: true, secure: true);

        $this->expectException(RuntimeException::class);
        (new AppServiceProvider($this->app))->boot();
    }
}
