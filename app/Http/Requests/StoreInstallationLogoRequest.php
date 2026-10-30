<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The installation's logo: a raster image up to 3 MB, stored as WebP. SVG is
 * refused because it can carry script and the logo is served publicly.
 */
class StoreInstallationLogoRequest extends FormRequest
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
            'logo' => ['required', 'file', 'mimes:jpeg,png,webp', 'max:3072'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'logo.mimes' => 'The logo must be a JPEG, PNG or WebP file.',
            'logo.max' => 'The logo may be at most 3 MB.',
        ];
    }
}
