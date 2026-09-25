<?php

namespace App\Http\Requests;

use App\Models\SubmissionStatus;
use App\Models\SubmissionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Submission update, shared by the human and agent surfaces: the content fields
 * plus the triage fields (`status`, `user_story_id`). Which of them the caller may
 * set is decided per field in the controller (AuthorizesSubmissionFields).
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
            'body' => ['sometimes', 'nullable', 'string'],
            'status' => ['sometimes', 'required', Rule::in(SubmissionStatus::all())],
            // The covering story must live on the same project. Constraining the
            // exists rule rather than checking after the fact means a story from
            // another project fails as plainly "invalid" — the error never says
            // whether it exists elsewhere.
            'user_story_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('user_stories', 'id')->where('project_id', $this->route('project')->id),
            ],
        ];
    }
}
