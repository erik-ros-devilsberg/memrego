<?php

namespace App\Http\Requests;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Laravel\Sanctum\PersonalAccessToken;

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
            'risks' => ['nullable', 'string'],
            // `done` is only reached through close; starting is checked in after().
            'status' => ['sometimes', 'required', Rule::in(SprintStatus::assignable())],
            'stories' => ['sometimes', 'array'],
            'stories.*' => ['string'],
        ];
    }

    /**
     * Four checks against the stored sprint. Only approve starts a sprint, so
     * a write cannot move one into a started status from outside one (review
     * back to running is fine). A started sprint's goal and dates are fixed, so
     * a changed value is refused (an unchanged one, as the Edit form sends, is
     * fine). A partial update may send one date: check the end against the
     * start the sprint will have after this write, sent or stored. And an agent
     * token with "human sends to review" on cannot move a sprint into or out of
     * review.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                /** @var Sprint $sprint */
                $sprint = $this->route('sprint');
                $started = SprintStatus::started();

                if ($validator->errors()->has('status') || ! in_array($this->input('status'), $started, true)) {
                    return;
                }

                if (! in_array($sprint->status, $started, true)) {
                    $validator->errors()->add('status', "Only approving a sprint starts it; a {$sprint->status} sprint cannot become {$this->input('status')}.");
                }
            },
            function (Validator $validator) {
                /** @var Sprint $sprint */
                $sprint = $this->route('sprint');

                if (! in_array($sprint->status, SprintStatus::started(), true)) {
                    return;
                }

                $stored = [
                    'goal' => $sprint->goal,
                    'start_date' => $sprint->start_date?->format('Y-m-d'),
                    'end_date' => $sprint->end_date?->format('Y-m-d'),
                ];

                foreach ($stored as $field => $value) {
                    if ($this->has($field) && $this->input($field) !== $value && ! $validator->errors()->has($field)) {
                        $validator->errors()->add($field, 'The '.str_replace('_', ' ', $field).' of a started sprint cannot change; cancel the sprint instead.');
                    }
                }
            },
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
            function (Validator $validator) {
                // An agent token with "human sends to review" on may not move a
                // sprint into or out of review: a human developer does that.
                $token = $this->user()?->currentAccessToken();
                if (! $token instanceof PersonalAccessToken || ! $token->human_sends_to_review) {
                    return;
                }

                /** @var Sprint $sprint */
                $sprint = $this->route('sprint');
                $target = $this->input('status');
                $moves = $this->has('status') && $target !== $sprint->status;

                if ($moves && ($target === SprintStatus::REVIEW || $sprint->status === SprintStatus::REVIEW)) {
                    $validator->errors()->add('status', 'A human developer sends this sprint to review: report your work as done and stop. (This agent token has "human sends to review" on.)');
                }
            },
        ];
    }
}
