<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Approving a sprint plan starts the sprint. It takes no choices; any body is
 * ignored.
 */
class ApproveSprintRequest extends FormRequest
{
    /**
     * A refused approve is 403 (a project the user may not see is already a 404:
     * `project.visible`).
     */
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('approve', $this->route('sprint'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
