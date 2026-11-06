<?php

namespace App\Http\Requests;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Attaching the covering story to a submission, shared by the human and agent
 * surfaces. The story must live on the same project.
 */
class AttachSubmissionStoryRequest extends FormRequest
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

        return [
            // Constraining the exists rule rather than checking after the fact
            // means a story from another project fails as plainly "invalid" —
            // the error never says whether it exists elsewhere.
            'user_story_id' => [
                'required',
                'integer',
                Rule::exists('user_stories', 'id')->where('project_id', $project->id),
            ],
        ];
    }
}
