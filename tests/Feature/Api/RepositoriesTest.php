<?php

namespace Tests\Feature\Api;

use App\Events\ProjectChanged;
use App\Models\Project;
use App\Models\Repository;
use App\Models\Sprint;
use App\Models\User;
use App\Models\WorkPackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A project's repositories, on the human surface: any member reads them on the
 * project row, a product owner (or admin) writes them.
 */
class RepositoriesTest extends TestCase
{
    use RefreshDatabase;

    private const NEW = ['name' => 'api', 'url' => 'git@github.com:acme/api.git'];

    private function member(string $role, Project $project): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    public function test_the_project_row_lists_its_repositories_by_name(): void
    {
        $project = Project::factory()->create();
        Repository::factory()->for($project)->create(['name' => 'web', 'url' => 'https://example.com/web.git']);
        Repository::factory()->for($project)->create(['name' => 'api']);

        $response = $this->actingAs($this->member('stakeholder', $project))->getJson(route('api.projects.show', $project))->assertOk();

        $this->assertSame(['api', 'web'], array_column($response->json('data.repositories'), 'name'));
        $response->assertJsonPath('data.repositories.1.url', 'https://example.com/web.git')
            ->assertJsonMissingPath('data.repositories.1.default_branch');
    }

    public function test_listing_projects_reads_repositories_in_one_query(): void
    {
        $user = User::factory()->create(['is_admin' => false]);
        $count = function () use ($user) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($user->fresh())->getJson(route('api.projects.index'))->assertOk();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };
        $project = Project::factory()->create();
        $project->users()->attach($user->id, ['role' => 'developer']);
        Repository::factory()->for($project)->create();
        $one = $count();

        foreach (Project::factory()->count(3)->create() as $another) {
            $another->users()->attach($user->id, ['role' => 'developer']);
            Repository::factory()->count(2)->for($another)->create();
        }

        $this->assertSame($one, $count());
    }

    public function test_a_product_owner_adds_a_repository_and_gets_the_row_back(): void
    {
        $project = Project::factory()->create();

        $this->actingAs($this->member('product-owner', $project))
            ->postJson(route('api.projects.repositories.store', $project), self::NEW)
            ->assertCreated()
            ->assertJsonPath('data.slug', $project->slug)
            ->assertJsonPath('data.repositories.0.name', 'api')
            ->assertJsonPath('data.repositories.0.url', 'git@github.com:acme/api.git');

        $this->assertSame(1, $project->repositories()->count());
    }

    public function test_an_admin_who_is_not_a_member_may_write(): void
    {
        $project = Project::factory()->create();

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->postJson(route('api.projects.repositories.store', $project), self::NEW)
            ->assertCreated();
    }

    /** @return array<string, array{string}> */
    public static function readers(): array
    {
        return ['developer' => ['developer'], 'stakeholder' => ['stakeholder']];
    }

    #[DataProvider('readers')]
    public function test_other_roles_only_read(string $role): void
    {
        $project = Project::factory()->create();
        $repository = Repository::factory()->for($project)->create();
        $user = $this->member($role, $project);

        $this->actingAs($user)->postJson(route('api.projects.repositories.store', $project), self::NEW)->assertForbidden();
        $this->actingAs($user)->patchJson(route('api.projects.repositories.update', [$project, $repository]), ['name' => 'x'])->assertForbidden();
        $this->actingAs($user)->deleteJson(route('api.projects.repositories.destroy', [$project, $repository]))->assertForbidden();
    }

    public function test_a_non_member_gets_not_found(): void
    {
        $project = Project::factory()->create();

        $this->actingAs(User::factory()->create(['is_admin' => false]))
            ->postJson(route('api.projects.repositories.store', $project), self::NEW)
            ->assertNotFound();
    }

    public function test_a_guest_is_unauthorised(): void
    {
        $this->postJson(route('api.projects.repositories.store', Project::factory()->create()), self::NEW)->assertUnauthorized();
    }

    public function test_every_field_is_required_and_a_name_is_unique_in_the_project(): void
    {
        $project = Project::factory()->create();
        Repository::factory()->for($project)->create(['name' => 'api']);
        Repository::factory()->create(['name' => 'web']);
        $owner = $this->member('product-owner', $project);
        $url = route('api.projects.repositories.store', $project);

        $this->actingAs($owner)->postJson($url, [])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'url'])->assertJsonMissingValidationErrors('default_branch');
        $this->actingAs($owner)->postJson($url, self::NEW)
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->actingAs($owner)->postJson($url, ['name' => 'web'] + self::NEW)->assertCreated();
    }

    public function test_a_product_owner_edits_a_repository_keeping_its_own_name(): void
    {
        $project = Project::factory()->create();
        $repository = Repository::factory()->for($project)->create(['name' => 'api']);

        $this->actingAs($this->member('product-owner', $project))
            ->patchJson(route('api.projects.repositories.update', [$project, $repository]), ['name' => 'api', 'url' => 'git@example.com:a/api.git'])
            ->assertOk()
            ->assertJsonPath('data.repositories.0.url', 'git@example.com:a/api.git')
            ->assertJsonMissingPath('data.repositories.0.default_branch');
    }

    public function test_a_repository_of_another_project_is_not_found(): void
    {
        $project = Project::factory()->create();
        $elsewhere = Repository::factory()->create();

        $this->actingAs($this->member('product-owner', $project))
            ->patchJson(route('api.projects.repositories.update', [$project, $elsewhere]), ['name' => 'x'])
            ->assertNotFound();
    }

    public function test_renaming_tells_the_work_packages_that_show_the_name(): void
    {
        $sprint = Sprint::factory()->create();
        $repository = Repository::factory()->for($sprint->project)->create(['name' => 'api']);
        $workPackage = WorkPackage::factory()->for($sprint)->create(['repository_id' => $repository->id]);
        $owner = $this->member('product-owner', $sprint->project);
        Event::fake([ProjectChanged::class]);

        $this->actingAs($owner)
            ->patchJson(route('api.projects.repositories.update', [$sprint->project, $repository]), ['name' => 'backend'])
            ->assertOk();

        $event = Event::dispatched(ProjectChanged::class)->first()[0];
        $told = array_map(fn ($change) => [$change['type'], $change['id']], $event->broadcastWith()['changes']);
        $this->assertContains(['project', $sprint->project->id], $told);
        $this->assertContains(['work_package', $workPackage->id], $told);
    }

    public function test_a_product_owner_removes_a_repository_without_work(): void
    {
        $project = Project::factory()->create();
        $repository = Repository::factory()->for($project)->create();

        $this->actingAs($this->member('product-owner', $project))
            ->deleteJson(route('api.projects.repositories.destroy', [$project, $repository]))
            ->assertOk()
            ->assertJsonPath('data.repositories', []);
    }

    public function test_a_repository_with_work_packages_cannot_be_removed(): void
    {
        $sprint = Sprint::factory()->create();
        $repository = Repository::factory()->for($sprint->project)->create();
        WorkPackage::factory()->for($sprint)->create(['repository_id' => $repository->id]);

        $this->actingAs($this->member('product-owner', $sprint->project))
            ->deleteJson(route('api.projects.repositories.destroy', [$sprint->project, $repository]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('repository');

        $this->assertSame(1, Repository::count());
    }
}
