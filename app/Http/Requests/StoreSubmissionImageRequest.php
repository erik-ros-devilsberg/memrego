<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Adding an image to a request, shared by the human and agent surfaces. The
 * upload may be up to `limits.image_max_mb`; what is stored is converted (WebpEncoder).
 */
class StoreSubmissionImageRequest extends FormRequest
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
            'image' => ['required', 'file', 'mimes:jpeg,png,gif,webp', 'max:'.self::maxKilobytes()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'image.mimes' => 'The image must be a JPEG, PNG, GIF or WebP file.',
            'image.max' => 'The image may be at most '.config('limits.image_max_mb').' MB.',
        ];
    }

    private static function maxKilobytes(): int
    {
        return (int) config('limits.image_max_mb') * 1024;
    }
}
