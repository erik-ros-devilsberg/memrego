<?php

namespace App\Http\Requests\Concerns;

use App\Models\Project;
use App\Models\Sprint;
use Illuminate\Validation\Rule;

/**
 * What a work package write may carry, shared by its create and update
 * requests on both surfaces: the project and sprint come from the route.
 */
trait WorkPackageRules
{
    protected function project(): Project
    {
        /** @var Project */
        return $this->route('project');
    }

    protected function sprint(): Sprint
    {
        /** @var Sprint */
        return $this->route('sprint');
    }

    /** Older hub CLIs send the title as `text`; take it while they are around. */
    protected function prepareForValidation(): void
    {
        if ($this->has('text') && ! $this->has('title')) {
            $this->merge(['title' => $this->input('text')]);
        }
    }

    /**
     * A work package's story, by slug: one of its sprint's stories.
     *
     * @return list<mixed>
     */
    protected function storyRule(): array
    {
        return ['sometimes', 'nullable', 'string', 'max:255', Rule::in($this->sprint()->stories()->pluck('slug')->all())];
    }

    /**
     * The fields every write may carry besides the title: a markdown
     * description, a checklist of {text, done} items in order, and one of the
     * project's module tags (null clears it).
     *
     * @return array<string, list<mixed>>
     */
    protected function detailRules(): array
    {
        return [
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'checklist' => ['sometimes', 'present', 'array', 'list', 'max:100'],
            'checklist.*.text' => ['required', 'string', 'max:500'],
            'checklist.*.done' => ['required', 'boolean'],
            'module' => ['sometimes', 'nullable', 'string', Rule::in($this->project()->module_tags ?? [])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['story.in' => ':input is not a story of this sprint.'];
    }
}
