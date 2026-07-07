<?php

namespace Tests\Unit\Models;

use App\Models\User;
use Tests\TestCase;

/**
 * Pure test for the `is_admin` boolean cast — no DB. Every policy's `before()`
 * admin bypass hinges on this being a real boolean, so pin the cast at the source
 * (including the truthy/falsy integer forms a DB column yields).
 */
class UserTest extends TestCase
{
    public function test_is_admin_casts_integer_one_to_boolean_true(): void
    {
        $user = new User(['is_admin' => 1]);

        $this->assertTrue($user->is_admin);
        $this->assertIsBool($user->is_admin);
    }

    public function test_is_admin_casts_integer_zero_to_boolean_false(): void
    {
        $user = new User(['is_admin' => 0]);

        $this->assertFalse($user->is_admin);
        $this->assertIsBool($user->is_admin);
    }
}
