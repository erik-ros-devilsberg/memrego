<?php

namespace App\Models;

use Database\Factories\SprintTaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One unit of work in a sprint, assignable to a developer or product-owner so a
 * sprint can be worked in parallel. Assignment and status rules live in
 * SprintTaskPolicy and the task controller.
 */
#[Fillable(['sprint_id', 'position', 'text', 'status', 'assignee_id'])]
class SprintTask extends Model
{
    /** @use HasFactory<SprintTaskFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }

    public function sprint(): BelongsTo
    {
        return $this->belongsTo(Sprint::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }
}
