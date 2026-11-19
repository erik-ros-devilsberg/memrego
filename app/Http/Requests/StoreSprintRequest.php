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
            'goal' => ['nullable', 'string'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'risks' => ['nullable', 'string'],
            // `done` is only reached through close. A new sprint has not been
            // approved, so it cannot start: only approve starts a sprint.
            'status' => [
                'nullable',
                Rule::in(SprintStatus::assignable()),
                Rule::notIn(SprintStatus::started()),
            ],
            'stories' => ['nullable', 'array'],
            'stories.*' => ['string'], // story slugs, resolved against this project in the controller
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
