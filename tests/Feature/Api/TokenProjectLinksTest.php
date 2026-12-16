<?php

namespace Tests\Feature\Api;

use App\Models\AuditEvent;
use App\Models\Project;
use App\Models\User;
use App\Support\AgentToken;
use App\Support\TokenScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * One token across projects: its owner links it to their projects, lists, renames
 * and revokes it; a product owner only takes it off their own project.
 */
class TokenProjectLinksTest extends TestCase
{
    use RefreshDatabase;

    private Project $a;

    private Project $b;

    private User $dev;

    private PersonalAccessToken $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = Project::factory()->create(['slug' => 'alpha', 'name' => 'Alpha']);
        $this->b = Project::factory()->create(['slug' => 'beta', 'name' => 'Beta']);
        $this->dev = $this->person();
        $this->join($this->dev, $this->a, 'developer');
        $this->join($this->dev, $this->b, 'developer');
        $this->token = AgentToken::mint($this->dev, 'Laptop', [$this->a])->accessToken;
    }

    private function person(bool $admin = false): User
    {
        return User::factory()->create(['is_admin' => $admin, 'two_factor_confirmed_at' => now()]);
    }

    private function join(User $user, Project $project, string $role): User
    {
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function link(Project $project): string
    {
        return "/api/projects/{$project->slug}/tokens/{$this->token->id}";
    }

    // --- The owner's own list ---

    public function test_a_person_lists_only_their_own_tokens_with_projects_and_settings(): void
    {
        TokenScope::add($this->token, $this->b);
        TokenScope::setHumanSendsToReview($this->token, $this->b, false);
        $other = $this->join($this->person(), $this->a, 'product-owner');
        AgentToken::mint($other, 'Theirs', [$this->a]);
        AgentToken::mint($this->dev, 'Without projects', []);

        $rows = $this->actingAs($this->dev)->getJson('/api/tokens')->assertOk()->assertJsonCount(2, 'data')->json('data');
        $byName = array_column($rows, null, 'name');

        $this->assertSame([
            ['slug' => 'alpha', 'name' => 'Alpha', 'human_sends_to_review' => true],
            ['slug' => 'beta', 'name' => 'Beta', 'human_sends_to_review' => false],
        ], $byName['Laptop']['projects']);
        $this->assertSame([], $byName['Without projects']['projects']);
    }

    // --- Creating, with its projects ---

    public function test_a_person_creates_a_token_for_the_projects_they_pick(): void
    {
        $response = $this->actingAs($this->dev)->postJson('/api/tokens', [
            'name' => 'Desktop', 'description' => 'At home', 'password' => 'password', 'projects' => ['beta', 'alpha'],
        ])->assertCreated()->assertJsonPath('data.description', 'At home');

        $this->assertSame(['alpha', 'beta'], array_column($response->json('data.projects'), 'slug'));
        $token = PersonalAccessToken::where('name', 'Desktop')->sole();
        $this->assertTrue($token->tokenable->is($this->dev));
        $event = AuditEvent::where('action', 'token.minted')->sole();
        $this->assertSame([$this->a->id, $this->b->id], $event->details['projects']);

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$response->json('data.plain_text_token'))
            ->getJson('/api/agent/v1/projects/beta/stories')->assertOk();
    }

    public function test_creating_needs_a_name_the_password_and_projects_one_can_reach(): void
    {
        $archived = Project::factory()->create(['slug' => 'old', 'status' => 'archived']);
        $this->join($this->dev, $archived, 'developer');
        Project::factory()->create(['slug' => 'not-mine']);
        $valid = ['name' => 'x', 'password' => 'password', 'projects' => ['alpha']];

        foreach ([
            'name' => ['name' => ''],
            'password' => ['password' => 'wrong'],
            'projects' => ['projects' => []],
        ] as $field => $change) {
            $this->actingAs($this->dev)->postJson('/api/tokens', $change + $valid)
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        foreach (['not-mine', 'made-up', 'old'] as $slug) {
            $this->actingAs($this->dev)->postJson('/api/tokens', ['projects' => ['alpha', $slug]] + $valid)
                ->assertUnprocessable()->assertJsonValidationErrors('projects');
        }

        $this->assertSame(1, $this->dev->tokens()->count());
    }

    // --- Linking ---

    public function test_the_owner_links_their_token_to_another_project(): void
    {
        $this->actingAs($this->dev)->putJson($this->link($this->b))
            ->assertOk()
            ->assertJsonPath('data.human_sends_to_review', true);

        $this->assertSame([$this->a->id, $this->b->id], TokenScope::projectIds($this->token));
        $event = AuditEvent::where('action', 'token.project_added')->sole();
        $this->assertSame($this->b->id, $event->project_id);
    }

    public function test_linking_again_keeps_the_setting_and_records_nothing(): void
    {
        TokenScope::setHumanSendsToReview($this->token, $this->a, false);

        $this->actingAs($this->dev)->putJson($this->link($this->a))
            ->assertOk()
            ->assertJsonPath('data.human_sends_to_review', false);

        $this->assertSame(0, AuditEvent::where('action', 'token.project_added')->count());
    }

    public function test_the_owner_cannot_link_to_a_project_they_are_not_on(): void
    {
        $this->actingAs($this->dev)->putJson($this->link(Project::factory()->create()))->assertNotFound();

        $this->assertSame([$this->a->id], TokenScope::projectIds($this->token));
    }

    public function test_nobody_links_someone_elses_token(): void
    {
        foreach ([$this->join($this->person(), $this->b, 'product-owner'), $this->person(admin: true)] as $actor) {
            $this->actingAs($actor)->putJson($this->link($this->b))->assertForbidden();
        }

        $this->assertSame([$this->a->id], TokenScope::projectIds($this->token));
    }

    public function test_an_admin_links_their_own_token_to_any_project(): void
    {
        $admin = $this->person(admin: true);
        $token = AgentToken::mint($admin, 'Admin', [])->accessToken;

        $this->actingAs($admin)->putJson("/api/projects/beta/tokens/{$token->id}")->assertOk();

        $this->assertSame([$this->b->id], TokenScope::projectIds($token));
    }

    // --- The setting, per project ---

    public function test_the_setting_changes_on_one_project_only(): void
    {
        TokenScope::add($this->token, $this->b);

        $this->actingAs($this->dev)->patchJson($this->link($this->b), ['human_sends_to_review' => false])
            ->assertOk()
            ->assertJsonPath('data.human_sends_to_review', false);

        $this->assertTrue(TokenScope::humanSendsToReview($this->token, $this->a));
    }

    // --- Taking a token off a project ---

    public function test_owner_product_owner_and_admin_take_the_token_off_one_project(): void
    {
        $actors = [$this->dev, $this->join($this->person(), $this->b, 'product-owner'), $this->person(admin: true)];

        foreach ($actors as $actor) {
            TokenScope::add($this->token, $this->b);
            $this->actingAs($actor)->deleteJson($this->link($this->b))->assertNoContent();
            $this->assertSame([$this->a->id], TokenScope::projectIds($this->token));
        }

        $this->assertSame(3, AuditEvent::where('action', 'token.project_removed')->where('project_id', $this->b->id)->count());
    }

    public function test_developers_and_stakeholders_do_not_take_off_someone_elses_token(): void
    {
        foreach (['developer', 'stakeholder'] as $role) {
            $this->actingAs($this->join($this->person(), $this->a, $role))
                ->deleteJson($this->link($this->a))->assertForbidden();
        }

        $this->assertSame([$this->a->id], TokenScope::projectIds($this->token));
    }

    public function test_a_token_taken_off_its_last_project_stays_with_its_owner(): void
    {
        $this->actingAs($this->dev)->deleteJson($this->link($this->a))->assertNoContent();

        $this->getJson('/api/tokens')->assertOk()->assertJsonPath('data.0.projects', []);
    }

    // --- Revoking the whole token ---

    public function test_the_owner_or_an_admin_revokes_the_whole_token(): void
    {
        $second = AgentToken::mint($this->dev, 'Second', [$this->a, $this->b])->accessToken;

        $this->actingAs($this->dev)->deleteJson("/api/tokens/{$this->token->id}")->assertNoContent();
        $this->actingAs($this->person(admin: true))->deleteJson("/api/tokens/{$second->id}")->assertNoContent();

        $this->assertSame(0, PersonalAccessToken::count());
        $this->assertSame(2, AuditEvent::where('action', 'token.revoked')->count());
    }

    public function test_nobody_else_revokes_the_whole_token(): void
    {
        foreach (['product-owner', 'developer', 'stakeholder'] as $role) {
            $this->actingAs($this->join($this->person(), $this->a, $role))
                ->deleteJson("/api/tokens/{$this->token->id}")->assertForbidden();
        }

        $this->assertNotNull($this->token->fresh());
    }

    public function test_the_can_hints_follow_the_rules(): void
    {
        $owner = ['configure' => true, 'remove' => true, 'rename' => true, 'revoke' => true];
        $none = array_fill_keys(array_keys($owner), false);
        $po = $this->join($this->person(), $this->a, 'product-owner');

        foreach ([[$this->dev, $owner], [$po, ['remove' => true] + $none], [$this->person(admin: true), ['remove' => true, 'revoke' => true] + $none]] as [$actor, $can]) {
            $row = $this->actingAs($actor)->getJson('/api/projects/alpha/tokens')->assertOk()->json('data.0.can');
            $this->assertEquals($can, $row);
        }
    }
}
