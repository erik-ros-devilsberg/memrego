<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Claiming, handing over (`user_id`) or releasing (null) a work package.
 */
class AssignWorkPackageRequest extends FormRequest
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
            'user_id' => ['present', 'nullable', 'integer'],
        ];
    }
}
