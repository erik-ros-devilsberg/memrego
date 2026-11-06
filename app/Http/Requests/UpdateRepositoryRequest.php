<?php

namespace App\Http\Requests;

use App\Models\Project;
use App\Models\Repository;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * An edit to a repository of a project; only the fields sent change. Who may
 * write it is the controller's check (project update policy).
 */
class UpdateRepositoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Project $project */
        $project = $this->route('project');
        /** @var Repository $repository */
        $repository = $this->route('repository');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('repositories', 'name')->where('project_id', $project->id)->ignore($repository)],
            'url' => ['sometimes', 'required', 'string', 'max:255'],
            'default_branch' => ['sometimes', 'required', 'string', 'max:255'],
        ];
    }
}
