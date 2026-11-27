<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * One message in a project's chat, shared by its members and their agents. It
 * names its person (`user_id`: who wrote it, or the agent's owner) and, from an
 * agent, the agent by its token's name (`agent_name`, kept when the token is
 * revoked). Agents report progress here; questions about the work go to story
 * and work package comments. Read state is per reader (ChatRead).
 *
 * @property int $id
 * @property int $project_id
 * @property int|null $user_id
 * @property int|null $token_id
 * @property string|null $agent_name
 * @property string $sender
 * @property string $body
 */
#[Fillable(['project_id', 'user_id', 'token_id', 'agent_name', 'sender', 'body'])]
class ChatMessage extends Model
{
    public const AGENT = 'agent';

    public const HUMAN = 'human';

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<PersonalAccessToken, $this> */
    public function token(): BelongsTo
    {
        return $this->belongsTo(PersonalAccessToken::class, 'token_id');
    }
}
