<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Replaces a project's Definition of Done with the given ordered list.
 */
class UpdateDefinitionOfDoneRequest extends FormRequest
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
            // `present` so an empty list clears it; `required` would refuse [].
            'items' => ['present', 'array', 'list', 'max:100'],
            'items.*' => ['required', 'string', 'max:500'],
        ];
    }
}
