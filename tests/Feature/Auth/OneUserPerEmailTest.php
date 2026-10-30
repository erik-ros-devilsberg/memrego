<?php

namespace Tests\Feature\Auth;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// Email addresses are case-insensitive: one person is one user, whatever the capitalisation.
class OneUserPerEmailTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true, 'two_factor_confirmed_at' => now()]);
    }

    public function test_adding_a_member_by_a_differently_capitalised_address_attaches_the_existing_user(): void
    {
        $project = Project::factory()->create();
        $existing = User::factory()->create(['email' => 'jane@example.com']);

        $this->actingAs($this->admin())
            ->postJson("/api/projects/{$project->slug}/members", [
                'email' => 'Jane@Example.COM',
                'role' => 'developer',
            ])
            ->assertCreated()
            ->assertJsonPath('data.id', $existing->id)
            ->assertJsonPath('data.email', 'jane@example.com');

        $this->assertSame(1, User::where('email', 'jane@example.com')->count());
        $this->assertDatabaseHas('project_user', ['project_id' => $project->id, 'user_id' => $existing->id]);
    }

    public function test_adding_an_existing_member_again_in_other_capitals_is_refused(): void
    {
        $project = Project::factory()->create();
        $existing = User::factory()->create(['email' => 'jane@example.com']);
        $project->users()->attach($existing->id, ['role' => 'developer']);

        $this->actingAs($this->admin())
            ->postJson("/api/projects/{$project->slug}/members", [
                'email' => 'JANE@example.com',
                'role' => 'stakeholder',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertSame(1, $project->users()->count());
    }

    public function test_the_database_refuses_a_second_user_differing_only_in_case(): void
    {
        User::factory()->create(['email' => 'jane@example.com']);

        $this->expectException(UniqueConstraintViolationException::class);

        User::factory()->create(['email' => 'Jane@Example.com']);
    }

    // --- Addresses are stored lowercased on every write path ---

    public function test_inviting_someone_new_stores_their_address_lowercased(): void
    {
        $project = Project::factory()->create();

        $this->actingAs($this->admin())
            ->postJson("/api/projects/{$project->slug}/members", [
                'email' => ' New.Comer@Example.COM ',
                'role' => 'developer',
            ])
            ->assertCreated()
            ->assertJsonPath('data.email', 'new.comer@example.com')
            ->assertJsonPath('data.name', 'new.comer');

        $this->assertDatabaseHas('users', ['email' => 'new.comer@example.com']);
        $this->assertSame('new.comer@example.com', User::latest('id')->first()->getRawOriginal('email'));
    }

    public function test_creating_a_user_through_fortify_stores_the_address_lowercased(): void
    {
        $user = (new CreateNewUser)->create([
            'name' => 'Jane',
            'email' => 'Jane@Example.COM',
            'password' => 'a-long-password-1',
            'password_confirmation' => 'a-long-password-1',
        ]);

        $this->assertSame('jane@example.com', $user->fresh()->getRawOriginal('email'));
    }

    public function test_changing_an_address_through_fortify_stores_it_lowercased(): void
    {
        $user = User::factory()->create(['email' => 'jane@example.com']);

        (new UpdateUserProfileInformation)->update($user, ['name' => 'Jane', 'email' => 'Jane.Doe@Example.COM']);

        $this->assertSame('jane.doe@example.com', $user->fresh()->getRawOriginal('email'));
    }

    public function test_the_data_migration_lowercases_existing_addresses(): void
    {
        $mixed = User::factory()->create(['email' => 'Jane@Example.COM']);
        $lower = User::factory()->create(['email' => 'bob@example.com']);

        (require database_path('migrations/2026_10_30_150000_lowercase_user_emails.php'))->up();

        $this->assertSame('jane@example.com', $mixed->fresh()->getRawOriginal('email'));
        $this->assertSame('bob@example.com', $lower->fresh()->getRawOriginal('email'));
    }

    public function test_signing_in_works_whatever_the_capitalisation(): void
    {
        $user = User::factory()->create([
            'email' => 'jane@example.com',
            'password' => Hash::make('correct-password'),
        ]);

        $this->postJson(route('login.store'), ['email' => 'JaNe@Example.Com', 'password' => 'correct-password'])
            ->assertOk();

        $this->assertAuthenticatedAs($user);
    }
}
