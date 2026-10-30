<?php

namespace App\Http\Requests;

use App\Models\Installation;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The installation's palette: the brand colours that differ from the default,
 * by token name, as six-digit hex. It replaces the whole palette; empty resets
 * to the default look.
 */
class UpdateInstallationRequest extends FormRequest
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
            'palette' => ['present', 'array:'.implode(',', Installation::PALETTE)],
            'palette.*' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'palette.array' => 'Only the brand colours can be set.',
            'palette.*.regex' => 'A colour is a # and six hex digits.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function palette(): array
    {
        return array_map('strtolower', $this->validated('palette'));
    }
}
