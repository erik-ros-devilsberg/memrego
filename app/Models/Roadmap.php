<?php

namespace App\Models;

use Database\Factories\RoadmapFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One scenario for a project's future: a name, a description and milestones in
 * order. A project may hold several; a product owner marks one chosen (at most
 * one per project, kept by the choose endpoint). Rules live in RoadmapPolicy.
 *
 * @property-read Project $project
 */
#[Fillable(['project_id', 'name', 'description', 'chosen', 'created_by'])]
class Roadmap extends Model
{
    /** @use HasFactory<RoadmapFactory> */
    use HasFactory;

    protected $attributes = [
        'chosen' => false,
    ];

    protected function casts(): array
    {
        return [
            'chosen' => 'boolean',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<RoadmapComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(RoadmapComment::class);
    }

    /** @return HasMany<Milestone, $this> */
    public function milestones(): HasMany
    {
        return $this->hasMany(Milestone::class)->orderBy('position')->orderBy('id');
    }

    /**
     * What the roadmap row reads, batched so a list costs a fixed number of
     * queries.
     *
     * @param  Builder<Roadmap>  $query
     */
    public function scopeWithRow(Builder $query): void
    {
        $query->withCount('comments as comment_count')->with(self::rowRelations());
    }

    /**
     * The single-model equivalent of {@see scopeWithRow}.
     */
    public function loadRow(): static
    {
        return $this->loadCount('comments as comment_count')->load(self::rowRelations());
    }

    /**
     * @return array<int|string, mixed>
     */
    private static function rowRelations(): array
    {
        return ['creator', 'milestones' => fn ($q) => $q->withCount('comments as comment_count')];
    }
}
