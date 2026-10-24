<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// Every UI route serves the same SPA shell; the SPA's guard and the API decide
// who sees what, so the shell carries no user data and needs no session.
class SpaShellTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_old_dashboard_links_move_to_the_root(): void
    {
        $this->get('/dashboard')->assertRedirect('/');
        $this->get('/dashboard/projects/devilsberg-os/sprints')->assertRedirect('/projects/devilsberg-os/sprints');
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
}
