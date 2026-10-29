<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\TakesAcceptanceCriteria;
use App\Models\Project;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserStoryRequest extends FormRequest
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
        /** @var UserStory $story */
        $story = $this->route('story');

        return [
            'slug' => [
                'sometimes', 'required', 'string', 'max:255',
                Rule::unique('user_stories', 'slug')
                    ->where('project_id', $project->id)
                    ->ignore($story->id),
            ],
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            ...$this->acceptanceCriteriaRules(),
            // `done` is only reached through accept; reopening out of it still works here.
            'status' => ['sometimes', 'required', Rule::in(UserStoryStatus::assignable())],
            'reopen' => ['sometimes', 'boolean'],
        ];
    }
}
