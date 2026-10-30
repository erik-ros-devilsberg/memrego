<?php

namespace Tests\Feature\Api\Installation;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Shared setup for the installation settings: the brand (logo and palette)
 * that an admin sets once for the whole installation.
 */
abstract class InstallationTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    protected function admin(): User
    {
        return User::factory()->create(['is_admin' => true, 'two_factor_confirmed_at' => now()]);
    }

    protected function user(): User
    {
        return User::factory()->create(['is_admin' => false, 'two_factor_confirmed_at' => now()]);
    }
}
