<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\TakesAcceptanceCriteria;
use App\Models\Project;
use App\Models\UserStoryStatus;
use App\Support\Slug;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserStoryRequest extends FormRequest
{
    use TakesAcceptanceCriteria;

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
                Rule::unique('user_stories', 'slug')->where('project_id', $project->id),
            ],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:20000'],
            ...$this->acceptanceCriteriaRules(),
            // `done` is only reached through accept.
            'status' => ['nullable', Rule::in(UserStoryStatus::assignable())],
        ];
    }
}
