<?php

namespace App\Actions\Tokens;

use App\Events\ChatChanged;
use App\Events\ProjectChanged;
use App\Models\ChatMessage;
use App\Models\Milestone;
use App\Models\MilestoneComment;
use App\Models\Project;
use App\Models\Roadmap;
use App\Models\RoadmapComment;
use App\Models\Sprint;
use App\Models\SprintComment;
use App\Models\StoryComment;
use App\Models\Submission;
use App\Models\SubmissionComment;
use App\Models\UserStory;
use App\Models\WorkPackage;
use App\Models\WorkPackageComment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Rename an agent token, which is the agent's name. The agent's earlier chat
 * messages and comments take the new name: each comment's owner is touched (a
 * comment change is a change to its owner, so open threads reload) and told
 * in one notification per project, and each project whose chat changed is
 * told once. Run inside the caller's transaction.
 */
final class RenameAgentToken
{
    public function handle(PersonalAccessToken $token, string $name): void
    {
        $token->forceFill(['name' => $name])->save();

        $messages = ChatMessage::query()->where('token_id', $token->id)->get();
        $messages->each(fn (ChatMessage $message) => $message->update(['agent_name' => $name]));
        $chats = $messages->pluck('project_id')->unique();

        $owners = collect([
            ...$this->rename(StoryComment::class, UserStory::query(), 'user_story_id', $token, $name),
            ...$this->rename(SubmissionComment::class, Submission::query(), 'submission_id', $token, $name),
            ...$this->rename(SprintComment::class, Sprint::query(), 'sprint_id', $token, $name),
            ...$this->rename(WorkPackageComment::class, WorkPackage::query()->with('sprint'), 'work_package_id', $token, $name),
            ...$this->rename(RoadmapComment::class, Roadmap::query(), 'roadmap_id', $token, $name),
            ...$this->rename(MilestoneComment::class, Milestone::query()->with('roadmap'), 'milestone_id', $token, $name),
        ]);
        $owners->each(fn (Model $owner) => $owner->touch());

        $byProject = $owners->groupBy(fn (Model $owner) => $this->projectId($owner));
        foreach (Project::query()->findMany($byProject->keys()->merge($chats)->unique()) as $project) {
            ProjectChanged::send($project, $byProject->get($project->id, collect()));
            if ($chats->contains($project->id)) {
                DB::afterCommit(fn () => ChatChanged::send($project));
            }
        }
    }

    /**
     * Rename the token's comments in one table and return their owners.
     *
     * @template TOwner of Model
     *
     * @param  class-string<Model>  $comments
     * @param  Builder<TOwner>  $owners
     * @return Collection<int, TOwner>
     */
    private function rename(string $comments, Builder $owners, string $foreignKey, PersonalAccessToken $token, string $name): Collection
    {
        $written = $comments::query()->where('token_id', $token->id)->get();
        $written->each(fn (Model $comment) => $comment->update(['agent_name' => $name]));

        return $owners->whereIn('id', $written->pluck($foreignKey)->unique())->get()->toBase();
    }

    private function projectId(Model $owner): int
    {
        return match (true) {
            $owner instanceof WorkPackage => $owner->sprint->project_id,
            $owner instanceof Milestone => $owner->roadmap->project_id,
            default => (int) $owner->getAttribute('project_id'),
        };
    }
}
