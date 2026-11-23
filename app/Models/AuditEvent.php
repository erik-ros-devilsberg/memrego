<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One security action, as it happened: who (a user through a session or one
 * of their tokens, or nobody from the console), what, to which subject, in
 * which project, when. Append-only: written once by `App\Support\Audit`,
 * never changed or deleted through the app.
 *
 * @property int|null $actor_id
 * @property string $actor_kind session|token|console
 * @property int|null $token_id
 * @property string $action
 * @property string $subject_type
 * @property int|null $subject_id
 * @property int|null $project_id
 * @property array<string, mixed> $details
 */
#[Fillable(['actor_id', 'actor_kind', 'token_id', 'action', 'subject_type', 'subject_id', 'project_id', 'details'])]
class AuditEvent extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public function save(array $options = []): bool
    {
        if ($this->exists) {
            throw new LogicException('An audit event is never changed.');
        }

        return parent::save($options);
    }

    public function delete(): never
    {
        throw new LogicException('An audit event is never deleted.');
    }
}
