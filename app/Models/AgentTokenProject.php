<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One project an agent token reaches, with the token's settings there. Read and
 * written only through TokenScope.
 *
 * @property int $token_id
 * @property int $project_id
 * @property bool $human_sends_to_review
 * @property-read Project $project
 */
#[Fillable(['token_id', 'project_id', 'human_sends_to_review'])]
class AgentTokenProject extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['human_sends_to_review' => 'boolean'];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
