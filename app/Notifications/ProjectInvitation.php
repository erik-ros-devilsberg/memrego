<?php

namespace App\Notifications;

use App\Jobs\Middleware\DropWhenStale;
use App\Models\Project;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells someone they were added to a project: by whom, in which role, and
 * where to go. Someone without a password yet (a new invitee) gets a link to
 * set one (a password-reset token, so it expires); everyone else a link to the
 * project. Queued, so a mail failure never fails adding the member.
 */
class ProjectInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    /** An email about something deleted since has nothing left to say: no failure. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public Project $project,
        public string $role,
        public User $inviter,
        public ?string $passwordToken = null,
    ) {}

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new DropWhenStale];
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $role = str_replace('-', ' ', $this->role);
        $mail = (new MailMessage)
            ->subject("You were added to {$this->project->name}")
            ->line("{$this->inviter->name} added you to {$this->project->name} as {$role}.");

        if ($this->passwordToken) {
            return $mail
                ->line('Choose a password to sign in.')
                ->action('Set your password', route('password.reset', $this->passwordToken).'?email='.urlencode($notifiable->email))
                ->line('The link expires; ask for a new one from the sign-in screen if it has.');
        }

        return $mail->action('Open the project', url("/projects/{$this->project->slug}"));
    }
}
