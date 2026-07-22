<?php

namespace App\Models;

use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['slug', 'name', 'description', 'status', 'repo_url', 'config', 'goals', 'priorities'])]
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    protected function casts(): array
    {
        return [
            'config' => 'array',
        ];
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    public function stories(): HasMany
    {
        return $this->hasMany(UserStory::class);
    }

    public function sprints(): HasMany
    {
        return $this->hasMany(Sprint::class);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(Submission::class);
    }

    public function isArchived(): bool
    {
        return $this->status === 'archived';
    }

    /**
     * The given user's pivot role on this project, or null if they are not a
     * member. Drives the read-only-vs-editable context shown in the SPA.
     */
    public function roleFor(?User $user): ?string
    {
        if ($user === null) {
            return null;
        }

        return $this->users()
            ->where('users.id', $user->id)
            ->value('project_user.role');
    }
}
