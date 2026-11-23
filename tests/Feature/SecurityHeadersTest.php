<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Vite;
use Tests\TestCase;

/**
 * Every response carries the security headers: a strict CSP that forbids
 * framing, nosniff, a referrer policy, and HSTS when served over https.
 */
class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    private function csp($response): array
    {
        $directives = [];
        foreach (explode(';', (string) $response->headers->get('Content-Security-Policy')) as $part) {
            $words = preg_split('/\s+/', trim($part));
            if ($words !== false && $words[0] !== '') {
                $directives[array_shift($words)] = $words;
            }
        }

        return $directives;
    }

    public function test_the_shell_carries_a_strict_csp_and_the_other_headers(): void
    {
        $this->withoutVite();
        $response = $this->get('/login')->assertOk();

        $csp = $this->csp($response);
        $this->assertSame(["'self'"], $csp['default-src']);
        $this->assertSame(["'self'"], $csp['script-src']);
        $this->assertSame(["'none'"], $csp['frame-ancestors']);
        $this->assertSame(["'none'"], $csp['object-src']);
        $this->assertSame(["'self'"], $csp['base-uri']);
        $this->assertNotContains("'unsafe-eval'", $csp['script-src']);
        $this->assertContains('blob:', $csp['img-src']);

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_api_answers_carry_them_too_errors_included(): void
    {
        $this->getJson(route('api.whoami'))
            ->assertUnauthorized()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy');

        $this->actingAs(User::factory()->create())->getJson(route('api.whoami'))
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_live_updates_may_connect_to_reverb(): void
    {
        config([
            'broadcasting.connections.reverb.options.host' => 'ws.example.test',
            'broadcasting.connections.reverb.options.port' => 443,
            'broadcasting.connections.reverb.options.scheme' => 'https',
        ]);
        $this->withoutVite();

        $csp = $this->csp($this->get('/login'));

        $this->assertContains("'self'", $csp['connect-src']);
        $this->assertContains('wss://ws.example.test:443', $csp['connect-src']);
    }

    public function test_hsts_only_over_https(): void
    {
        $this->withoutVite();

        $this->get('/login')->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/login')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_the_vite_dev_server_is_allowed_in_local_only(): void
    {
        $hot = tempnam(sys_get_temp_dir(), 'hot');
        file_put_contents($hot, 'http://localhost:8051');
        app(Vite::class)->useHotFile($hot);

        try {
            $this->assertNotContains('http://localhost:8051', $this->csp($this->get('/login'))['script-src']);

            $this->app['env'] = 'local';
            $csp = $this->csp($this->get('/login'));
            $this->assertContains('http://localhost:8051', $csp['script-src']);
            $this->assertContains('ws://localhost:8051', $csp['connect-src']);
        } finally {
            unlink($hot);
        }
    }
}
