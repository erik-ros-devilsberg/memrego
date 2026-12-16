<?php

namespace Tests\Feature;

use App\Models\Installation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\SignsLicenses;
use Tests\TestCase;

// Every UI route serves the same SPA shell; the SPA's guard and the API decide
// who sees what, so the shell carries no user data and needs no session.
class SpaShellTest extends TestCase
{
    use RefreshDatabase, SignsLicenses;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public static function uiRoutes(): array
    {
        return [
            'root' => ['/'],
            'sign in' => ['/login'],
            'two-factor challenge' => ['/two-factor-challenge'],
            'projects' => ['/projects'],
            'back from buying a licence' => ['/licence?licence_code=BCCQU&licence_date=2026-12-16'],
            'a deep project page' => ['/projects/devilsberg-os/stories/12-some-story'],
        ];
    }

    #[DataProvider('uiRoutes')]
    public function test_a_signed_out_visitor_gets_the_shell(string $path): void
    {
        $this->get($path)->assertOk()->assertSee('id="app"', false);
    }

    #[DataProvider('uiRoutes')]
    public function test_a_signed_in_user_gets_the_same_shell(string $path): void
    {
        $this->actingAs(User::factory()->create())->get($path)->assertOk()->assertSee('id="app"', false);
    }

    public function test_the_shell_carries_no_user_data(): void
    {
        $user = User::factory()->create(['name' => 'Unique Person Name']);

        $this->actingAs($user)->get('/')
            ->assertOk()
            ->assertDontSee('__DASHBOARD_BOOT__', false)
            ->assertDontSee('Unique Person Name')
            ->assertDontSee('dashboard-logout-form', false);
    }

    public function test_the_shell_opens_in_the_signed_in_persons_colour_mode_without_a_light_flash(): void
    {
        $dark = User::factory()->create(['colour_mode' => 'dark']);

        $this->actingAs($dark)->get('/')
            ->assertOk()
            ->assertSee('<html lang="en" data-colour-mode="dark" data-theme="original">', false)
            ->assertSee('<meta name="theme-color" content="#14110f">', false);
        $this->actingAs(User::factory()->create())->get('/')->assertOk()->assertSee('<html lang="en" data-colour-mode="light" data-theme="original">', false);
    }

    public function test_a_signed_out_visitor_gets_the_original_in_light(): void
    {
        $this->get('/login')->assertOk()->assertSee('<html lang="en" data-colour-mode="light" data-theme="original">', false);
    }

    public function test_the_shell_opens_in_the_signed_in_persons_theme_without_a_flash(): void
    {
        $light = User::factory()->create(['theme' => '2027']);
        $dark = User::factory()->create(['theme' => '2027', 'colour_mode' => 'dark']);

        $this->actingAs($light)->get('/')
            ->assertOk()
            ->assertSee('<html lang="en" data-colour-mode="light" data-theme="2027">', false)
            ->assertSee('<meta name="theme-color" content="#edfdf5">', false);
        $this->actingAs($dark)->get('/')
            ->assertOk()
            ->assertSee('<html lang="en" data-colour-mode="dark" data-theme="2027">', false)
            ->assertSee('<meta name="theme-color" content="#120a1f">', false);
    }

    public function test_old_dashboard_links_move_to_the_root(): void
    {
        $this->get('/dashboard')->assertRedirect('/');
        $this->get('/dashboard/projects/devilsberg-os/sprints')->assertRedirect('/projects/devilsberg-os/sprints');
    }

    public function test_an_old_dashboard_link_never_leaves_our_host(): void
    {
        foreach (['/dashboard//evil.example', '/dashboard/%2F%2Fevil.example', '/dashboard/%5Cevil.example', '/dashboard/%5C%5Cevil.example', '/dashboard///evil.example/x'] as $uri) {
            $location = (string) $this->get($uri)->assertRedirect()->headers->get('Location');
            $path = (string) preg_replace('#^'.preg_quote(url('/'), '#').'#', '', $location);

            $this->assertMatchesRegularExpression('#^/(?![/\\\\])#', $path, "{$uri} redirected to {$location}");
        }
    }

    public function test_api_paths_are_not_the_shell(): void
    {
        $this->getJson('/api/does-not-exist')->assertNotFound();
    }

