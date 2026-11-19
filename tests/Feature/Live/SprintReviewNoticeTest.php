<?php

namespace Tests\Feature\Live;

use App\Live\Presence;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\User;
use App\Notifications\SprintReadyForReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

// A sprint ready for review is for its product owners to accept. Those in the
// app (an open connection on their own channel) already see it pushed; the
// others get an email instead.
class SprintReviewNoticeTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private Sprint $sprint;

    /** Who has an open connection: a list of user ids to set per test. */
    private Presence $presence;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->project = Project::factory()->create(['name' => 'Kopplr Werkt']);
        $this->sprint = Sprint::factory()->create(['project_id' => $this->project->id, 'status' => 'in_progress', 'name' => 'Calm']);
        $this->presence = new class extends Presence
        {
            public array $online = [];

            public function isOnline(User $user): bool
            {
                return in_array($user->id, $this->online, true);
            }
        };
        $this->app->instance(Presence::class, $this->presence);
    }

    private function member(string $role): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $this->project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    public function test_product_owners_not_in_the_app_get_an_email(): void
    {
        $away = $this->member('product-owner');
        $here = $this->member('product-owner');
        $developer = $this->member('developer');
        $this->presence->online = [$here->id];

        $this->actingAs($developer)
            ->patchJson("/api/projects/{$this->project->slug}/sprints/{$this->sprint->slug}", ['status' => 'review'])
            ->assertOk();

        Notification::assertSentTo($away, SprintReadyForReview::class, function (SprintReadyForReview $notice) use ($away) {
            $mail = $notice->toMail($away);

            return str_contains($mail->subject, 'Calm')
                && str_ends_with($mail->actionUrl, "/projects/{$this->project->slug}/sprints/{$this->sprint->slug}");
        });
        Notification::assertNotSentTo($here, SprintReadyForReview::class);
        Notification::assertNotSentTo($developer, SprintReadyForReview::class);
    }

    public function test_no_email_for_any_other_status(): void
    {
        $owner = $this->member('product-owner');

        $developer = $this->member('developer');
        $sprint = "/api/projects/{$this->project->slug}/sprints/{$this->sprint->slug}";
        $this->actingAs($developer)->patchJson($sprint, ['name' => 'Renamed'])->assertOk();
        $this->actingAs($owner)->patchJson($sprint, ['status' => 'cancelled'])->assertOk();

        Notification::assertNothingSent();
    }

    public function test_presence_counts_nobody_as_online_when_the_push_server_cannot_be_asked(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
            'broadcasting.connections.reverb.options.host' => '127.0.0.1',
            'broadcasting.connections.reverb.options.port' => 1,
            'broadcasting.connections.reverb.options.scheme' => 'http',
            'broadcasting.connections.reverb.options.useTLS' => false,
        ]);

        $this->assertFalse((new Presence)->isOnline(User::factory()->create()));
    }
}
