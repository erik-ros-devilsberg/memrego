<?php

namespace Tests\Feature\Api\RoadmapComments;

use App\Models\Milestone;
use App\Models\Project;
use App\Models\Roadmap;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Shared fixtures for the roadmap and milestone comment tests, split by action.
 * Each test runs for both owners through the `owners` data provider.
 */
trait RoadmapCommentHelpers
{
    private Project $project;

    private Roadmap $roadmap;

    private Milestone $milestone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->roadmap = Roadmap::factory()->for($this->project)->create();
        $this->milestone = Milestone::factory()->for($this->roadmap)->create();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function owners(): array
    {
        return ['roadmap' => ['roadmap'], 'milestone' => ['milestone']];
    }

    private function owner(string $type): Model
    {
        return $type === 'roadmap' ? $this->roadmap : $this->milestone;
    }

    private function member(string $role): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $this->project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function commentBy(User $author, string $type, string $body = 'A thought'): Model
    {
        return $this->owner($type)->comments()->create(['user_id' => $author->id, 'body' => $body]);
    }

    private function url(string $type, ?Model $comment = null): string
    {
        $params = ['project' => $this->project->slug, $type => $this->owner($type)->id];

        return $comment === null
            ? route("api.projects.{$type}s.comments.index", $params)
            : route("api.projects.{$type}s.comments.update", $params + ['comment' => $comment->id]);
    }

    /** Where the owner's comment count sits in the roadmap row a write answers. */
    private function countPath(string $type): string
    {
        return $type === 'roadmap' ? 'roadmap.comment_count' : 'roadmap.milestones.0.comment_count';
    }
}
