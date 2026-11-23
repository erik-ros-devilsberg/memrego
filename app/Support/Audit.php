<?php

namespace App\Support;

use App\Models\AuditEvent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Writes the audit trail. Each security action calls it explicitly, where it
 * happens (no observers): the request says who did it and through what (a
 * session, or one of the user's tokens); no request means the console.
 */
final class Audit
{
    /**
     * @param  array<string, mixed>  $details
     */
    public static function record(?Request $request, string $action, Model $subject, array $details = [], ?int $projectId = null): AuditEvent
    {
        $actor = $request?->user();
        $token = $actor?->currentAccessToken();
        $byToken = $token instanceof PersonalAccessToken;

        return AuditEvent::create([
            'actor_id' => $actor?->getAuthIdentifier(),
            'actor_kind' => $actor === null ? 'console' : ($byToken ? 'token' : 'session'),
            'token_id' => $byToken ? $token->id : null,
            'action' => $action,
            'subject_type' => Str::snake(class_basename($subject)),
            'subject_id' => $subject->getKey(),
            'project_id' => $projectId,
            'details' => $details,
        ]);
    }
}
