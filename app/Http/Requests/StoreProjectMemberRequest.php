<?php

namespace App\Http\Requests;

use App\Models\ProjectRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProjectMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Policy gates run in the controller.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // Members are added by email so an owner can invite someone who has no
        // account yet — the controller finds-or-creates the user, then guards
        // against double-adding an existing member.
        return [
            'email' => ['required', 'email', 'max:255'],
            'name' => ['nullable', 'string', 'max:255'],
            'role' => ['required', Rule::in(ProjectRole::all())],
        ];
    }
}
