<?php

namespace App\Models;

use Database\Factories\RepositoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A code repository the project's team works in: a project may run several in
 * one Scrum environment. A work package names the one it is built in; stories
 * and sprints name none, as they belong to the product and may span repositories.
 *
 * @property-read Project $project
 */
#[Fillable(['project_id', 'name', 'url', 'default_branch'])]
class Repository extends Model
{
    /** @use HasFactory<RepositoryFactory> */
    use HasFactory;

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return HasMany<WorkPackage, $this> */
    public function workPackages(): HasMany
    {
        return $this->hasMany(WorkPackage::class);
    }
}
