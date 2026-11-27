<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * How far one reader has read a project's chat: a person (`user_id`) or an
 * agent token (`token_id`), never both. Every message up to `last_read_id` is
 * read; a reader without a mark has read nothing.
 *
 * @property int $id
 * @property int $project_id
 * @property int|null $user_id
 * @property int|null $token_id
 * @property int $last_read_id
 */
#[Fillable(['project_id', 'user_id', 'token_id', 'last_read_id'])]
class ChatRead extends Model
{
    protected function casts(): array
    {
        return ['last_read_id' => 'integer'];
    }
}
