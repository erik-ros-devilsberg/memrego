<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

/**
 * Managing two-factor needs a recent password confirmation: a stolen session
 * cookie alone cannot read the secret or the recovery codes, regenerate them,
 * or switch two-factor off.
 */
class TwoFactorPasswordConfirmTest extends TestCase
{
    use RefreshDatabase;

    private function userWithTwoFactor(): User
    {
        return User::factory()->create([
            'password' => 'password',
            'two_factor_secret' => Crypt::encrypt('JBSWY3DPEHPK3PXP'),
            'two_factor_recovery_codes' => Crypt::encrypt(json_encode(['code-one', 'code-two'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }

    public function test_without_a_recent_confirmation_every_two_factor_call_answers_423(): void
    {
        $this->actingAs($this->userWithTwoFactor());

        $this->getJson(route('two-factor.secret-key'))->assertStatus(423);
        $this->getJson(route('two-factor.qr-code'))->assertStatus(423);
        $this->getJson(route('two-factor.recovery-codes'))->assertStatus(423);
        $this->postJson(route('two-factor.regenerate-recovery-codes'))->assertStatus(423);
        $this->deleteJson(route('two-factor.disable'))->assertStatus(423);
    }

    public function test_confirming_the_password_opens_them(): void
    {
        $user = $this->userWithTwoFactor();
        $this->actingAs($user);

        $this->postJson(route('password.confirm.store'), ['password' => 'password'])->assertCreated();

        $this->getJson(route('two-factor.secret-key'))->assertOk()->assertJsonStructure(['secretKey']);
        $this->getJson(route('two-factor.recovery-codes'))->assertOk();
        $this->deleteJson(route('two-factor.disable'))->assertOk();
        $this->assertNull($user->fresh()->two_factor_secret);
    }

    public function test_a_wrong_password_does_not_confirm(): void
    {
        $this->actingAs($this->userWithTwoFactor());

        $this->postJson(route('password.confirm.store'), ['password' => 'wrong'])->assertUnprocessable();
        $this->getJson(route('two-factor.secret-key'))->assertStatus(423);
    }
}
