<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\RecoveryCode;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorChallengeTest extends TestCase
{
    use RefreshDatabase;

    public function test_subsequent_login_with_2fa_enabled_redirects_to_challenge(): void
    {
        $secret = app(Google2FA::class)->generateSecretKey();

        User::factory()->create([
            'email' => 'erik@devilsberg.com',
            'password' => Hash::make('correct-password'),
            'two_factor_secret' => Crypt::encrypt($secret),
            'two_factor_recovery_codes' => Crypt::encrypt(json_encode([
                RecoveryCode::generate(),
            ])),
            'two_factor_confirmed_at' => now(),
        ]);

        $this->post('/login', [
            'email' => 'erik@devilsberg.com',
            'password' => 'correct-password',
        ])->assertRedirect('/two-factor-challenge');

        $this->assertGuest();
    }

    public function test_invalid_totp_code_at_challenge_is_rejected(): void
    {
        $secret = app(Google2FA::class)->generateSecretKey();

        User::factory()->create([
            'email' => 'erik@devilsberg.com',
            'password' => Hash::make('correct-password'),
            'two_factor_secret' => Crypt::encrypt($secret),
            'two_factor_recovery_codes' => Crypt::encrypt(json_encode([RecoveryCode::generate()])),
            'two_factor_confirmed_at' => now(),
        ]);

        $this->post('/login', [
            'email' => 'erik@devilsberg.com',
            'password' => 'correct-password',
        ]);

        $this->post('/two-factor-challenge', ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_valid_totp_completes_login(): void
    {
        $secret = app(Google2FA::class)->generateSecretKey();

        User::factory()->create([
            'email' => 'erik@devilsberg.com',
            'password' => Hash::make('correct-password'),
            'two_factor_secret' => Crypt::encrypt($secret),
            'two_factor_recovery_codes' => Crypt::encrypt(json_encode([RecoveryCode::generate()])),
            'two_factor_confirmed_at' => now(),
        ]);

        $this->post('/login', [
            'email' => 'erik@devilsberg.com',
            'password' => 'correct-password',
        ]);

        $code = app(Google2FA::class)->getCurrentOtp($secret);

        $this->post('/two-factor-challenge', ['code' => $code])
            ->assertRedirect('/dashboard');

        $this->assertAuthenticated();
    }

    public function test_recovery_code_is_single_use(): void
    {
        $secret = app(Google2FA::class)->generateSecretKey();
        $recoveryCode = RecoveryCode::generate();

        User::factory()->create([
            'email' => 'erik@devilsberg.com',
            'password' => Hash::make('correct-password'),
            'two_factor_secret' => Crypt::encrypt($secret),
            'two_factor_recovery_codes' => Crypt::encrypt(json_encode([$recoveryCode])),
            'two_factor_confirmed_at' => now(),
        ]);

        // First login + recovery code use.
        $this->post('/login', [
            'email' => 'erik@devilsberg.com',
            'password' => 'correct-password',
        ]);

        $this->post('/two-factor-challenge', ['recovery_code' => $recoveryCode])
            ->assertRedirect('/dashboard');

        $this->assertAuthenticated();

        // Log out and try the same recovery code again — should be rejected.
        $this->post('/logout');
        $this->assertGuest();

        $this->post('/login', [
            'email' => 'erik@devilsberg.com',
            'password' => 'correct-password',
        ]);

        $this->post('/two-factor-challenge', ['recovery_code' => $recoveryCode])
            ->assertSessionHasErrors('recovery_code');

        $this->assertGuest();
    }
}
