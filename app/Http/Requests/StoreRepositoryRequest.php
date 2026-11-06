<?php

namespace App\Http\Requests;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A new repository of a project. The URL is any remote, so also the `git@host:...`
 * form a URL rule would refuse. Who may write it is the controller's check
 * (project update policy).
 */
class StoreRepositoryRequest extends FormRequest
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

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('repositories', 'name')->where('project_id', $project->id)],
            'url' => ['required', 'string', 'max:255'],
            'default_branch' => ['required', 'string', 'max:255'],
        ];
    }
}
