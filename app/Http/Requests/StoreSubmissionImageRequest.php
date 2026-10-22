<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Adding an image to a request, shared by the human and agent surfaces. The
 * upload may be up to 3 MB; what is stored is converted (WebpEncoder).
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
            'image' => ['required', 'file', 'mimes:jpeg,png,gif,webp', 'max:3072'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'image.mimes' => 'The image must be a JPEG, PNG, GIF or WebP file.',
            'image.max' => 'The image may be at most 3 MB.',
        ];
    }
}
