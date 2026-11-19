<?php

namespace Tests\Feature\Seeders;

use App\Models\ChatMessage;
use App\Models\Project;
use App\Models\SprintStatus;
use App\Models\User;
use Database\Seeders\UiCheckSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// The UI-check seeder gives `npm run shots` a sign-in and a demo project full of
// stress content (long titles, many items, sprints in every status). The human
// runs it; it only ever creates or resets its own user and project.
class UiCheckSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ui_check.email' => 'ui-check@memrego.local', 'ui_check.password' => 'a-long-test-password']);
    }

    public function test_it_creates_a_ui_check_admin_who_can_sign_in(): void
    {
        $this->seed(UiCheckSeeder::class);

        $user = User::where('email', 'ui-check@memrego.local')->firstOrFail();
        $this->assertTrue((bool) $user->is_admin);
        $this->assertTrue(Hash::check('a-long-test-password', $user->password));
        $this->postJson(route('login.store'), ['email' => 'ui-check@memrego.local', 'password' => 'a-long-test-password'])
            ->assertOk()->assertExactJson(['two_factor' => false]);
    }

    public function test_it_refuses_to_run_without_a_password(): void
    {
        config(['ui_check.password' => null]);

        $this->expectException(\RuntimeException::class);
        $this->seed(UiCheckSeeder::class);
    }

    public function test_the_demo_project_carries_stress_content(): void
    {
        $this->seed(UiCheckSeeder::class);

        $project = Project::where('slug', UiCheckSeeder::PROJECT_SLUG)->firstOrFail();
        $this->assertGreaterThanOrEqual(25, $project->submissions()->count());
        $this->assertGreaterThanOrEqual(15, $project->stories()->count());
        $statuses = $project->sprints()->pluck('status')->map(fn (SprintStatus $status) => $status->value)->unique()->sort()->values()->all();
        $this->assertEquals(['cancelled', 'done', 'in_progress', 'proposed', 'review'], $statuses);
        $this->assertGreaterThan(80, mb_strlen($project->stories()->orderByRaw('CHAR_LENGTH(title) DESC')->value('title')));
        $running = $project->sprints()->where('status', 'in_progress')->firstOrFail();
        $this->assertGreaterThanOrEqual(6, $running->workPackages()->count());
        $this->assertNotEmpty($project->definition_of_done);
    }

    public function test_the_ui_check_account_chats_with_two_agents_and_reruns_keep_two(): void
    {
        $this->seed(UiCheckSeeder::class);
        $this->seed(UiCheckSeeder::class);

        $owner = User::where('email', 'ui-check@memrego.local')->firstOrFail();
        $project = Project::where('slug', UiCheckSeeder::PROJECT_SLUG)->firstOrFail();
        $this->assertSame(2, $owner->tokens()->where('name', 'like', 'ui-check-%')->count());
        $this->assertSame(3, ChatMessage::where('project_id', $project->id)->count());
    }

    public function test_running_it_again_resets_only_its_own_project(): void
    {
        $other = Project::factory()->create(['slug' => 'someone-elses']);

        $this->seed(UiCheckSeeder::class);
        $this->seed(UiCheckSeeder::class);

        $this->assertSame(1, Project::where('slug', UiCheckSeeder::PROJECT_SLUG)->count());
        $this->assertSame(1, User::where('email', 'ui-check@memrego.local')->count());
        $this->assertModelExists($other);
        $this->assertSame(0, $other->submissions()->count());
    }

    public function test_it_is_not_part_of_the_default_seed(): void
    {
        $this->assertStringNotContainsString('UiCheckSeeder', file_get_contents(database_path('seeders/DatabaseSeeder.php')));
    }
}
