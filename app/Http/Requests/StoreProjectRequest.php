<?php

namespace App\Http\Requests;

use App\Support\Slug;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProjectRequest extends FormRequest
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
        return [
            'slug' => ['required', 'string', 'max:255', Slug::RULE, Rule::unique('projects', 'slug')],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:20000'],
            'status' => ['nullable', Rule::in(['active', 'paused', 'archived'])],
            // The legacy `config` is gone from the API: sending it is a mistake.
            'config' => ['prohibited'],
            'goals' => ['nullable', 'string', 'max:20000'],
            'priorities' => ['nullable', 'string', 'max:20000'],
        ];
    }
}
