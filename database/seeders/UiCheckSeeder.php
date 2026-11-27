<?php

namespace Database\Seeders;

use App\Models\ChatMessage;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\StoryComment;
use App\Models\Submission;
use App\Models\User;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use App\Models\WorkPackage;
use App\Support\AgentToken;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The account and demo project `npm run shots` looks at: an admin to sign in
 * with, and a project full of stress content (long titles and names, many
 * requests and stories, sprints in every status, work packages, comments).
 * Run it on purpose (`php artisan db:seed --class=UiCheckSeeder`); it is not
 * part of the default seed. A rerun resets only its own user and project.
 */
class UiCheckSeeder extends Seeder
{
    public const PROJECT_SLUG = 'ui-check-demo';

    private const LONG = 'and keeps going well past the width of a phone so that wrapping, ellipsis and overflow all get exercised';

    public function run(): void
    {
        $password = config('ui_check.password');
        if (! $password) {
            throw new RuntimeException('Set UI_CHECK_PASSWORD in .env before running UiCheckSeeder.');
        }

        DB::transaction(function () use ($password) {
            $admin = User::updateOrCreate(
                ['email' => config('ui_check.email')],
                ['name' => 'UI Check Administrator With A Rather Long Name', 'password' => Hash::make($password), 'is_admin' => true],
            );
            $developer = User::updateOrCreate(
                ['email' => 'ui-check-developer@memrego.local'],
                ['name' => 'Developer Maximilian Van Der Berg-Oosterhuis', 'password' => Hash::make(Str::random(40))],
            );

            Project::where('slug', self::PROJECT_SLUG)->first()?->delete();
            $project = Project::create([
                'slug' => self::PROJECT_SLUG,
                'name' => 'UI check: a demo project with a deliberately long name',
                'description' => 'Stress content for screenshots: long titles '.self::LONG.'.',
                'status' => 'active',
                'module_tags' => ['api', 'sprints', 'settings'],
                'definition_of_done' => [
                    'Tests pass, including a test for every acceptance criterion',
                    'docs/system.md describes what changed',
                    'Checked at phone and desktop width',
                ],
            ]);
            $project->users()->attach($admin->id, ['role' => 'product-owner']);
            $project->repositories()->create(['name' => 'api', 'url' => 'git@example.com:ui-check/api.git']);
            $project->repositories()->create(['name' => 'dashboard-with-a-rather-long-repository-name', 'url' => 'https://example.com/ui-check/dashboard-with-a-rather-long-repository-name-that-keeps-going.git']);
            $project->users()->attach($developer->id, ['role' => 'developer']);

            $stories = $this->stories($project, $admin);
            $this->sprints($project, $admin, $developer, $stories);
            $this->requests($project, $admin, $stories);
            $this->chats($project, $admin);
        });
    }

    /**
     * Two agent tokens of the UI-check account on the demo project, and the
     * project's chat with both agents and the account in it, with long lines.
     */
    private function chats(Project $project, User $owner): void
    {
        $owner->tokens()->where('name', 'like', 'ui-check-%')->delete();
        $builder = AgentToken::mint($owner, 'ui-check-builder-agent-with-a-rather-long-name', [$project])->accessToken;
        $reviewer = AgentToken::mint($owner, 'ui-check-reviewer', [$project])->accessToken;

        foreach ([
            [$builder, 'Claimed work package 3 and started it. '.self::LONG],
            [null, 'Skip the docs for now; run the gates before you report.'],
            [$reviewer, 'Reviewed work package 2: two comments on the work package.'],
        ] as [$agent, $body]) {
            ChatMessage::create([
                'project_id' => $project->id,
                'user_id' => $owner->id,
                'token_id' => $agent?->id,
                'agent_name' => $agent?->name,
                'sender' => $agent ? ChatMessage::AGENT : ChatMessage::HUMAN,
                'body' => $body,
            ]);
        }
    }

    /** @return array<int, UserStory> */
    private function stories(Project $project, User $author): array
    {
        $titles = [
            'A short one',
            'Sign in with a long email address '.self::LONG,
            'Requests list filters by status, type and search text '.self::LONG,
            'Sprint page shows the goal, the Definition of Done and the risks side by side',
            'Work packages can be claimed, released and moved between stories during planning',
            'A product owner accepts a finished story against the Definition of Done',
            'Stakeholders vote on the backlog',
            'Comments on a story read oldest first with edit and delete',
            'The overview shows every project the viewer may see '.self::LONG,
            'Archived stories can be found and restored',
            'Agent tokens are scoped to projects and revocable',
            'Password reset never tells whether an account exists',
            'Two-factor sign-in with an authenticator app and recovery codes',
            'Members are invited by email with their role',
            'Settings: project name, description and repository link',
            'Roadmaps with milestones '.self::LONG,
            'Story without a description',
            'Story that is not planned yet',
        ];
        $stories = [];
        foreach ($titles as $i => $title) {
            $stories[] = UserStory::create([
                'project_id' => $project->id,
                'slug' => sprintf('%02d-%s', $i + 1, Str::limit(Str::slug($title), 40, '')),
                'title' => $title,
                'description' => $i === 16 ? null : "Why: {$title}. ".str_repeat('A longer paragraph that wraps over several lines on a phone. ', 3),
                'acceptance_criteria' => ['The first criterion is short', 'The second criterion '.self::LONG, 'A third one'],
                'status' => 'backlog',
                'created_by' => $author->id,
            ]);
        }

        foreach (array_slice($stories, 0, 4) as $story) {
            StoryComment::create(['user_story_id' => $story->id, 'user_id' => $author->id, 'body' => 'A comment that is long enough to wrap: '.self::LONG.'.']);
        }

        return $stories;
    }

