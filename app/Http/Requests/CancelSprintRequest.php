<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cancelling a sprint empties it: `stories` says per story slug whether it is
 * archived or goes back to the backlog. Every story in the sprint needs a
 * choice (CancelSprint checks); a sprint without stories needs none.
 */
class CancelSprintRequest extends FormRequest
{
    /**
     * A refused cancel is 403 (a project the user may not see is already a 404:
     * `project.visible`).
     */
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('cancel', $this->route('sprint'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'stories' => ['sometimes', 'array', 'max:100'],
            'stories.*' => ['string', Rule::in(['archive', 'backlog'])],
        ];
    }

    /**
     * The choices, story slug to `archive` or `backlog`; null when none were sent.
     *
     * @return array<string, string>|null
     */
    public function choices(): ?array
    {
        /** @var array<string, string>|null $choices */
        $choices = $this->validated('stories');

        return $choices;
    }
}
