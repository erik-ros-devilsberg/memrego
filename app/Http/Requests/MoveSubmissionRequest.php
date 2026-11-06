<?php

namespace App\Http\Requests;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Moving a request to another project: the target by slug, which must be another
 * existing project. Who may move it, and to where, is the policy's call.
 */
class MoveSubmissionRequest extends FormRequest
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
            'project' => [
                'required',
                'string',
                Rule::exists('projects', 'slug')->whereNot('id', $project->id),
            ],
        ];
    }
}
