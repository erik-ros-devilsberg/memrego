<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Replaces a project's module tags: an ordered list of distinct names. Who may
 * is the controller's check (project update policy).
 */
class UpdateModuleTagsRequest extends FormRequest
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
            // `present` so an empty list clears them; `required` would refuse [].
            'items' => ['present', 'array', 'list', 'max:100'],
            'items.*' => ['required', 'string', 'max:100', 'distinct'],
        ];
    }
}
