<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An account on the admin's users page: who they are and how many projects
 * they are on, never a secret. `can.delete` is false on the last admin
 * (`$lastAdmin`), whom deleting refuses.
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    public function __construct(User $user, private readonly User $viewer, private readonly bool $lastAdmin)
    {
        parent::__construct($user);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'is_admin' => $this->is_admin,
            'projects_count' => $this->projects_count,
            'created_at' => $this->created_at,
            'can' => [
                'delete' => $this->viewer->can('delete', $this->resource) && ! ($this->is_admin && $this->lastAdmin),
            ],
        ];
    }
}
