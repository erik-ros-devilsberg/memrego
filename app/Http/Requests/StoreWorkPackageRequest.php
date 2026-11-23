<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\WorkPackageRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A new work package in a sprint, on either surface.
 */
class StoreWorkPackageRequest extends FormRequest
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
        $repositories = $this->project()->repositories;

        return [
            'title' => ['required', 'string', 'max:1000'],
            'story' => $this->storyRule(),
            // Among several the work package must say which; the only one is the default.
            'repository' => [$repositories->count() > 1 ? 'required' : 'sometimes', 'string', Rule::in($repositories->pluck('name')->all())],
            ...$this->detailRules(),
        ];
    }
}
