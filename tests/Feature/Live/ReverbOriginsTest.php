<?php

namespace Tests\Feature\Live;

use Tests\TestCase;

/**
 * Reverb accepts websocket connections only from the configured origins
 * (hosts, `*` wildcards allowed): `REVERB_ALLOWED_ORIGINS`, comma-separated,
 * or else the host of `APP_URL`. Never every origin by default.
 */
class ReverbOriginsTest extends TestCase
{
    private array $saved = [];

    protected function tearDown(): void
    {
        foreach ($this->saved as $name => $value) {
            $this->setEnv($name, $value);
        }
        parent::tearDown();
    }

    private function setEnv(string $name, ?string $value): void
    {
        $this->saved[$name] ??= $_SERVER[$name] ?? $_ENV[$name] ?? null;
        if ($value === null) {
            unset($_SERVER[$name], $_ENV[$name]);
            putenv($name);
        } else {
            $_SERVER[$name] = $_ENV[$name] = $value;
            putenv("{$name}={$value}");
        }
    }

    /** @return list<string> */
    private function allowedOrigins(): array
    {
        return (require config_path('reverb.php'))['apps']['apps'][0]['allowed_origins'];
    }

    public function test_by_default_only_the_app_host_is_allowed(): void
    {
        $this->setEnv('REVERB_ALLOWED_ORIGINS', null);
        $this->setEnv('APP_URL', 'https://hub.example.com');

        $this->assertSame(['hub.example.com'], $this->allowedOrigins());
    }

    public function test_an_empty_setting_means_the_app_host(): void
    {
        $this->setEnv('REVERB_ALLOWED_ORIGINS', '');
        $this->setEnv('APP_URL', 'https://hub.example.com');

        $this->assertSame(['hub.example.com'], $this->allowedOrigins());
    }

    public function test_the_origins_come_from_the_env_comma_separated(): void
    {
        $this->setEnv('REVERB_ALLOWED_ORIGINS', 'hub.example.com, *.example.org');

        $this->assertSame(['hub.example.com', '*.example.org'], $this->allowedOrigins());
    }

    public function test_the_running_config_never_allows_every_origin(): void
    {
        $this->assertNotContains('*', config('reverb.apps.apps.0.allowed_origins'));
    }
}
