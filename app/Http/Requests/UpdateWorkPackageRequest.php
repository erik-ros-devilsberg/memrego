<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\WorkPackageRules;
use App\Models\WorkPackageStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Editing a work package or moving its status, on either surface.
 * `assignee_id` names who did the work and only comes with `done`.
 */
class UpdateWorkPackageRequest extends FormRequest
{
    use WorkPackageRules;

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
            'title' => ['sometimes', 'required', 'string', 'max:1000'],
            'status' => ['sometimes', 'required', Rule::in(WorkPackageStatus::all())],
            'story' => $this->storyRule(),
            // It may move to another repository, never to none.
            'repository' => ['sometimes', 'required', 'string', Rule::in($this->project()->repositories->pluck('name')->all())],
            'assignee_id' => ['sometimes', 'integer'],
            ...$this->detailRules(),
        ];
    }
}
