<?php

namespace App\Http\Requests;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateSprintRequest extends FormRequest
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
        /** @var Project $project */
        $project = $this->route('project');
        /** @var Sprint $sprint */
        $sprint = $this->route('sprint');

        return [
            'slug' => [
                'sometimes', 'required', 'string', 'max:255',
                Rule::unique('sprints', 'slug')
                    ->where('project_id', $project->id)
                    ->ignore($sprint->id),
            ],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'goal' => ['nullable', 'string'],
            // Once sent, a date can change but not be cleared. The order check
            // against the stored date is in after().
            'start_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'end_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'acceptance_criteria' => ['nullable', 'array'],
            'acceptance_criteria.*.text' => ['required_with:acceptance_criteria', 'string'],
            'acceptance_criteria.*.done' => ['boolean'],
            // The close record: kept through later edits.
            'acceptance_criteria.*.waived' => ['sometimes', 'boolean'],
            'acceptance_criteria.*.carried_to' => ['sometimes', 'string'],
            'risks' => ['nullable', 'string'],
            // `approved` and `done` are only reached through approve and close.
            'status' => ['sometimes', 'required', Rule::in(SprintStatus::assignable())],
            'stories' => ['sometimes', 'array'],
            'stories.*' => ['string'],
        ];
    }

    /**
     * A partial update may send one date: check the end against the start the
     * sprint will have after this write, sent or stored.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->hasAny(['start_date', 'end_date'])) {
                    return;
                }

                /** @var Sprint $sprint */
                $sprint = $this->route('sprint');
                $start = $this->input('start_date', $sprint->start_date?->format('Y-m-d'));
                $end = $this->input('end_date', $sprint->end_date?->format('Y-m-d'));

                // Y-m-d strings compare correctly as strings.
                if ($start !== null && $end !== null && $end < $start) {
                    $validator->errors()->add('end_date', 'The end date must be on or after the start date.');
                }
            },
        ];
    }
}
