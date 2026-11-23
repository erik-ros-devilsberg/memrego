<?php

namespace App\Http\Requests\Concerns;

/**
 * A story's acceptance criteria: an ordered list of strings, like the
 * Definition of Done. Text is still taken for older clients and split one
 * line per item, list markers and checkboxes dropped; null clears the list.
 */
trait TakesAcceptanceCriteria
{
    protected function prepareForValidation(): void
    {
        if (! $this->exists('acceptance_criteria')) {
            return;
        }

        $criteria = $this->input('acceptance_criteria');
        if ($criteria === null || is_string($criteria)) {
            $this->merge(['acceptance_criteria' => $this->criteriaFromText((string) $criteria)]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function acceptanceCriteriaRules(): array
    {
        return [
            'acceptance_criteria' => ['sometimes', 'array', 'list', 'max:100'],
            'acceptance_criteria.*' => ['required', 'string', 'max:500'],
        ];
    }

    /**
     * @return list<string>
     */
    private function criteriaFromText(string $text): array
    {
        $items = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            // `- `, `* `, `+ `, `1. `, `1) `, then an optional `[ ]` / `[x]`.
            $item = trim((string) preg_replace('/^\s*(?:[-*+]|\d+[.)])?\s*(?:\[[ xX]\]\s*)?/', '', $line));
            if ($item !== '') {
                $items[] = $item;
            }
        }

        return $items;
    }
}
