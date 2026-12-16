<?php

namespace App\Http\Requests;

use App\Models\Project;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A new token from its owner's account page, with the slugs of the projects it
 * is for.
 */
class StoreTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // after() checks each project.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // Optional note on what the token is for.
            'description' => ['nullable', 'string', 'max:1000'],
            // A stolen session must not turn into a token that outlives it.
            'password' => ['required', 'string', 'current_password'],
            'projects' => ['required', 'array', 'list', 'max:100'],
            'projects.*' => ['required', 'string', 'max:255', 'distinct'],
        ];
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                // One answer for an unknown project and one the person cannot
                // use, so it does not tell which projects exist.
                $projects = $this->projects();
                $allowed = $projects->every(fn (Project $project) => (bool) $this->user()?->can('createToken', $project));
                if (! $allowed || $projects->count() !== count((array) $this->input('projects'))) {
                    $validator->errors()->add('projects', 'Choose from your own active projects.');
                }
            },
        ];
    }

    /** @return Collection<int, Project> */
    public function projects(): Collection
    {
        return Project::whereIn('slug', (array) $this->input('projects'))->orderBy('id')->get();
    }
}
