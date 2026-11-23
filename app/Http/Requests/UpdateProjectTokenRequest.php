<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The owner's settings for their agent token.
 */
class UpdateProjectTokenRequest extends FormRequest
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
            'human_sends_to_review' => ['required', 'boolean'],
        ];
    }
}
