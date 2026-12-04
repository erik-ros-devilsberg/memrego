<?php

namespace App\Http\Requests;

use App\Models\Project;
use App\Models\SprintStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Putting a story into a sprint (`sprint`: an open sprint's slug on the same
 * project) or back in the backlog (`sprint`: null). `move` confirms taking it
 * out of the proposed sprint it is in.
 */
class PlanUserStoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Policy gate runs in the controller.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Project $project */
        $project = $this->route('project');

        return [
            // Constrained by project and status, so a sprint elsewhere or a
            // closed one fails as plainly invalid.
            'sprint' => [
                'present',
                'nullable',
                'string',
                Rule::exists('sprints', 'slug')
                    ->where('project_id', $project->id)
                    ->whereIn('status', SprintStatus::open()),
            ],
            // Confirms taking the story out of the proposed sprint it is in.
            'move' => ['sometimes', 'boolean'],
        ];
    }
}
