<?php

namespace App\Http\Requests;

use App\Support\Slug;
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
            'slug' => ['sometimes', 'string', 'max:255', Slug::RULE, Rule::unique('projects', 'slug')->ignore($this->route('project'))],
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'status' => ['sometimes', Rule::in(['active', 'paused', 'archived'])],
            // The legacy `config` is gone from the API: sending it is a mistake.
            'config' => ['prohibited'],
            'goals' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'priorities' => ['sometimes', 'nullable', 'string', 'max:20000'],
        ];
    }
}
