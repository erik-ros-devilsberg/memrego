<?php

namespace App\Http\Requests;

use App\Models\Project;
use App\Models\SprintStatus;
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
                'required', 'string', 'max:255',
                Rule::unique('sprints', 'slug')->where('project_id', $project->id),
            ],
            'name' => ['required', 'string', 'max:255'],
            'goal' => ['nullable', 'string'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'acceptance_criteria' => ['nullable', 'array'],
            'acceptance_criteria.*.text' => ['required_with:acceptance_criteria', 'string'],
            'acceptance_criteria.*.done' => ['boolean'],
            'risks' => ['nullable', 'string'],
            // `approved` and `done` are only reached through approve and close.
            'status' => ['nullable', Rule::in(SprintStatus::assignable())],
            'stories' => ['nullable', 'array'],
            'stories.*' => ['string'], // story slugs, resolved against this project in the controller
        ];
    }
}
