<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * The admin's view of the audit trail: the latest events, newest first, with
 * who did it (null once that user is gone), in which project, and for a user
 * subject its name while the account exists. Read only.
 */
class AuditEventController extends Controller
{
    private const LATEST = 500;

    public function index(): JsonResponse
    {
        $this->authorize('viewAny', AuditEvent::class);

        $events = AuditEvent::with(['actor:id,name', 'project:id,slug,name'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::LATEST)
            ->get();
        $userIds = $events->where('subject_type', 'user')->pluck('subject_id')->filter()->unique();
        $names = User::whereIn('id', $userIds)->pluck('name', 'id');

        return response()->json(['data' => $events->map(fn (AuditEvent $event) => [
            'id' => $event->id,
            'action' => $event->action,
            'actor_id' => $event->actor_id,
            'actor' => $event->actor === null ? null : ['id' => $event->actor->id, 'name' => $event->actor->name],
            'actor_kind' => $event->actor_kind,
            'token_id' => $event->token_id,
            'subject_type' => $event->subject_type,
            'subject_id' => $event->subject_id,
            'subject_name' => $event->subject_type === 'user' ? $names->get((int) $event->subject_id) : null,
            'project' => $event->project === null ? null : [
                'id' => $event->project->id,
                'slug' => $event->project->slug,
                'name' => $event->project->name,
            ],
            'details' => (object) $event->details,
            'created_at' => $event->created_at,
        ])]);
    }
}
