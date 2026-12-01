<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Creating (POST) or editing a milestone of a roadmap.
 */
class SaveMilestoneRequest extends FormRequest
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
            'title' => [$this->isMethod('post') ? 'required' : 'sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'target_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            // Marks it reached (keeping when, if it already was) or takes the mark off.
            'reached' => [$this->isMethod('post') ? 'prohibited' : 'sometimes', 'boolean'],
        ];
    }
}
