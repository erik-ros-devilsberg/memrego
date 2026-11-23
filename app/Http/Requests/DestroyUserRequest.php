<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Deleting an account. Your own needs your current password, so a stolen
 * session cookie alone cannot delete it; an admin deleting someone else is
 * not asked.
 */
class DestroyUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Policy gate runs in the controller.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $target = $this->route('user');
        $own = $target instanceof User && $this->user()?->is($target);

        return $own ? ['password' => ['required', 'string', 'current_password']] : [];
    }
}
