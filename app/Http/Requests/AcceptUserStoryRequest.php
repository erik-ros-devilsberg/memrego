<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Accepting a story, with what the product owner ticked: `criteria` and
 * `definition_of_done`, each a list of true/false by item position. Both are
 * optional; a missing tick counts as not met and never refuses the accept.
 */
class AcceptUserStoryRequest extends FormRequest
{
    /**
     * A refused accept is 403 (a project the user may not see is already a 404:
     * `project.visible`).
     */
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('accept', $this->route('story'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'criteria' => ['sometimes', 'array', 'max:500'],
            'criteria.*' => ['boolean'],
            'definition_of_done' => ['sometimes', 'array', 'max:500'],
            'definition_of_done.*' => ['boolean'],
        ];
    }

    /**
     * @return array<int, bool>
     */
    public function ticks(string $list): array
    {
        return array_map(fn ($tick) => (bool) $tick, (array) $this->validated($list, []));
    }
}
