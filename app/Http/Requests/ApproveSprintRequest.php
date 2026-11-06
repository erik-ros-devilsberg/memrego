<?php

namespace App\Http\Requests;

use App\Models\Sprint;
use App\Models\SprintStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Approving a sprint plan starts the sprint. It takes no choices; any body is
 * ignored.
 */
class ApproveSprintRequest extends FormRequest
{
    /**
     * The gates run here, before validation: a non-visible project is 404, a
     * refused approve 403.
     */
    public function authorize(): bool
    {
        abort_unless((bool) $this->user()?->can('view', $this->route('project')), 404);

        return $this->user()->can('approve', $this->route('sprint'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * Only a proposed sprint is approved. Approving a started or finished one
     * again would move its accepted stories back to in_sprint.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                /** @var Sprint $sprint */
                $sprint = $this->route('sprint');

                if ($sprint->status !== SprintStatus::PROPOSED) {
                    $validator->errors()->add('status', "Only a proposed sprint can be approved; this one is {$sprint->status}.");
                }
            },
        ];
    }
}
