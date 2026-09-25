<?php

namespace App\Models;

use Database\Factories\SprintFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['project_id', 'slug', 'name', 'goal', 'acceptance_criteria', 'risks', 'status', 'shaped_by', 'approved_by', 'approved_at', 'signed_off_by', 'signed_off_at'])]
class Sprint extends Model
{
    /** @use HasFactory<SprintFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'acceptance_criteria' => 'array',
            'approved_at' => 'datetime',
            'signed_off_at' => 'datetime',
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
     * The sprint's work items, in their position order.
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(SprintTask::class)->orderBy('position');
    }

    public function shapedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shaped_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function signedOffBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_off_by');
    }
}
