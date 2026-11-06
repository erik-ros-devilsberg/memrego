<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProjectRequest extends FormRequest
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
        return [
            'slug' => ['sometimes', 'string', 'max:255', Rule::unique('projects', 'slug')->ignore($this->route('project'))],
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'status' => ['sometimes', Rule::in(['active', 'paused', 'archived'])],
            'repo_url' => ['sometimes', 'nullable', 'url'],
            'config' => ['sometimes', 'array'],
            'goals' => ['sometimes', 'nullable', 'string'],
            'priorities' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