    #[DataProvider('uiRoutes')]
    public function test_the_shell_is_never_stored_by_the_browser(string $path): void
    {
        $cache = $this->get($path)->headers->get('Cache-Control');

        $this->assertStringContainsString('no-store', $cache);
    }

    public function test_the_auth_screens_are_the_same_shell(): void
    {
        foreach (['/forgot-password', '/reset-password/some-token', '/two-factor/setup'] as $path) {
            $this->get($path)->assertOk()->assertSee('id="app"', false);
        }
    }

    public function test_no_blade_view_is_left(): void
    {
        $this->assertSame([], glob(resource_path('views/**/*.blade.php')) ?: []);
        $this->assertSame([], glob(resource_path('views/*.blade.php')) ?: []);
    }

    public function test_the_entry_links_the_favicon(): void
    {
        $this->get('/')->assertSee('<link rel="icon" href="/favicon.ico"', false);
    }

    #[DataProvider('uiRoutes')]
    public function test_every_shell_page_makes_the_app_installable(string $path): void
    {
        $this->get($path)
            ->assertSee('<link rel="manifest" href="/manifest.webmanifest">', false)
            ->assertSee('<meta name="theme-color" content="#fbfbfa">', false)
            ->assertSee('<link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">', false)
            ->assertSee('<meta name="apple-mobile-web-app-capable" content="yes">', false)
            ->assertSee('<meta name="mobile-web-app-capable" content="yes">', false)
            ->assertSee('<meta name="apple-mobile-web-app-title" content="Memrego">', false);
    }

    public function test_the_shell_theme_colour_matches_the_manifest(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);

        $this->get('/')->assertSee('<meta name="theme-color" content="'.$manifest['theme_color'].'">', false);
    }

    public static function assetPaths(): array
    {
        return [
            ['/favicon.ico'], ['/robots.txt'], ['/logo/missing.webp'], ['/build/missing.js'], ['/fonts/missing.woff2'],
            ['/manifest.webmanifest'], ['/sw.js'], ['/offline.html'], ['/icons/missing.png'],
        ];
    }

    // A static file the web server did not serve is a 404, never the SPA page
    // (an icon answered with HTML shows no icon).
    #[DataProvider('assetPaths')]
    public function test_asset_paths_are_never_the_shell(string $path): void
    {
        $this->get($path)->assertNotFound();
    }

    public function test_without_a_brand_the_shell_sets_no_colours_and_no_logo(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertDontSee('<style id="brand">', false)
            ->assertSee('<script type="application/json" id="installation">{"palette":{},"logo":null,"license":{"active":false,"expires_on":null},"uploads":{"image_max_mb":3}}</script>', false);
    }

    public function test_the_shell_says_whether_the_installation_is_licensed_and_through_when(): void
    {
        config(['licence.public_key' => self::TEST_PUBLIC_KEY]);
        $date = today()->toDateString();
        $code = $this->signLicense('KRTBNW', $date);
        Installation::create(['installation_code' => 'KRTBNW', 'license_code' => $code, 'license_date' => $date]);

        $this->get('/login')
            ->assertOk()
            ->assertSee('"license":{"active":true,"expires_on":"'.today()->addYear()->toDateString().'"}', false)
            ->assertDontSee($code, false)
            ->assertDontSee('KRTBNW', false);
    }

    #[DataProvider('uiRoutes')]
    public function test_the_shell_carries_the_brand_on_every_page(string $path): void
    {
        Installation::create(['palette' => ['oak-brown' => '#123456', 'pitch-black' => '#0a0b0c'], 'logo_path' => 'installation/logo-abc.webp', 'logo_width' => 400, 'logo_height' => 100]);

        $this->get($path)
            ->assertOk()
            // Higher than :root, so the colours win over app.css whatever the load order.
            ->assertSee('<style id="brand">html:root{--oak-brown:#123456;--pitch-black:#0a0b0c}</style>', false)
            ->assertSee('"logo":{"url":"\\/api\\/installation\\/logo?v=logo-abc","width":400,"height":100}', false);
    }

    public function test_the_shell_leaves_out_a_saved_colour_no_longer_on_offer(): void
    {
        Installation::create(['palette' => ['cerulean' => '#123456', 'oak-brown' => '#0a0b0c']]);

        $this->get('/login')
            ->assertOk()
            ->assertSee('<style id="brand">html:root{--oak-brown:#0a0b0c}</style>', false)
            ->assertDontSee('cerulean', false);
    }
}
