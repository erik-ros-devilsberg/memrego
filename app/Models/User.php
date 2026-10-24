<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'is_admin'])]
#[Hidden(['password', 'remember_token', 'two_factor_recovery_codes', 'two_factor_secret'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, TwoFactorAuthenticatable;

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

    protected static function booted(): void
    {
        // A deleted user's work packages are unassigned (the FK would too, past
        // the model), and any they were working on reopens so nothing sits "in
        // progress" with nobody on it. Each is saved, so each change is notified.
        static::deleting(function (User $user) {
            WorkPackage::where('assignee_id', $user->id)
                ->get()
                ->each(fn (WorkPackage $workPackage) => $workPackage->update([
                    'assignee_id' => null,
                    'status' => $workPackage->status === WorkPackageStatus::IN_PROGRESS ? WorkPackageStatus::OPEN : $workPackage->status,
                ]));
        });
    }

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
        return $this->projects->firstWhere('id', $project->id)?->pivot->role;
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
