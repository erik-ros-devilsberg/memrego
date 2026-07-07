<?php

namespace App\Http\Requests\Agent;

use App\Models\Project;
use App\Models\SprintStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Agent-only sprint create. Mirrors the human store request but forbids the
 * `approved` status: approval is a human-only act, so an agent cannot set it on
 * the way in (nor via update — see {@see UpdateSprintRequest}).
 */
class StoreSprintRequest extends FormRequest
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

        return [
            'slug' => [
                'required', 'string', 'max:255',
                Rule::unique('sprints', 'slug')->where('project_id', $project->id),
            ],
            'name' => ['required', 'string', 'max:255'],
            'goal' => ['nullable', 'string'],
            'acceptance_criteria' => ['nullable', 'array'],
            'acceptance_criteria.*.text' => ['required_with:acceptance_criteria', 'string'],
            'acceptance_criteria.*.done' => ['boolean'],
            'tasks' => ['nullable', 'array'],
            'tasks.*.text' => ['required_with:tasks', 'string'],
            'tasks.*.done' => ['boolean'],
            'risks' => ['nullable', 'string'],
            // `approved` is excluded — agents cannot approve a sprint.
            'status' => ['nullable', Rule::in(SprintStatus::agentAssignable())],
            'stories' => ['nullable', 'array'],
            'stories.*' => ['string'], // story slugs, resolved against this project in the controller
        ];
    }
}
