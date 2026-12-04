<?php

namespace App\Http\Requests;

use App\Models\Project;
use App\Models\SprintStatus;
use App\Support\Slug;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSprintRequest extends FormRequest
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
            'slug' => [
                'required', 'string', 'max:255', Slug::RULE,
                Rule::unique('sprints', 'slug')->where('project_id', $project->id),
            ],
            'name' => ['required', 'string', 'max:255'],
            'goal' => ['nullable', 'string', 'max:2000'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'risks' => ['nullable', 'string', 'max:20000'],
            // `done` is only reached through close. A new sprint has not been
            // approved, so it cannot start: only approve starts a sprint.
            'status' => [
                'nullable',
                Rule::in(SprintStatus::assignable()),
                Rule::notIn(SprintStatus::started()),
            ],
            // Confirms taking stories out of the proposed sprint they are in.
            'move' => ['sometimes', 'boolean'],
            'stories' => ['nullable', 'array', 'max:100'],
            // Story slugs: each must be a story of this project.
            'stories.*' => ['string', 'max:255', Rule::exists('user_stories', 'slug')->where('project_id', $project->id)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.not_in' => 'Only approving a sprint starts it; create it as proposed.',
        ];
    }
}
