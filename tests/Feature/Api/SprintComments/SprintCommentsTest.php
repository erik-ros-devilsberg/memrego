<?php

namespace Tests\Feature\Api\SprintComments;

use App\Actions\Tokens\RenameAgentToken;
use App\Events\ProjectChanged;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintComment;
use App\Models\SprintStatus;
use App\Models\User;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A sprint's comments work as a story's, for whoever sees sprints: product
 * owners, developers and their agents. A stakeholder sees no sprint, so no
 * comments on one either.
 */
class SprintCommentsTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private Sprint $sprint;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->sprint = Sprint::factory()->create(['project_id' => $this->project->id, 'status' => SprintStatus::IN_PROGRESS]);
    }

    private function member(string $role): User
    {
        $user = User::factory()->create(['is_admin' => false, 'two_factor_confirmed_at' => now()]);
        $this->project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true, 'two_factor_confirmed_at' => now()]);
    }

    private function commentBy(?User $author, string $body = 'A thought'): SprintComment
    {
        return $this->sprint->comments()->create(['user_id' => $author?->id, 'body' => $body]);
    }

    private function url(string $action, ?SprintComment $comment = null): string
    {
        return route("api.projects.sprints.comments.{$action}", array_filter([
            'project' => $this->project->slug, 'sprint' => $this->sprint->slug, 'comment' => $comment?->id,
        ]));
    }

    private function asAgent(User $user, string $name = 'Builder'): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.AgentToken::mint($user, $name, [$this->project])->plainTextToken);
    }

    private function agentUrl(): string
    {
        return "/api/agent/v1/projects/{$this->project->slug}/sprints/{$this->sprint->slug}/comments";
    }

    /** @return array<string, array{string}> */
    public static function team(): array
    {
        return ['developer' => ['developer'], 'product-owner' => ['product-owner']];
    }

    #[DataProvider('team')]
    public function test_the_team_adds_a_comment_and_the_sprint_comes_back_with_its_count(string $role): void
    {
        Event::fake([ProjectChanged::class]);
        $user = $this->member($role);

        $this->actingAs($user)->postJson($this->url('store'), ['body' => 'Half way'])
            ->assertCreated()
            ->assertJsonPath('data.body', 'Half way')
            ->assertJsonPath('data.author.id', $user->id)
            ->assertJsonPath('data.agent', null)
            ->assertJsonPath('data.can.update', true)
            ->assertJsonPath('sprint.slug', $this->sprint->slug)
            ->assertJsonPath('sprint.comment_count', 1);

        Event::assertDispatchedTimes(ProjectChanged::class, 1);
        $event = Event::dispatched(ProjectChanged::class)->first()[0];
        $told = array_map(fn ($change) => [$change['type'], $change['id']], $event->broadcastWith()['changes']);
        $this->assertContains(['sprint', $this->sprint->id], $told);
    }

    public function test_lists_newest_first_with_what_the_viewer_may_do(): void
    {
        $dev = $this->member('developer');
        $this->commentBy(null, 'From someone gone');
        $this->commentBy($dev, 'Mine');

        $this->actingAs($dev)->getJson($this->url('index'))
            ->assertOk()
            ->assertJsonPath('data.0.body', 'Mine')
            ->assertJsonPath('data.0.can', ['update' => true, 'delete' => true])
            ->assertJsonPath('data.1.author', null)
            ->assertJsonPath('data.1.can', ['update' => false, 'delete' => false]);
        $this->getJson("/api/projects/{$this->project->slug}/sprints")->assertOk()->assertJsonPath('data.0.comment_count', 2);
    }

    public function test_a_stakeholder_sees_no_sprint_so_no_comments(): void
    {
        $stakeholder = $this->member('stakeholder');

        $this->actingAs($stakeholder)->getJson($this->url('index'))->assertForbidden();
        $this->postJson($this->url('store'), ['body' => 'Hi'])->assertForbidden();
        $this->asAgent($stakeholder)->getJson($this->agentUrl())->assertForbidden();
        $this->assertDatabaseCount('sprint_comments', 0);
    }

    public function test_a_guest_and_an_outsider_are_kept_out(): void
    {
        $this->getJson($this->url('index'))->assertUnauthorized();
        $this->actingAs(User::factory()->create(['is_admin' => false, 'two_factor_confirmed_at' => now()]))
            ->getJson($this->url('index'))->assertNotFound();
    }

    public function test_only_the_author_edits(): void
    {
        $author = $this->member('developer');
        $comment = $this->commentBy($author);

        $this->actingAs($this->admin())->patchJson($this->url('update', $comment), ['body' => 'Not yours'])->assertForbidden();
        $this->actingAs($author)->patchJson($this->url('update', $comment), ['body' => 'Sharper'])
            ->assertOk()
            ->assertJsonPath('data.body', 'Sharper')
            ->assertJsonPath('data.edited', true)
            ->assertJsonPath('sprint.comment_count', 1);
    }

    public function test_the_author_a_product_owner_or_an_admin_deletes(): void
    {
        $author = $this->member('developer');
        $comment = $this->commentBy($author);
        $this->actingAs($this->member('developer'))->deleteJson($this->url('destroy', $comment))->assertForbidden();

        foreach ([$author, $this->member('product-owner'), $this->admin()] as $user) {
            $this->actingAs($user)->deleteJson($this->url('destroy', $this->commentBy($author)))
                ->assertOk()
                ->assertJsonPath('sprint.comment_count', 1);
        }
    }

    public function test_a_body_is_required_and_bounded(): void
    {
        $this->actingAs($this->member('developer'));

        $this->postJson($this->url('store'), ['body' => '  '])->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->postJson($this->url('store'), ['body' => str_repeat('a', 2001)])->assertUnprocessable()->assertJsonValidationErrors('body');
    }

    public function test_a_closed_sprint_still_shows_its_comments(): void
    {
        $this->commentBy($this->member('developer'), 'Well done');
        $this->sprint->update(['status' => SprintStatus::DONE]);

        $this->actingAs($this->member('developer'))->getJson($this->url('index'))->assertOk()->assertJsonPath('data.0.body', 'Well done');
    }

    public function test_an_agent_reads_and_adds_under_its_own_name(): void
    {
        $dev = $this->member('developer');
        $this->commentBy($dev, 'First');

        $this->asAgent($dev, 'Reviewer')->postJson($this->agentUrl(), ['body' => 'All packages done'])
            ->assertCreated()
            ->assertJsonPath('data.agent', 'Reviewer')
            ->assertJsonPath('data.author.id', $dev->id)
            ->assertJsonMissingPath('data.can');
        $this->getJson($this->agentUrl())->assertOk()->assertJsonCount(2, 'data');
        $this->getJson("/api/agent/v1/projects/{$this->project->slug}/sprints/{$this->sprint->slug}")
            ->assertOk()->assertJsonPath('data.comment_count', 2);
    }

    public function test_renaming_the_agent_renames_it_on_its_comments(): void
    {
        $token = AgentToken::mint($this->member('developer'), 'Old', [$this->project])->accessToken;
        $comment = $this->sprint->comments()->create(['token_id' => $token->id, 'agent_name' => 'Old', 'body' => 'x']);

        app(RenameAgentToken::class)->handle($token, 'New');

        $this->assertSame('New', $comment->refresh()->agent_name);
    }
}
