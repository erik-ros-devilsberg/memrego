<?php

namespace Tests\Feature\Audit;

use App\Models\AuditEvent;
use App\Models\Project;
use App\Models\User;
use App\Support\AgentToken;
use App\Support\Audit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use LogicException;
use Tests\TestCase;

/**
 * Security actions leave a trace: one append-only `audit_events` row per
 * action, with who did it (and through what: a session, a token or the
 * console), what, to which subject, in which project, and when.
 */
class AuditRecorderTest extends TestCase
{
    use RefreshDatabase;

    private function requestAs(User $user): Request
    {
        $request = Request::create('/');
        $request->setUserResolver(fn () => $user);

        return $request;
    }

    public function test_a_session_action_records_the_user_and_the_subject(): void
    {
        $actor = User::factory()->create();
        $project = Project::factory()->create();

        Audit::record($this->requestAs($actor), 'project.renamed', $project, ['from' => 'old'], $project->id);

        $event = AuditEvent::sole();
        $this->assertSame($actor->id, $event->actor_id);
        $this->assertSame('session', $event->actor_kind);
        $this->assertNull($event->token_id);
        $this->assertSame('project.renamed', $event->action);
        $this->assertSame('project', $event->subject_type);
        $this->assertSame($project->id, $event->subject_id);
        $this->assertSame($project->id, $event->project_id);
        $this->assertSame(['from' => 'old'], $event->details);
        $this->assertNotNull($event->created_at);
    }

    public function test_a_token_action_records_the_token(): void
    {
        $actor = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($actor->id, ['role' => 'developer']);
        $token = AgentToken::mint($actor, 'agent', [$project])->accessToken;
        $actor->withAccessToken($token);

        Audit::record($this->requestAs($actor), 'token.minted', $token);

        $event = AuditEvent::sole();
        $this->assertSame('token', $event->actor_kind);
        $this->assertSame($token->id, $event->token_id);
        $this->assertSame('personal_access_token', $event->subject_type);
    }

    public function test_a_console_action_has_no_actor(): void
    {
        $user = User::factory()->create();

        Audit::record(null, 'user.deleted', $user);

        $event = AuditEvent::sole();
        $this->assertNull($event->actor_id);
        $this->assertSame('console', $event->actor_kind);
    }

    public function test_an_event_cannot_be_changed(): void
    {
        Audit::record(null, 'user.deleted', User::factory()->create());
        $event = AuditEvent::sole();

        $this->expectException(LogicException::class);
        $event->action = 'something.else';
        $event->save();
    }

    public function test_an_event_cannot_be_deleted(): void
    {
        Audit::record(null, 'user.deleted', User::factory()->create());

        try {
            AuditEvent::sole()->delete();
            $this->fail('Deleting an audit event must throw.');
        } catch (LogicException) {
            $this->assertSame(1, AuditEvent::count());
        }
    }
}
