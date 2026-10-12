<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\User;
use App\Notifications\ProjectInvitation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

// Adding someone to a project tells them: a new person gets a link to set a
// password, an existing user a link to the project. Changing a role, or a
// refused re-add, sends nothing. The mail is queued.
class ProjectInvitationTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->project = Project::factory()->create(['name' => 'Kopplr Werkt']);
        $this->owner = User::factory()->create(['name' => 'Ada Owner', 'is_admin' => false]);
        $this->project->users()->attach($this->owner->id, ['role' => 'product-owner']);
    }

    private function add(string $email, string $role = 'developer')
    {
        return $this->actingAs($this->owner)->postJson("/api/projects/{$this->project->slug}/members", ['email' => $email, 'role' => $role]);
    }

    public function test_a_new_person_gets_a_link_to_set_their_password(): void
    {
        $this->add('new@example.com')->assertCreated();

        $user = User::where('email', 'new@example.com')->firstOrFail();
        Notification::assertSentTo($user, ProjectInvitation::class, function (ProjectInvitation $n) use ($user) {
            $mail = $n->toMail($user);
            $text = implode(' ', array_merge($mail->introLines, $mail->outroLines));

            return str_contains($mail->subject, 'Kopplr Werkt')
                && str_contains($text, 'Ada Owner')
                && str_contains($text, 'developer')
                && str_contains($mail->actionUrl, '/reset-password/')
                && str_contains($mail->actionUrl, 'email='.urlencode('new@example.com'));
        });
    }

    public function test_an_existing_user_gets_a_link_to_the_project_and_no_password_link(): void
    {
        $existing = User::factory()->create(['email' => 'known@example.com']);

        $this->add('known@example.com', 'stakeholder')->assertCreated();

        Notification::assertSentTo($existing, ProjectInvitation::class, function (ProjectInvitation $n) use ($existing) {
            $mail = $n->toMail($existing);

            return str_ends_with($mail->actionUrl, "/projects/{$this->project->slug}")
                && ! str_contains($mail->actionUrl, 'reset-password');
        });
    }

    public function test_a_refused_re_add_sends_nothing(): void
    {
        $member = User::factory()->create(['email' => 'already@example.com']);
        $this->project->users()->attach($member->id, ['role' => 'developer']);

        $this->add('already@example.com')->assertUnprocessable();

        Notification::assertNothingSent();
    }

    public function test_changing_a_role_sends_nothing(): void
    {
        $member = User::factory()->create();
        $this->project->users()->attach($member->id, ['role' => 'developer']);

        $this->actingAs($this->owner)
            ->patchJson("/api/projects/{$this->project->slug}/members/{$member->id}", ['role' => 'stakeholder'])
            ->assertOk();

        Notification::assertNothingSent();
    }

    public function test_the_invitation_is_queued(): void
    {
        $this->assertContains(ShouldQueue::class, class_implements(ProjectInvitation::class));
    }
}
