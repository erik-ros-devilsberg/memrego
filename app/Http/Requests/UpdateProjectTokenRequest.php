<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A token's name (the agent's name) and its owner's settings. Either or both.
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
            'name' => ['required_without:human_sends_to_review', 'string', 'max:255'],
            'human_sends_to_review' => ['required_without:name', 'boolean'],
        ];
    }
}
