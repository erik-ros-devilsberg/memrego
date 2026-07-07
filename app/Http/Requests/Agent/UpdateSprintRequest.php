<?php

namespace App\Http\Requests\Agent;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Agent-only sprint update. Mirrors the human update request but forbids the
 * `approved` status so an agent cannot trigger the approval cascade by side
 * effect. Every other status transition remains free.
 */
class UpdateSprintRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Token ability already gated the route.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Project $project */
        $project = $this->route('project');
        /** @var Sprint $sprint */
        $sprint = $this->route('sprint');

        return [
            'slug' => [
                'sometimes', 'required', 'string', 'max:255',
                Rule::unique('sprints', 'slug')
                    ->where('project_id', $project->id)
                    ->ignore($sprint->id),
            ],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'goal' => ['nullable', 'string'],
            'acceptance_criteria' => ['nullable', 'array'],
            'acceptance_criteria.*.text' => ['required_with:acceptance_criteria', 'string'],
            'acceptance_criteria.*.done' => ['boolean'],
            'tasks' => ['nullable', 'array'],
            'tasks.*.text' => ['required_with:tasks', 'string'],
            'tasks.*.done' => ['boolean'],
            'risks' => ['nullable', 'string'],
            // `approved` is excluded — approval is reserved for a human at the dashboard.
            'status' => ['sometimes', 'required', Rule::in(SprintStatus::agentAssignable())],
            'stories' => ['sometimes', 'array'],
            'stories.*' => ['string'],
        ];
    }
}
