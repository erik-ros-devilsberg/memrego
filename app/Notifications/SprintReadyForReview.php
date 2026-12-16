<?php

namespace App\Notifications;

use App\Jobs\Middleware\DropWhenStale;
use App\Models\Sprint;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a product owner who is not in the app that a sprint is ready for
 * review: theirs to accept story by story and close. Those in the app see it
 * pushed live instead. Queued, so a mail failure never fails the sprint.
 */
class SprintReadyForReview extends Notification implements ShouldQueue
{
    use Queueable;

    /** An email about something deleted since has nothing left to say: no failure. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public Sprint $sprint) {}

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

    public function toMail(object $notifiable): MailMessage
    {
        $project = $this->sprint->project;

        return (new MailMessage)
            ->subject("Sprint {$this->sprint->name} is ready for review")
            ->line("The sprint {$this->sprint->name} in {$project->name} is ready for review.")
            ->line('Accept each finished story against the Definition of Done, then close the sprint.')
            ->action('Open the sprint', url("/projects/{$project->slug}/sprints/{$this->sprint->slug}"));
    }
}
