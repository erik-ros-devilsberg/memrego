<?php

namespace App\Http\Requests;

use App\Models\Sprint;
use App\Models\SprintStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Closing a sprint takes no choices: stories are accepted on the sprint page
 * beforehand, every story not accepted goes back to the backlog, and work
 * packages stay on the closed sprint as they are. Any body is ignored.
 */
class CloseSprintRequest extends FormRequest
{
    /**
     * The gates run here, before validation: a non-visible project is 404, a
     * refused close 403.
     */
    public function authorize(): bool
    {
        abort_unless($this->user()->can('view', $this->route('project')), 404);

        return $this->user()->can('close', $this->route('sprint'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * Only a started sprint (approved, in progress or review) closes.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                /** @var Sprint $sprint */
                $sprint = $this->route('sprint');

                if (! in_array($sprint->status, SprintStatus::started(), true)) {
                    $validator->errors()->add('status', "A {$sprint->status} sprint cannot be closed.");
                }
            },
        ];
    }
}
