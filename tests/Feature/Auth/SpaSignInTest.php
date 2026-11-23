<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\RecoveryCode;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

// The SPA signs in through Fortify's JSON answers: no Blade views, no redirects.
class SpaSignInTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $overrides = []): User
    {
        return User::factory()->create([
            'email' => 'erik@devilsberg.com',
            'password' => Hash::make('correct-password'),
            ...$overrides,
        ]);
    }

    private function userWithTwoFactor(string $secret, array $codes): User
    {
        return $this->user([
            'two_factor_secret' => Crypt::encrypt($secret),
            'two_factor_recovery_codes' => Crypt::encrypt(json_encode($codes)),
            'two_factor_confirmed_at' => now(),
        ]);
    }

    private function signIn(string $password = 'correct-password')
    {
        return $this->postJson(route('login.store'), ['email' => 'erik@devilsberg.com', 'password' => $password]);
    }

    public function test_fortify_registers_no_view_routes(): void
    {
        $this->assertFalse(config('fortify.views'));
        // Public registration is off: nothing accepts a sign-up.
        $this->postJson('/register', ['name' => 'X', 'email' => 'x@example.com', 'password' => 'secret-secret'])
            ->assertMethodNotAllowed();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_sign_in_answers_json_and_authenticates(): void
    {
        $user = $this->user();

        $this->signIn()->assertOk()->assertExactJson(['two_factor' => false]);

        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_password_is_a_422_on_email(): void
    {
        $this->user();

        $this->signIn('wrong')->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertGuest();
    }

    public function test_sign_in_is_throttled_after_five_attempts(): void
    {
        $this->user();

        foreach (range(1, 5) as $_) {
            $this->signIn('wrong')->assertUnprocessable();
        }

        $this->signIn('wrong')->assertTooManyRequests();
    }

    public function test_a_user_with_two_factor_is_asked_for_the_challenge(): void
    {
        $this->userWithTwoFactor(app(Google2FA::class)->generateSecretKey(), [RecoveryCode::generate()]);

        $this->signIn()->assertOk()->assertExactJson(['two_factor' => true]);

        $this->assertGuest();
    }

    public function test_a_valid_code_completes_the_challenge(): void
    {
        $secret = app(Google2FA::class)->generateSecretKey();
        $user = $this->userWithTwoFactor($secret, [RecoveryCode::generate()]);
        $this->signIn();

        $this->postJson(route('two-factor.login.store'), ['code' => app(Google2FA::class)->getCurrentOtp($secret)])
            ->assertNoContent();

        $this->assertAuthenticatedAs($user);
    }

    public function test_an_invalid_code_is_a_422_on_code(): void
    {
        $this->userWithTwoFactor(app(Google2FA::class)->generateSecretKey(), [RecoveryCode::generate()]);
        $this->signIn();

        $this->postJson(route('two-factor.login.store'), ['code' => '000000'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');

        $this->assertGuest();
    }

    public function test_a_recovery_code_works_once(): void
    {
        $code = RecoveryCode::generate();
        $this->userWithTwoFactor(app(Google2FA::class)->generateSecretKey(), [$code, RecoveryCode::generate()]);

        $this->signIn();
        $this->postJson(route('two-factor.login.store'), ['recovery_code' => $code])->assertNoContent();
        $this->postJson(route('logout'))->assertNoContent();

        $this->signIn();
        $this->postJson(route('two-factor.login.store'), ['recovery_code' => $code])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('recovery_code');
        $this->assertGuest();
    }

    public function test_logout_answers_204_and_ends_the_session(): void
    {
        $this->actingAs($this->user());

        $this->postJson(route('logout'))->assertNoContent();

        $this->assertGuest();
    }

    public function test_the_session_whoami_is_401_when_signed_out(): void
    {
        $this->getJson(route('api.whoami'))->assertUnauthorized();
    }

    public function test_a_sign_in_without_remember_sets_no_remember_cookie(): void
    {
        $this->user();
        $response = $this->postJson(route('login.store'), ['email' => 'erik@devilsberg.com', 'password' => 'correct-password']);

        $this->assertNull($response->getCookie(auth()->guard('web')->getRecallerName()));
    }

    public function test_the_remember_cookie_lasts_the_configured_days(): void
    {
        config(['auth.guards.web.remember' => 7 * 1440]);
        auth()->forgetGuards();
        $this->user();

        $response = $this->postJson(route('login.store'), ['email' => 'erik@devilsberg.com', 'password' => 'correct-password', 'remember' => true]);
        $cookie = $response->getCookie(auth()->guard('web')->getRecallerName());

        $this->assertEqualsWithDelta(now()->addDays(7)->getTimestamp(), $cookie->getExpiresTime(), 60);
    }

    public function test_a_remembered_sign_in_survives_a_lost_session_for_30_days_by_default(): void
    {
        $user = $this->user();
        $response = $this->postJson(route('login.store'), ['email' => 'erik@devilsberg.com', 'password' => 'correct-password', 'remember' => true]);
        $name = auth()->guard('web')->getRecallerName();
        $cookie = $response->getCookie($name);

        $this->assertNotNull($cookie);
        $this->assertEqualsWithDelta(now()->addDays(30)->getTimestamp(), $cookie->getExpiresTime(), 60);

        // A new visit: the session is gone, only the remember cookie is left.
        auth()->forgetGuards();
        $this->flushSession();
        // As the browser does it: the page loads first, then the SPA asks who is signed in.
        $this->withoutVite();
        $this->withCookie($name, $cookie->getValue())->get('/')->assertOk();
        $this->withHeader('Referer', 'http://'.config('sanctum.stateful')[0].'/')
            ->getJson(route('api.whoami'))
            ->assertOk()
            ->assertJsonPath('id', $user->id);
    }
}
