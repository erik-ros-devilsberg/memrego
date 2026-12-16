<?php

namespace Tests\Feature\Audit;

use App\Models\AuditEvent;
use App\Models\Installation;
use App\Models\Project;
use App\Models\User;
use App\Support\AgentToken;
use App\Support\Audit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * Admins read the audit trail, newest first, with who did it and in which
 * project. Nobody else does, and there is no way to change it.
 */
class AuditEventIndexTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['name' => 'Ada', 'is_admin' => true, 'two_factor_confirmed_at' => now()]);
    }

    private function as(User $user): Request
    {
        $request = Request::create('/');
        $request->setUserResolver(fn () => $user);

        return $request;
    }

    public function test_an_admin_reads_the_events_newest_first(): void
    {
        $admin = $this->admin();
        $project = Project::factory()->create(['name' => 'Hub']);
        $this->travelTo(now()->subHour());
        Audit::record($this->as($admin), 'member.added', $admin, ['role' => 'developer'], $project->id);
        $this->travelBack();
        Audit::record(null, 'token.minted', AgentToken::mint($admin, 'ci', [$project])->accessToken, ['name' => 'ci']);

        $rows = $this->actingAs($admin)->getJson(route('api.audit-events.index'))->assertOk()->json('data');

        $this->assertSame(['token.minted', 'member.added'], array_column($rows, 'action'));
        $this->assertNull($rows[0]['actor']);
        $this->assertSame('console', $rows[0]['actor_kind']);
        $this->assertSame(['id' => $admin->id, 'name' => 'Ada'], $rows[1]['actor']);
        $this->assertSame(['id' => $project->id, 'slug' => $project->slug, 'name' => 'Hub'], $rows[1]['project']);
        $this->assertSame(['role' => 'developer'], $rows[1]['details']);
        $this->assertSame('user', $rows[1]['subject_type']);
        $this->assertArrayHasKey('created_at', $rows[1]);
    }

    public function test_an_actor_who_is_gone_reads_as_nobody(): void
    {
        $admin = $this->admin();
        $gone = User::factory()->create();
        Audit::record($this->as($gone), 'token.revoked', $gone);
        $gone->delete();

        $row = $this->actingAs($admin)->getJson(route('api.audit-events.index'))->assertOk()->json('data.0');

        $this->assertNull($row['actor']);
        $this->assertSame($gone->id, $row['actor_id']);
    }

    public function test_a_user_subject_carries_its_name_while_it_exists(): void
    {
        $admin = $this->admin();
        $bob = User::factory()->create(['name' => 'Bob']);
        $gone = User::factory()->create(['name' => 'Gone']);
        Audit::record($this->as($admin), 'member.added', $bob);
        Audit::record($this->as($admin), 'user.deleted', $gone);
        $gone->delete();
        Audit::record(null, 'license.entered', Installation::current());

        $rows = collect($this->actingAs($admin)->getJson(route('api.audit-events.index'))->assertOk()->json('data'))->keyBy('action');

        $this->assertSame('Bob', $rows['member.added']['subject_name']);
        $this->assertNull($rows['user.deleted']['subject_name']);
        $this->assertNull($rows['license.entered']['subject_name']);
    }

    public function test_it_shows_the_latest_500(): void
    {
        $admin = $this->admin();
        AuditEvent::insert(array_map(fn (int $i) => [
            'actor_kind' => 'console', 'action' => 'user.deleted', 'subject_type' => 'user', 'subject_id' => $i,
            'details' => '{}', 'created_at' => now()->subMinutes(600 - $i),
        ], range(1, 501)));

        $rows = $this->actingAs($admin)->getJson(route('api.audit-events.index'))->assertOk()->json('data');

        $this->assertCount(500, $rows);
        $this->assertSame(501, $rows[0]['subject_id']);
    }

    public function test_nobody_else_reads_them(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => false]))
            ->getJson(route('api.audit-events.index'))
            ->assertForbidden();
    }

    public function test_a_guest_is_unauthorized(): void
    {
        $this->getJson(route('api.audit-events.index'))->assertUnauthorized();
    }
}
