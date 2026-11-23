<?php

namespace Tests\Feature\Api\Installation;

use App\Models\Installation;

class InstallationShowTest extends InstallationTestCase
{
    public function test_any_signed_in_user_reads_the_brand_and_only_an_admin_may_change_it(): void
    {
        $this->actingAs($this->user())->getJson(route('api.installation.show'))
            ->assertOk()
            ->assertJsonPath('data.palette', [])
            ->assertJsonPath('data.logo', null)
            ->assertJsonPath('data.can.update', false);

        $this->actingAs($this->admin())->getJson(route('api.installation.show'))
            ->assertOk()
            ->assertJsonPath('data.can.update', true);
    }

    public function test_it_carries_the_image_size_cap_for_the_spa(): void
    {
        config(['limits.image_max_mb' => 7]);

        $this->actingAs($this->user())->getJson(route('api.installation.show'))
            ->assertOk()
            ->assertJsonPath('data.uploads.image_max_mb', 7);
    }

    public function test_it_reads_what_was_set(): void
    {
        Installation::create(['palette' => ['oak-brown' => '#112233']]);

        $this->actingAs($this->user())->getJson(route('api.installation.show'))
            ->assertOk()
            ->assertJsonPath('data.palette', ['oak-brown' => '#112233']);
    }

    public function test_a_saved_colour_no_longer_on_offer_is_left_out(): void
    {
        Installation::create(['palette' => ['cerulean' => '#112233', 'oak-brown' => '#445566']]);

        $this->actingAs($this->user())->getJson(route('api.installation.show'))
            ->assertOk()
            ->assertJsonPath('data.palette', ['oak-brown' => '#445566']);
    }

    public function test_a_guest_is_unauthorised(): void
    {
        $this->getJson(route('api.installation.show'))->assertUnauthorized();
    }
}
