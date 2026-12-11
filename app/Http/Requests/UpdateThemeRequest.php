<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A person's theme: the original or Memrego 2027. Their own setting, nobody
 * else's, so signing in is all it takes.
 */
class UpdateThemeRequest extends FormRequest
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
        return ['theme' => ['required', 'string', 'in:original,2027']];
    }
}
