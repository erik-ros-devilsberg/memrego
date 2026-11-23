<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The installation's logo: a raster image up to `limits.image_max_mb`, stored as WebP. SVG is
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
            'logo' => ['required', 'file', 'mimes:jpeg,png,webp', 'max:'.self::maxKilobytes()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'logo.mimes' => 'The logo must be a JPEG, PNG or WebP file.',
            'logo.max' => 'The logo may be at most '.config('limits.image_max_mb').' MB.',
        ];
    }

    private static function maxKilobytes(): int
    {
        return (int) config('limits.image_max_mb') * 1024;
    }
}
