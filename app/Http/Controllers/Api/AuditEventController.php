<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuditEventResource;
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

        return response()->json(['data' => $events->map(fn (AuditEvent $event) => new AuditEventResource(
            $event,
            $event->subject_type === 'user' ? $names->get((int) $event->subject_id) : null,
        ))]);
    }
}
