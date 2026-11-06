<?php

namespace App\Http\Requests;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The ids of the requests a product owner deletes in one go. Every id must be a
 * request on this project, or the whole batch is refused.
 */
class DestroySubmissionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the controller authorises against the project
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Project $project */
        $project = $this->route('project');

        return [
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer', 'distinct', Rule::exists('submissions', 'id')->where('project_id', $project->id)],
        ];
    }
}
