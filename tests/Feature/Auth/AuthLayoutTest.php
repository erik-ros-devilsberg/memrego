<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The auth flow (login + both two-factor screens) must render through a single
 * shared, brand-aligned dark layout that loads the central stylesheet — no more
 * standalone unstyled HTML documents.
 */
class AuthLayoutTest extends TestCase
{
    use RefreshDatabase;

    private const AUTH_VIEWS = [
        'login.blade.php',
        'two-factor-challenge.blade.php',
        'two-factor-setup.blade.php',
    ];

    public function test_shared_layout_loads_the_stylesheet_and_wraps_content(): void
    {
        $layout = $this->viewSource('auth/layout.blade.php');

        $this->assertStringContainsString(
            "@vite(['resources/css/app.css'])",
            $layout,
            'The shared auth layout must load the central stylesheet.'
        );
        $this->assertStringContainsString(
            'auth-layout',
            $layout,
            'The shared auth layout must render the auth-layout wrapper.'
        );
    }

    public function test_every_auth_view_extends_the_shared_layout(): void
    {
        foreach (self::AUTH_VIEWS as $view) {
            $source = $this->viewSource('auth/'.$view);

            $this->assertStringContainsString(
                "@extends('auth.layout')",
                $source,
                "{$view} must extend the shared auth layout."
            );
            $this->assertStringNotContainsString(
                '<!DOCTYPE',
                $source,
                "{$view} must not be a standalone HTML document."
            );
        }
    }

    public function test_login_page_renders_through_the_layout(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('auth-layout', false)
            ->assertSee('Sign in');
    }

    public function test_two_factor_setup_renders_through_the_layout(): void
    {
        $user = User::factory()->create(['two_factor_confirmed_at' => null]);

        $this->actingAs($user)
            ->get('/two-factor/setup')
            ->assertOk()
            ->assertSee('auth-layout', false);
    }

    private function viewSource(string $relative): string
    {
        return file_get_contents(resource_path('views/'.$relative));
    }
}
