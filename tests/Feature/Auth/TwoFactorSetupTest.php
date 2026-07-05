<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorSetupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_first_time_login_reaches_dashboard_without_two_factor(): void
    {
        // POC unblock (story 20): a first-time login is no longer forced through
        // 2FA enrollment — the user reaches the dashboard while unconfirmed.
        User::factory()->create([
            'email' => 'erik@devilsberg.com',
            'password' => Hash::make('correct-password'),
        ]);

        $this->post('/login', [
            'email' => 'erik@devilsberg.com',
            'password' => 'correct-password',
        ]);

        $this->assertAuthenticated();

        $this->get('/dashboard')
            ->assertStatus(200)
            ->assertSee('id="app"', false);
    }

    public function test_setup_page_renders_qr_data_and_recovery_codes(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get('/two-factor/setup');

        $response->assertStatus(200);
        $response->assertSee('otpauth://totp/');
        $response->assertSee('Recovery codes');

        // Verify state was persisted on the user.
        $user->refresh();
        $this->assertNotNull($user->two_factor_secret);
        $this->assertNotNull($user->two_factor_recovery_codes);
        $this->assertNull($user->two_factor_confirmed_at);
    }

    public function test_invalid_setup_code_is_rejected(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        // Prime the secret.
        $this->get('/two-factor/setup');

        $response = $this->from('/two-factor/setup')->post('/two-factor/setup', [
            'code' => '000000',
        ]);

        $response->assertRedirect('/two-factor/setup');
        $response->assertSessionHasErrors('code');
        $user->refresh();
        $this->assertNull($user->two_factor_confirmed_at);
    }

    public function test_valid_setup_code_finalises_enrollment_and_redirects_to_dashboard(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        // Prime the secret.
        $this->get('/two-factor/setup');
        $user->refresh();

        $secret = Crypt::decrypt($user->two_factor_secret);
        $code = app(Google2FA::class)->getCurrentOtp($secret);

        $response = $this->post('/two-factor/setup', ['code' => $code]);

        $response->assertRedirect(route('dashboard'));
        $user->refresh();
        $this->assertNotNull($user->two_factor_confirmed_at);
    }

    public function test_dashboard_is_reachable_once_two_factor_confirmed(): void
    {
        $user = User::factory()->create([
            'two_factor_confirmed_at' => now(),
        ]);
        $this->actingAs($user);

        $this->get('/dashboard')
            ->assertStatus(200)
            ->assertSee('id="app"', false);
    }
}
