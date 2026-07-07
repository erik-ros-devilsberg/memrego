<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Fortify\RecoveryCode;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_page_renders(): void
    {
        $this->get('/forgot-password')
            ->assertStatus(200)
            ->assertSee('Forgot');
    }

    public function test_login_page_links_to_forgot_password(): void
    {
        $this->get('/login')
            ->assertStatus(200)
            ->assertSee('/forgot-password');
    }

    public function test_reset_password_page_renders_with_token(): void
    {
        $this->get('/reset-password/some-token?email=erik@devilsberg.com')
            ->assertStatus(200);
    }

    public function test_requesting_a_link_for_a_valid_email_sends_the_notification(): void
    {
        Notification::fake();

        $user = User::factory()->create(['email' => 'erik@devilsberg.com']);

        $this->post('/forgot-password', ['email' => 'erik@devilsberg.com'])
            ->assertSessionHasNoErrors();

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_unknown_email_gets_the_same_response_and_sends_nothing(): void
    {
        Notification::fake();

        $this->from('/forgot-password')
            ->post('/forgot-password', ['email' => 'nobody@devilsberg.com'])
            ->assertSessionHasNoErrors();

        Notification::assertNothingSent();
    }

    public function test_valid_token_resets_the_password_and_user_can_authenticate(): void
    {
        $user = User::factory()->create([
            'email' => 'erik@devilsberg.com',
            'password' => Hash::make('old-password'),
        ]);

        $token = Password::createToken($user);

        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'erik@devilsberg.com',
            'password' => 'new-secure-password',
            'password_confirmation' => 'new-secure-password',
        ])->assertSessionHasNoErrors();

        // The new password now authenticates.
        $this->post('/login', [
            'email' => 'erik@devilsberg.com',
            'password' => 'new-secure-password',
        ]);
        $this->assertAuthenticated();
    }

    public function test_invalid_token_is_rejected(): void
    {
        User::factory()->create([
            'email' => 'erik@devilsberg.com',
            'password' => Hash::make('old-password'),
        ]);

        $this->from('/reset-password/bogus-token')
            ->post('/reset-password', [
                'token' => 'bogus-token',
                'email' => 'erik@devilsberg.com',
                'password' => 'new-secure-password',
                'password_confirmation' => 'new-secure-password',
            ])
            ->assertSessionHasErrors('email');

        // Old password still works, new one does not.
        $this->post('/login', [
            'email' => 'erik@devilsberg.com',
            'password' => 'new-secure-password',
        ]);
        $this->assertGuest();
    }

    public function test_reset_preserves_two_factor_challenge_on_next_login(): void
    {
        $secret = app(Google2FA::class)->generateSecretKey();

        $user = User::factory()->create([
            'email' => 'erik@devilsberg.com',
            'password' => Hash::make('old-password'),
            'two_factor_secret' => Crypt::encrypt($secret),
            'two_factor_recovery_codes' => Crypt::encrypt(json_encode([RecoveryCode::generate()])),
            'two_factor_confirmed_at' => now(),
        ]);

        $token = Password::createToken($user);

        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'erik@devilsberg.com',
            'password' => 'new-secure-password',
            'password_confirmation' => 'new-secure-password',
        ])->assertSessionHasNoErrors();

        // 2FA material is untouched by the reset.
        $this->assertNotNull($user->fresh()->two_factor_secret);

        // Next login with the new password still hits the 2FA challenge.
        $this->post('/login', [
            'email' => 'erik@devilsberg.com',
            'password' => 'new-secure-password',
        ])->assertRedirect('/two-factor-challenge');

        $this->assertGuest();
    }
}
