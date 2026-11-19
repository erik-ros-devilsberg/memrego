<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Closing a sprint takes no choices: stories are accepted on the sprint page
 * beforehand, every story not accepted goes back to the backlog, and work
 * packages stay on the closed sprint as they are. Any body is ignored.
 */
class CloseSprintRequest extends FormRequest
{
    /**
     * A refused close is 403 (a project the user may not see is already a 404:
     * `project.visible`).
     */
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('close', $this->route('sprint'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
