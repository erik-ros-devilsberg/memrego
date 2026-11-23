<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

// Two-factor is optional and set up from the SPA through Fortify's JSON
// endpoints: enable, show the QR code, secret and recovery codes, confirm.
class TwoFactorSetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_setup_screen_is_an_spa_route(): void
    {
        $this->withoutVite();

        $this->actingAs(User::factory()->create())->get('/two-factor/setup')
            ->assertOk()
            ->assertSee('id="app"', false);
    }

    public function test_the_old_form_post_is_gone(): void
    {
        $this->actingAs(User::factory()->create())->postJson('/two-factor/setup', ['code' => '123456'])
            ->assertMethodNotAllowed();
    }

    public function test_setup_needs_a_session(): void
    {
        $this->postJson(route('two-factor.enable'))->assertUnauthorized();
        $this->getJson(route('two-factor.qr-code'))->assertUnauthorized();
    }

    // Managing two-factor needs a recent password confirmation (TwoFactorPasswordConfirmTest).
    private function confirmedAs(User $user): static
    {
        return $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_enabling_creates_a_secret_and_recovery_codes_without_confirming(): void
    {
        $user = User::factory()->create(['two_factor_confirmed_at' => null]);
        $this->confirmedAs($user);

        $this->postJson(route('two-factor.enable'))->assertOk();

        $this->getJson(route('two-factor.qr-code'))->assertOk()->assertJsonStructure(['svg', 'url']);
        $this->getJson(route('two-factor.secret-key'))->assertOk()->assertJsonStructure(['secretKey']);
        $this->assertCount(8, $this->getJson(route('two-factor.recovery-codes'))->assertOk()->json());
        $this->assertNull($user->fresh()->two_factor_confirmed_at);
    }

    public function test_a_wrong_code_does_not_confirm(): void
    {
        $user = User::factory()->create(['two_factor_confirmed_at' => null]);
        $this->confirmedAs($user)->postJson(route('two-factor.enable'));

        $this->postJson(route('two-factor.confirm'), ['code' => '000000'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');

        $this->assertNull($user->fresh()->two_factor_confirmed_at);
    }

    public function test_the_right_code_confirms_and_the_next_sign_in_asks_for_it(): void
    {
        $user = User::factory()->create(['email' => 'erik@devilsberg.com', 'two_factor_confirmed_at' => null]);
        $this->confirmedAs($user)->postJson(route('two-factor.enable'));
        $secret = $this->getJson(route('two-factor.secret-key'))->json('secretKey');

        $this->postJson(route('two-factor.confirm'), ['code' => app(Google2FA::class)->getCurrentOtp($secret)])
            ->assertOk();

        $this->assertNotNull($user->fresh()->two_factor_confirmed_at);
        $this->postJson(route('logout'));
        $this->postJson(route('login.store'), ['email' => 'erik@devilsberg.com', 'password' => 'password'])
            ->assertExactJson(['two_factor' => true]);
    }

    public function test_whoami_says_whether_two_factor_is_on(): void
    {
        $user = User::factory()->create(['two_factor_confirmed_at' => null]);

        $this->actingAs($user)->getJson(route('api.whoami'))->assertJson(['two_factor' => false]);

        $user->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($user->fresh())->getJson(route('api.whoami'))->assertJson(['two_factor' => true]);
    }

    public function test_there_is_no_forced_enrollment_middleware(): void
    {
        $this->assertFileDoesNotExist(app_path('Http/Middleware/EnsureTwoFactorConfirmed.php'));
    }
}
