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

// Password reset through Fortify's JSON endpoints; the screens are SPA routes.
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private function resetBody(string $token, string $password = 'new-secure-password'): array
    {
        return [
            'token' => $token,
            'email' => 'erik@devilsberg.com',
            'password' => $password,
            'password_confirmation' => $password,
        ];
    }

    public function test_the_reset_screens_are_spa_routes(): void
    {
        $this->withoutVite();

        $this->get(route('password.request'))->assertOk()->assertSee('id="app"', false);
        $this->get(route('password.reset', 'some-token').'?email=erik@devilsberg.com')->assertOk()->assertSee('id="app"', false);
    }

    public function test_requesting_a_link_sends_one_that_opens_the_spa_reset_screen(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'erik@devilsberg.com']);

        $this->postJson(route('password.email'), ['email' => 'erik@devilsberg.com'])
            ->assertOk()
            ->assertJsonStructure(['message']);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
            $url = $notification->toMail($user)->actionUrl;

            return str_contains($url, '/reset-password/'.$notification->token)
                && str_contains($url, 'email='.urlencode('erik@devilsberg.com'));
        });
    }

    public function test_an_unknown_email_gets_the_same_answer_and_nothing_is_sent(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'erik@devilsberg.com']);

        $known = $this->postJson(route('password.email'), ['email' => 'erik@devilsberg.com'])->json();
        Notification::fake();
        $this->postJson(route('password.email'), ['email' => 'nobody@devilsberg.com'])
            ->assertOk()
            ->assertExactJson($known);

        Notification::assertNothingSent();
    }

    public function test_a_valid_token_resets_the_password(): void
    {
        $user = User::factory()->create(['email' => 'erik@devilsberg.com', 'password' => Hash::make('old-password')]);

        $this->postJson(route('password.update'), $this->resetBody(Password::createToken($user)))->assertOk();

        $this->postJson(route('login.store'), ['email' => 'erik@devilsberg.com', 'password' => 'new-secure-password'])
            ->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_an_invalid_token_is_a_422_on_email(): void
    {
        User::factory()->create(['email' => 'erik@devilsberg.com', 'password' => Hash::make('old-password')]);

        $this->postJson(route('password.update'), $this->resetBody('bogus-token'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->postJson(route('login.store'), ['email' => 'erik@devilsberg.com', 'password' => 'new-secure-password']);
        $this->assertGuest();
    }

    public function test_two_factor_survives_a_reset(): void
    {
        $user = User::factory()->create([
            'email' => 'erik@devilsberg.com',
            'password' => Hash::make('old-password'),
            'two_factor_secret' => Crypt::encrypt(app(Google2FA::class)->generateSecretKey()),
            'two_factor_recovery_codes' => Crypt::encrypt(json_encode([RecoveryCode::generate()])),
            'two_factor_confirmed_at' => now(),
        ]);

        $this->postJson(route('password.update'), $this->resetBody(Password::createToken($user)))->assertOk();

        $this->assertNotNull($user->fresh()->two_factor_secret);
        $this->postJson(route('login.store'), ['email' => 'erik@devilsberg.com', 'password' => 'new-secure-password'])
            ->assertExactJson(['two_factor' => true]);
        $this->assertGuest();
    }
}
