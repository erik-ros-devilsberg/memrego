<?php

namespace App\Models;

use Database\Factories\UserStoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['project_id', 'slug', 'title', 'description', 'acceptance_criteria', 'status', 'created_by'])]
class UserStory extends Model
{
    /** @use HasFactory<UserStoryFactory> */
    use HasFactory;

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Restrict the query to stories on projects the user can access.
     * Admins see everything; others see stories on their attached projects.
     *
     * @param  Builder<UserStory>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->is_admin) {
            return;
        }

        $query->whereHas('project.users', function (Builder $q) use ($user) {
            $q->where('users.id', $user->id);
        });
    }
}
