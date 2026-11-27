<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A person's colour mode: light or dark. Their own setting, nobody else's, so
 * signing in is all it takes.
 */
class UpdateColourModeRequest extends FormRequest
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
        return ['colour_mode' => ['required', 'string', 'in:light,dark']];
    }
}
