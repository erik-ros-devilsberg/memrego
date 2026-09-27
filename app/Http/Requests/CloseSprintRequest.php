<?php

namespace App\Http\Requests;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\UserStoryStatus;
use App\Models\WorkPackageStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Closing a sprint: every unfinished item needs an explicit choice, there are no defaults.
 * - `unfinished` maps each story not done to `accept`, `backlog` or another open sprint's slug.
 * - `criteria` maps the index of each open, not yet waived criterion to `met`, `waived` or an
 *   open sprint's slug (carried over).
 * - `work_packages` maps the id of each work package not done to `done`, `drop` or an open
 *   sprint's slug (moved).
 */
class CloseSprintRequest extends FormRequest
{
    public const ACCEPT = 'accept';

    public const BACKLOG = 'backlog';

    public const MET = 'met';

    public const WAIVED = 'waived';

    public const DONE = 'done';

    public const DROP = 'drop';

    /** Sprints an item can move into: not yet closed or cancelled. */
    private const OPEN = [SprintStatus::PROPOSED, SprintStatus::APPROVED, SprintStatus::IN_PROGRESS, SprintStatus::REVIEW];

    /** Only a sprint that was approved (planned) can be closed. */
    private const CLOSABLE = [SprintStatus::APPROVED, SprintStatus::IN_PROGRESS, SprintStatus::REVIEW];

    /**
     * The gates run here, before validation, so a caller who may not close never learns what
     * the sprint still has open: a non-visible project is 404, a refused close 403.
     */
    public function authorize(): bool
    {
        abort_unless($this->user()->can('view', $this->route('project')), 404);

        return $this->user()->can('close', $this->route('sprint'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'unfinished' => ['sometimes', 'array'],
            'unfinished.*' => ['string'],
            'criteria' => ['sometimes', 'array'],
            'criteria.*' => ['string'],
            'work_packages' => ['sometimes', 'array'],
            'work_packages.*' => ['string'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                /** @var Project $project */
                $project = $this->route('project');
                /** @var Sprint $sprint */
                $sprint = $this->route('sprint');

                if (! in_array($sprint->status, self::CLOSABLE, true)) {
                    $validator->errors()->add('status', "A {$sprint->status} sprint cannot be closed.");

                    return;
                }

                $openSprints = $project->sprints()
                    ->whereIn('status', self::OPEN)
                    ->whereKeyNot($sprint->id)
                    ->pluck('slug')
                    ->all();

                $check = function (string $field, $key, array $keywords, string $what) use ($validator, $openSprints) {
                    $target = $this->input("{$field}.{$key}");

                    if ($target === null) {
                        $validator->errors()->add("{$field}.{$key}", "Choose what happens to {$what}.");
                    } elseif (! in_array($target, $keywords, true) && ! in_array($target, $openSprints, true)) {
                        $validator->errors()->add("{$field}.{$key}", "{$target} is not a choice or another open sprint of this project.");
                    }
                };

                $stories = $sprint->stories()->where('status', '!=', UserStoryStatus::DONE)->get(['user_stories.slug', 'user_stories.status']);
                foreach ($stories as $story) {
                    $check('unfinished', $story->slug, [self::ACCEPT, self::BACKLOG], $story->slug);

                    if ($this->input("unfinished.{$story->slug}") === self::ACCEPT && $story->status !== UserStoryStatus::IN_SPRINT) {
                        $validator->errors()->add("unfinished.{$story->slug}", "Only a story in a sprint can be accepted; {$story->slug} is {$story->status}.");
                    }
                }

                foreach ($sprint->acceptance_criteria ?? [] as $index => $criterion) {
                    if (empty($criterion['done']) && empty($criterion['waived'])) {
                        $check('criteria', $index, [self::MET, self::WAIVED], "criterion {$index}");
                    }
                }

                foreach ($sprint->workPackages()->where('status', '!=', WorkPackageStatus::DONE)->pluck('id') as $id) {
                    $check('work_packages', $id, [self::DONE, self::DROP], "work package {$id}");
                }
            },
        ];
    }
}
