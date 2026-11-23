<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A comment's body, on any thread (requests, stories, work packages, roadmaps,
 * milestones), both surfaces, new or edited. Plain text, trimmed by the global
 * TrimStrings middleware, so a whitespace-only body arrives empty and fails
 * `required`.
 */
class CommentRequest extends FormRequest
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
            'body' => ['required', 'string', 'max:2000'],
        ];
    }
}