    /** @param array<int, UserStory> $stories */
    private function sprints(Project $project, User $owner, User $developer, array $stories): void
    {
        $plan = [
            ['proposed', 'Next: the proposed sprint with a long name '.self::LONG, [8, 9]],
            ['in_progress', 'Running sprint: calm and complete', [1, 2, 3, 4]],
            ['review', 'Ready for review: the one before', [5, 6]],
            ['done', 'Done: the first sprint', [10, 11]],
            ['cancelled', 'Cancelled: a plan that did not hold', []],
        ];
        $today = now()->toDateString();

        foreach ($plan as [$status, $name, $storyIndexes]) {
            $sprint = Sprint::create([
                'project_id' => $project->id,
                'slug' => Str::limit(Str::slug($name), 40, ''),
                'name' => $name,
                'goal' => "The goal of {$name}: ".self::LONG.'.',
                'start_date' => $today,
                'end_date' => $today,
                'risks' => $status === 'proposed' ? null : 'A risk worth writing down, '.self::LONG.'.',
                'status' => $status,
                'shaped_by' => $owner->id,
                'approved_by' => in_array($status, ['in_progress', 'review', 'done'], true) ? $owner->id : null,
                'approved_at' => in_array($status, ['in_progress', 'review', 'done'], true) ? now() : null,
            ]);

            foreach ($storyIndexes as $i) {
                $story = $stories[$i];
                $accepted = $status === 'done' || ($status === 'review' && $i === 5);
                $sprint->stories()->attach($story->id, ['outcome' => $status === 'done' ? 'accepted' : null]);
                $story->update(['status' => $accepted ? 'done' : 'in_sprint']);
            }

            if (in_array($status, ['in_progress', 'review'], true)) {
                $this->workPackages($sprint, $developer, array_map(fn ($i) => $stories[$i], $storyIndexes));
            }
        }
    }

    /** @param array<int, UserStory> $stories */
    private function workPackages(Sprint $sprint, User $developer, array $stories): void
    {
        $position = 1;
        $repositories = $sprint->project->repositories->all();
        foreach ($stories as $n => $story) {
            foreach (['open', 'in_progress', 'done'] as $k => $status) {
                WorkPackage::create([
                    'sprint_id' => $sprint->id,
                    'user_story_id' => $story->id,
                    'repository_id' => $repositories[$k % 2]->id,
                    'position' => $position++,
                    'title' => $k === 0 ? 'A work package '.self::LONG : "Work package {$n}.{$k}",
                    'description' => $k === 1 ? 'Why it is needed and how it is checked. '.self::LONG : null,
                    'checklist' => $k === 1 ? [['text' => 'Red test', 'done' => true], ['text' => 'Green', 'done' => false], ['text' => 'A step '.self::LONG, 'done' => false]] : [],
                    'module' => $k === 1 ? 'sprints' : null,
                    'status' => $status,
                    'assignee_id' => $status === 'open' ? null : $developer->id,
                ]);
            }
        }
        WorkPackage::create(['sprint_id' => $sprint->id, 'position' => $position, 'title' => 'Loose work that serves the sprint goal', 'status' => 'open']);
    }

    /** @param array<int, UserStory> $stories */
    private function requests(Project $project, User $author, array $stories): void
    {
        for ($i = 1; $i <= 28; $i++) {
            $linked = $i % 4 === 0 ? $stories[$i % count($stories)] : null;
            Submission::create([
                'project_id' => $project->id,
                'user_id' => $author->id,
                'user_story_id' => $linked?->id,
                'type' => $i % 3 === 0 ? 'bug' : 'feature',
                'title' => $i % 5 === 0 ? "Request {$i} with a long title ".self::LONG : "Request {$i}",
                'body' => $i % 2 === 0 ? 'Details that wrap on a phone: '.self::LONG.'.' : null,
                'status' => $linked ? ($linked->status === UserStoryStatus::DONE ? 'done' : 'promoted') : ($i % 7 === 0 ? 'declined' : 'new'),
                'decline_reason' => ! $linked && $i % 7 === 0 ? 'Out of scope for now.' : null,
            ]);
        }
    }
}
