<?php

namespace Tests\Feature\Api\Installation;

use App\Models\Installation;

class InstallationUpdateTest extends InstallationTestCase
{
    public function test_an_admin_sets_the_palette_lowercased_and_it_replaces_the_old_one(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->patchJson(route('api.installation.update'), [
            'palette' => ['pitch-black' => '#0A0B0C', 'oak-brown' => '#123456'],
        ])
            ->assertOk()
            ->assertJsonPath('data.palette', ['pitch-black' => '#0a0b0c', 'oak-brown' => '#123456']);

        $this->actingAs($admin)->patchJson(route('api.installation.update'), ['palette' => ['rosy-copper' => '#ff0000']])
            ->assertOk()
            ->assertJsonPath('data.palette', ['rosy-copper' => '#ff0000']);

        $this->assertSame(['rosy-copper' => '#ff0000'], Installation::current()->palette);
        $this->assertSame(1, Installation::count());
    }

    public function test_an_empty_palette_resets_to_the_default_look(): void
    {
        Installation::create(['palette' => ['oak-brown' => '#112233']]);

        $this->actingAs($this->admin())->patchJson(route('api.installation.update'), ['palette' => []])
            ->assertOk()
            ->assertJsonPath('data.palette', []);
    }

    public function test_unknown_colours_and_bad_values_are_refused(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->patchJson(route('api.installation.update'), ['palette' => ['hot-pink' => '#ff00ff']])
            ->assertUnprocessable()->assertJsonValidationErrors('palette');
        $this->actingAs($admin)->patchJson(route('api.installation.update'), ['palette' => ['oak-brown' => 'blue']])
            ->assertUnprocessable()->assertJsonValidationErrors('palette.oak-brown');
        $this->actingAs($admin)->patchJson(route('api.installation.update'), ['palette' => ['oak-brown' => '#fff']])
            ->assertUnprocessable()->assertJsonValidationErrors('palette.oak-brown');
        $this->actingAs($admin)->patchJson(route('api.installation.update'), [])
            ->assertUnprocessable()->assertJsonValidationErrors('palette');
    }

    public function test_a_non_admin_is_forbidden(): void
    {
        $this->actingAs($this->user())->patchJson(route('api.installation.update'), ['palette' => ['oak-brown' => '#123456']])
            ->assertForbidden();

        $this->assertSame(0, Installation::count());
    }
}
