<?php

namespace App\Http\Requests;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\UserStoryStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Closing a sprint: `unfinished` maps every story of the sprint that is not done
 * to where it goes, `backlog` or the slug of another open sprint in the project.
 * There is no automatic carry-over, so a story without a choice refuses the close.
 */
class CloseSprintRequest extends FormRequest
{
    public const BACKLOG = 'backlog';

    /** Sprints a story can move into: not yet closed or cancelled. */
    private const OPEN = [SprintStatus::PROPOSED, SprintStatus::APPROVED, SprintStatus::IN_PROGRESS, SprintStatus::REVIEW];

    /** Only a sprint that was approved (planned) can be closed. */
    private const CLOSABLE = [SprintStatus::APPROVED, SprintStatus::IN_PROGRESS, SprintStatus::REVIEW];

    public function authorize(): bool
    {
        return true; // Policy gate runs in the controller.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'unfinished' => ['sometimes', 'array'],
            'unfinished.*' => ['string'],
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

                $choices = $this->input('unfinished', []);
                $openSprints = $project->sprints()
                    ->whereIn('status', self::OPEN)
                    ->whereKeyNot($sprint->id)
                    ->pluck('slug')
                    ->all();

                $unfinished = $sprint->stories()->where('status', '!=', UserStoryStatus::DONE)->pluck('slug');

                foreach ($unfinished as $slug) {
                    $target = $choices[$slug] ?? null;

                    if ($target === null) {
                        $validator->errors()->add("unfinished.{$slug}", "Choose where {$slug} goes: the backlog or another open sprint.");
                    } elseif ($target !== self::BACKLOG && ! in_array($target, $openSprints, true)) {
                        $validator->errors()->add("unfinished.{$slug}", "{$target} is not another open sprint of this project.");
                    }
                }
            },
        ];
    }
}
