<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\ModelNotFoundException;

trait FreshOrFail
{
    /**
     * The row as it now stands, as a new instance. A row deleted since it was
     * bound is a not found, like any other missing row.
     */
    public function freshOrFail(): static
    {
        return $this->fresh() ?? throw (new ModelNotFoundException)->setModel(static::class, [$this->getKey()]);
    }
}
