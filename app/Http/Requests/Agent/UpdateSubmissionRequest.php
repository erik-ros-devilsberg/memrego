<?php

namespace App\Http\Requests\Agent;

use App\Models\SubmissionStatus;
use App\Models\SubmissionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Agent-only submission update. Unlike the human update request this also
 * accepts `status`, letting an agent triage a submission (promote/decline) —
 * a power the capture-only human surface does not expose.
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
        ];
    }
}
