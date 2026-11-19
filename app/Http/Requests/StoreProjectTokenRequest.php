<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreProjectTokenRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            // Optional note on what the token is for.
            'description' => ['nullable', 'string', 'max:1000'],
            // A stolen session must not turn into a token that outlives it.
            'password' => ['required', 'string', 'current_password'],
        ];
    }
}
