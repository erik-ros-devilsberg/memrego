<?php

namespace Tests\Feature\Audit;

use App\Models\AuditEvent;
use App\Models\Installation;
use App\Models\Project;
use App\Models\User;
use App\Support\AgentToken;
use App\Support\LicenseCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Each security action records one audit event, with the actor, the subject
 * and the project: tokens minted and revoked, members added, re-roled and
 * removed, users deleted, and the license entered, paid and removed.
 */
class AuditedActionsTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->project = Project::factory()->create();
        $this->owner = User::factory()->create(['is_admin' => true, 'two_factor_confirmed_at' => now()]);
        $this->project->users()->attach($this->owner->id, ['role' => 'product-owner']);
    }

    private function member(string $role = 'developer'): User
    {
        $user = User::factory()->create(['two_factor_confirmed_at' => now()]);
        $this->project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function assertRecorded(string $action, string $subjectType, int $subjectId, ?int $actorId, array $details = []): AuditEvent
    {
        $event = AuditEvent::where('action', $action)->sole();
        $this->assertSame($subjectType, $event->subject_type);
        $this->assertSame($subjectId, $event->subject_id);
        $this->assertSame($actorId, $event->actor_id);
        foreach ($details as $key => $value) {
            $this->assertSame($value, $event->details[$key] ?? null, "details.{$key}");
        }

        return $event;
    }

    public function test_minting_a_token_in_the_dashboard(): void
    {
        $id = $this->actingAs($this->owner)
            ->postJson(route('api.projects.tokens.store', $this->project), ['name' => 'laptop', 'password' => 'password'])
            ->assertCreated()
            ->json('data.id');

        $event = $this->assertRecorded('token.minted', 'personal_access_token', $id, $this->owner->id, ['name' => 'laptop']);
        $this->assertSame('session', $event->actor_kind);
        $this->assertSame($this->project->id, $event->project_id);
        $this->assertStringNotContainsString('memrego_', json_encode($event->details));
    }

    public function test_minting_a_token_from_the_console(): void
    {
        $this->artisan('agent:token', ['email' => $this->owner->email, '--project' => [$this->project->slug], '--name' => 'ci'])
            ->assertSuccessful();

        $token = $this->owner->tokens()->sole();
        $event = $this->assertRecorded('token.minted', 'personal_access_token', $token->id, null, ['name' => 'ci', 'owner_id' => $this->owner->id]);
        $this->assertSame('console', $event->actor_kind);
    }

    public function test_revoking_a_token(): void
    {
        $token = AgentToken::mint($this->owner, 'old', [$this->project])->accessToken;

        $this->actingAs($this->owner)
            ->deleteJson(route('api.projects.tokens.destroy', [$this->project, $token->id]))
            ->assertNoContent();

        $event = $this->assertRecorded('token.revoked', 'personal_access_token', $token->id, $this->owner->id, ['name' => 'old', 'owner_id' => $this->owner->id]);
        $this->assertSame($this->project->id, $event->project_id);
    }

    public function test_adding_a_member(): void
    {
        $this->actingAs($this->owner)
            ->postJson(route('api.projects.members.store', $this->project), ['email' => 'new@example.com', 'role' => 'developer'])
            ->assertCreated();

        $added = User::where('email', 'new@example.com')->sole();
        $event = $this->assertRecorded('member.added', 'user', $added->id, $this->owner->id, ['role' => 'developer']);
        $this->assertSame($this->project->id, $event->project_id);
    }

    public function test_changing_a_members_role(): void
    {
        $developer = $this->member();

        $this->actingAs($this->owner)
            ->patchJson(route('api.projects.members.update', [$this->project, $developer]), ['role' => 'stakeholder'])
            ->assertOk();

        $this->assertRecorded('member.role_changed', 'user', $developer->id, $this->owner->id, ['from' => 'developer', 'to' => 'stakeholder']);
    }

    public function test_removing_a_member(): void
    {
        $developer = $this->member();

        $this->actingAs($this->owner)
            ->deleteJson(route('api.projects.members.destroy', [$this->project, $developer]))
            ->assertNoContent();

        $this->assertRecorded('member.removed', 'user', $developer->id, $this->owner->id, ['role' => 'developer']);
    }

    public function test_deleting_a_user_keeps_only_the_id(): void
    {
        $developer = $this->member();
        AgentToken::mint($developer, 'agent', [$this->project]);

        $this->actingAs($this->owner)->deleteJson(route('api.users.destroy', $developer))->assertNoContent();

        $event = $this->assertRecorded('user.deleted', 'user', $developer->id, $this->owner->id, ['tokens_revoked' => 1]);
        $this->assertStringNotContainsString($developer->email, json_encode($event->details));
    }

    public function test_the_license_entered_paid_and_removed(): void
    {
        $code = LicenseCode::make(today()->toImmutable()->addMonth());
        $installation = fn () => Installation::current()->id;

        $this->actingAs($this->owner)->putJson(route('api.installation.license.update'), ['code' => $code])->assertOk();
        $this->assertRecorded('license.entered', 'installation', $installation(), $this->owner->id, [
            'expires_on' => today()->addMonth()->toDateString(),
        ]);

        $this->actingAs($this->owner)->postJson(route('api.installation.license.payment'))->assertCreated();
        $this->assertRecorded('license.paid', 'installation', $installation(), $this->owner->id, [
            'expires_on' => today()->addMonth()->addYear()->toDateString(),
        ]);

        $this->actingAs($this->owner)->deleteJson(route('api.installation.license.destroy'))->assertOk();
        $this->assertRecorded('license.removed', 'installation', $installation(), $this->owner->id);

        $this->assertStringNotContainsString('DBADB-', AuditEvent::pluck('details')->toJson());
    }
}
