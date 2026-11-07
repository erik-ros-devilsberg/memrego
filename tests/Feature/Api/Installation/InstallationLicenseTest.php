<?php

namespace Tests\Feature\Api\Installation;

use App\Models\Installation;
use App\Support\LicenseCode;
use Carbon\CarbonImmutable;

/**
 * The installation's DBADB license: anyone signed in enters a code or pays
 * (mocked) for a year; an admin removes it. Every answer carries whether it is
 * active and through when.
 */
class InstallationLicenseTest extends InstallationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-07 10:00');
    }

    private function code(string $expires): string
    {
        return LicenseCode::make(CarbonImmutable::parse($expires));
    }

    public function test_without_a_license_it_is_not_active(): void
    {
        $this->actingAs($this->user())->getJson(route('api.installation.show'))
            ->assertOk()
            ->assertJsonPath('data.license', ['active' => false, 'expires_on' => null]);
    }

    public function test_anyone_signed_in_enters_a_code(): void
    {
        $code = $this->code('2027-03-01');

        $this->actingAs($this->user())->putJson(route('api.installation.license.update'), ['code' => strtolower($code)])
            ->assertOk()
            ->assertJsonPath('data.license', ['active' => true, 'expires_on' => '2027-03-01'])
            ->assertJsonMissingPath('data.license.code');

        $this->assertSame($code, Installation::current()->license_code);
    }

    public function test_a_code_that_is_not_one_or_has_expired_is_refused(): void
    {
        $user = $this->user();

        $this->actingAs($user)->putJson(route('api.installation.license.update'), ['code' => 'DBADB-20271107-0123456789ABCDEF'])
            ->assertUnprocessable()->assertJsonValidationErrors(['code' => 'This is not a license code.']);
        $this->actingAs($user)->putJson(route('api.installation.license.update'), ['code' => $this->code('2026-11-06')])
            ->assertUnprocessable()->assertJsonValidationErrors(['code' => 'This code expired on 2026-11-06.']);
        $this->actingAs($user)->putJson(route('api.installation.license.update'), [])
            ->assertUnprocessable()->assertJsonValidationErrors('code');

        $this->assertSame(0, Installation::count());
    }

    public function test_a_license_is_active_through_its_last_day_and_then_expires(): void
    {
        Installation::create(['license_code' => $this->code('2026-11-07')]);
        $user = $this->user();

        $this->actingAs($user)->getJson(route('api.installation.show'))
            ->assertJsonPath('data.license', ['active' => true, 'expires_on' => '2026-11-07']);

        $this->travelTo('2026-11-08 00:01');
        $this->actingAs($user)->getJson(route('api.installation.show'))
            ->assertJsonPath('data.license', ['active' => false, 'expires_on' => '2026-11-07']);
    }

    public function test_anyone_signed_in_pays_for_a_year(): void
    {
        $this->actingAs($this->user())->postJson(route('api.installation.license.payment'))
            ->assertCreated()
            ->assertJsonPath('data.license', ['active' => true, 'expires_on' => '2027-11-07']);

        $this->assertSame('2027-11-07', LicenseCode::expiry((string) Installation::current()->license_code)?->toDateString());
    }

    public function test_paying_while_licensed_adds_a_year_to_the_license(): void
    {
        Installation::create(['license_code' => $this->code('2027-01-31')]);

        $this->actingAs($this->user())->postJson(route('api.installation.license.payment'))
            ->assertCreated()
            ->assertJsonPath('data.license.expires_on', '2028-01-31');
    }

    public function test_paying_after_an_expired_license_runs_a_year_from_today(): void
    {
        Installation::create(['license_code' => $this->code('2026-01-31')]);

        $this->actingAs($this->user())->postJson(route('api.installation.license.payment'))
            ->assertCreated()
            ->assertJsonPath('data.license.expires_on', '2027-11-07');
    }

    public function test_an_admin_removes_the_license_and_no_one_else_may(): void
    {
        Installation::create(['license_code' => $this->code('2027-03-01')]);

        $this->actingAs($this->user())->deleteJson(route('api.installation.license.destroy'))->assertForbidden();
        $this->assertNotNull(Installation::current()->license_code);

        $this->actingAs($this->admin())->deleteJson(route('api.installation.license.destroy'))
            ->assertOk()
            ->assertJsonPath('data.license', ['active' => false, 'expires_on' => null]);
        $this->assertNull(Installation::current()->license_code);
    }

    public function test_a_guest_is_unauthorised(): void
    {
        $this->putJson(route('api.installation.license.update'), ['code' => $this->code('2027-03-01')])->assertUnauthorized();
        $this->postJson(route('api.installation.license.payment'))->assertUnauthorized();
        $this->deleteJson(route('api.installation.license.destroy'))->assertUnauthorized();

        $this->assertSame(0, Installation::count());
    }
}
