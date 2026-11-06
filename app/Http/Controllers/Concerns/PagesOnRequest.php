<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Opt-in paging for an index: only a request that sends `page` gets one page
 * (`per_page`, default 20, at most 100) plus the paging fields for `meta`.
 * Without `page` the whole list comes back as before, so agents and the hub
 * CLI, which expect the full list, are unaffected.
 */
trait PagesOnRequest
{
    private const DEFAULT_PER_PAGE = 20;

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>|Relation<TModel, *, *>  $query
     * @return array{0: Collection<int, TModel>, 1: array<string, int>} the rows, and the paging meta (empty when not paged)
     */
    protected function pageOnRequest(Builder|Relation $query, Request $request): array
    {
        if (! $request->has('page')) {
            return [$query->get(), []];
        }

        $request->validate([
            'page' => ['integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $page = $query->paginate((int) $request->input('per_page', self::DEFAULT_PER_PAGE));

        /** @var list<TModel> $rows */
        $rows = $page->items();

        return [collect($rows), [
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ]];
    }
}
