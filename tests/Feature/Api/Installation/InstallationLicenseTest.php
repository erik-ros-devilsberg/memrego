<?php

namespace Tests\Feature\Api\Installation;

use App\Models\Installation;
use Tests\SignsLicenses;

/**
 * The installation's DBADB licence: anyone signed in gets the installation
 * code to buy one with, and enters the licence code and date the website gave;
 * an admin removes it. Every answer carries whether it is active and through
 * when.
 */
class InstallationLicenseTest extends InstallationTestCase
{
    use SignsLicenses;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-16 10:00');
        config(['licence.public_key' => self::TEST_PUBLIC_KEY]);
    }

    /** A licensed installation, its licence dated as given. */
    private function licensed(string $date): Installation
    {
        return Installation::create([
            'installation_code' => 'KRTBNW',
            'license_code' => $this->signLicense('KRTBNW', $date),
            'license_date' => $date,
        ]);
    }

    public function test_without_a_license_it_is_not_active(): void
    {
        $this->actingAs($this->user())->getJson(route('api.installation.show'))
            ->assertOk()
            ->assertJsonPath('data.code', null)
            ->assertJsonPath('data.license', ['active' => false, 'expires_on' => null]);

        $this->assertSame(0, Installation::count());
    }

    public function test_the_installation_code_is_made_once_and_stays(): void
    {
        $code = $this->actingAs($this->user())->postJson(route('api.installation.code.store'))->assertOk()->json('data.code');

        $this->assertMatchesRegularExpression('/^[BCDFGHJKLMNPQRSTVWXZ]{6}$/', $code);
        $this->actingAs($this->admin())->postJson(route('api.installation.code.store'))->assertOk()->assertJsonPath('data.code', $code);
        $this->getJson(route('api.installation.show'))->assertJsonPath('data.code', $code);
        $this->assertSame(1, Installation::count());
    }

    public function test_an_installation_with_a_brand_gets_its_code_on_the_same_row(): void
    {
        Installation::create(['palette' => ['oak-brown' => '#123456']]);

        $this->actingAs($this->user())->postJson(route('api.installation.code.store'))
            ->assertOk()
            ->assertJsonPath('data.palette', ['oak-brown' => '#123456']);

        $this->assertSame(1, Installation::count());
        $this->assertNotNull(Installation::current()->installation_code);
    }

    public function test_anyone_signed_in_enters_a_license(): void
    {
        Installation::create(['installation_code' => 'KRTBNW']);
        $code = $this->signLicense('KRTBNW', '2026-12-10');

        $this->actingAs($this->user())->putJson(route('api.installation.license.update'), [
            'code' => strtolower(chunk_split($code, 5, ' ')), 'date' => '2026-12-10',
        ])
            ->assertOk()
            ->assertJsonPath('data.license', ['active' => true, 'expires_on' => '2027-12-10'])
            ->assertJsonMissingPath('data.license.code');

        $this->assertSame($code, Installation::current()->license_code);
        $this->assertSame('2026-12-10', Installation::current()->license_date?->toDateString());
    }

    public function test_a_license_for_another_installation_or_date_is_refused(): void
    {
        Installation::create(['installation_code' => 'KRTBNW']);
        $this->actingAs($this->user());
        $refused = ['code' => 'This licence code is not valid for installation KRTBNW and this licence date.'];

        foreach ([
            ['code' => $this->signLicense('BCDFGH', '2026-12-16'), 'date' => '2026-12-16'],
            ['code' => $this->signLicense('KRTBNW', '2026-12-16'), 'date' => '2026-12-15'],
            ['code' => 'DBADB-20271107-0123456789ABCDEF', 'date' => '2026-12-16'],
        ] as $body) {
            $this->putJson(route('api.installation.license.update'), $body)
                ->assertUnprocessable()->assertJsonValidationErrors($refused);
        }

        $this->assertNull(Installation::current()->license_code);
    }

    public function test_an_expired_license_is_refused_with_its_last_day(): void
    {
        Installation::create(['installation_code' => 'KRTBNW']);

        $this->actingAs($this->user())->putJson(route('api.installation.license.update'), [
            'code' => $this->signLicense('KRTBNW', '2025-12-15'), 'date' => '2025-12-15',
        ])->assertUnprocessable()->assertJsonValidationErrors(['code' => 'This licence expired on 2026-12-15.']);
    }

    public function test_both_the_code_and_a_real_date_are_needed(): void
    {
        $this->actingAs($this->user())->putJson(route('api.installation.license.update'), [])
            ->assertUnprocessable()->assertJsonValidationErrors(['code', 'date']);
        $this->putJson(route('api.installation.license.update'), ['code' => 'X', 'date' => '2026-02-31'])
            ->assertUnprocessable()->assertJsonValidationErrors('date');
    }

    public function test_an_installation_without_a_code_accepts_no_license(): void
    {
        $this->actingAs($this->user())->putJson(route('api.installation.license.update'), [
            'code' => $this->signLicense('', '2026-12-16'), 'date' => '2026-12-16',
        ])->assertUnprocessable()->assertJsonValidationErrors(['code' => 'This installation has no installation code yet, so this licence was not bought for it.']);

        $this->assertSame(0, Installation::count());
    }

    public function test_a_license_is_active_until_a_year_after_its_date(): void
    {
        $this->licensed('2025-12-16');
        $user = $this->user();

        $this->actingAs($user)->getJson(route('api.installation.show'))
            ->assertJsonPath('data.license', ['active' => true, 'expires_on' => '2026-12-16']);

        $this->travelTo('2026-12-17 00:01');
        $this->actingAs($user)->getJson(route('api.installation.show'))
            ->assertJsonPath('data.license', ['active' => false, 'expires_on' => '2026-12-16']);
    }

    public function test_a_stored_license_that_does_not_verify_counts_as_none(): void
    {
        $this->licensed('2026-12-16')->update(['license_date' => '2027-12-16']);

        $this->actingAs($this->user())->getJson(route('api.installation.show'))
            ->assertJsonPath('data.license', ['active' => false, 'expires_on' => null]);
    }

    public function test_an_admin_removes_the_license_and_no_one_else_may(): void
    {
        $this->licensed('2026-12-16');

        $this->actingAs($this->user())->deleteJson(route('api.installation.license.destroy'))->assertForbidden();
        $this->assertNotNull(Installation::current()->license_code);

        $this->actingAs($this->admin())->deleteJson(route('api.installation.license.destroy'))
            ->assertOk()
            ->assertJsonPath('data.code', 'KRTBNW')
            ->assertJsonPath('data.license', ['active' => false, 'expires_on' => null]);
        $this->assertNull(Installation::current()->license_code);
        $this->assertNull(Installation::current()->license_date);
    }

    public function test_a_guest_is_unauthorised(): void
    {
        $this->postJson(route('api.installation.code.store'))->assertUnauthorized();
        $this->putJson(route('api.installation.license.update'), ['code' => 'X', 'date' => '2026-12-16'])->assertUnauthorized();
        $this->deleteJson(route('api.installation.license.destroy'))->assertUnauthorized();

        $this->assertSame(0, Installation::count());
    }
}
