<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Policy gate runs in the controller.
    }

    public function rules(): array
    {
        return [
            'slug' => ['required', 'string', 'max:255', Rule::unique('projects', 'slug')],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'kind' => ['required', Rule::in(['brand', 'oss', 'agentic', 'internal'])],
            'status' => ['nullable', Rule::in(['active', 'paused', 'archived'])],
            'repo_url' => ['nullable', 'url'],
            'config' => ['nullable', 'array'],
        ];
    }
}
