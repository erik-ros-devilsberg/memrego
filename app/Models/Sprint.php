<?php

namespace App\Models;

use Database\Factories\SprintFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['project_id', 'slug', 'name', 'goal', 'start_date', 'end_date', 'acceptance_criteria', 'risks', 'status', 'shaped_by', 'approved_by', 'approved_at', 'closed_by', 'closed_at'])]
class Sprint extends Model
{
    /** @use HasFactory<SprintFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'acceptance_criteria' => 'array',
            'approved_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function stories(): BelongsToMany
    {
        // Pivot is `sprint_story` (not Eloquent's default `sprint_user_story`).
        return $this->belongsToMany(UserStory::class, 'sprint_story')->withTimestamps();
    }

    /**
     * The sprint's work packages, in their position order.
     */
    public function workPackages(): HasMany
    {
        return $this->hasMany(WorkPackage::class)->orderBy('position');
    }

    public function shapedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shaped_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
