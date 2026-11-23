<?php

namespace App\Http\Resources;

use App\Models\AuditEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One audit event for the admin's audit log: who did it (null once that user
 * is gone), in which project, and for a user subject its name while the
 * account exists (`$subjectName`).
 *
 * @mixin AuditEvent
 */
class AuditEventResource extends JsonResource
{
    public function __construct(AuditEvent $event, private readonly ?string $subjectName)
    {
        parent::__construct($event);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action,
            'actor_id' => $this->actor_id,
            'actor' => $this->actor === null ? null : ['id' => $this->actor->id, 'name' => $this->actor->name],
            'actor_kind' => $this->actor_kind,
            'token_id' => $this->token_id,
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            'subject_name' => $this->subjectName,
            'project' => $this->project === null ? null : [
                'id' => $this->project->id,
                'slug' => $this->project->slug,
                'name' => $this->project->name,
            ],
            'details' => (object) $this->details,
            'created_at' => $this->created_at,
        ];
    }
}
