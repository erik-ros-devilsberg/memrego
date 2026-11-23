<?php

namespace App\Http\Requests;

use App\Models\SubmissionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Submission content edit, shared by the human and agent surfaces. Triage (the
 * status and the covering story) has its own endpoints, so those fields are
 * refused here rather than silently dropped.
 */
class UpdateSubmissionRequest extends FormRequest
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
            'type' => ['sometimes', 'required', Rule::in(SubmissionType::all())],
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'body' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'status' => ['prohibited'],
            'user_story_id' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $hint = 'Triage has its own endpoints: attach or detach the story, decline or reopen.';

        return [
            'status.prohibited' => $hint,
            'user_story_id.prohibited' => $hint,
        ];
    }
}
