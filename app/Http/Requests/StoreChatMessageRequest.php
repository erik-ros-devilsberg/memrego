<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A chat message, from the human or the agent. Plain text, trimmed by the
 * global TrimStrings middleware, so a whitespace-only body fails `required`.
 */
class StoreChatMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The chat's owner is checked in the controller.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:4000'],
        ];
    }
}
