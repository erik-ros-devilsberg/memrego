<?php

namespace App\Http\Requests\Agent;

use App\Models\SubmissionStatus;
use App\Models\SubmissionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Agent-only submission update. Unlike the human update request this also
 * accepts `status` and `user_story_id`, letting an agent triage a submission
 * (promote/decline, and record the story that covers it) — powers the
 * capture-only human surface does not expose.
 */
class UpdateSubmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Token ability already gated the route.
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
