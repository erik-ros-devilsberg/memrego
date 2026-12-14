<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\TransientToken;

/**
 * @property string $colour_mode `light` or `dark`, saved on the account.
 * @property string $theme `original` or `2027`, saved on the account.
 * @property-read Pivot&object{role: string, project_id: int} $pivot Present when read through a project's `users()`.
 */
#[Fillable(['name', 'email', 'password', 'is_admin'])]
#[Hidden(['password', 'remember_token', 'two_factor_recovery_codes', 'two_factor_secret'])]
class User extends Authenticatable
{
    /**
     * An agent's request carries a personal access token; a session request
     * carries Sanctum's transient token, or none.
     *
     * @use HasApiTokens<PersonalAccessToken|TransientToken>
     */
    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    /** @var array<string, mixed> */
    protected $attributes = [
        'colour_mode' => 'light',
        'theme' => 'original',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'is_admin' => 'boolean',
        ];
    }

    /** @return BelongsToMany<Project, $this> */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * This user's pivot role on the project, or null when not a member. Reads the
     * `projects` relation as a property, so Eloquent loads the memberships once
     * and every later check in the request is answered from memory (the pattern
     * from CREW-CRAFT's AuthorisationService). Admin is not a role here: the
     * policies' `before()` handles it.
     */
    public function roleOn(Project $project): ?string
    {
        /** @var Project|null $membership */
        $membership = $this->projects->firstWhere('id', $project->id);

        return $membership?->pivot->role;
    }

    public function belongsToProject(Project|string $project): bool
    {
        $projectId = $project instanceof Project
            ? $project->id
            : Project::where('slug', $project)->value('id');

        if ($projectId === null) {
            return false;
        }

        return $this->projects()->where('projects.id', $projectId)->exists();
    }
}
