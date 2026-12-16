<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Clearing a project's chat up to and including one message (`through`, its
 * id). The dashboard picks the last message of a day in the viewer's own
 * timezone, so what goes is exactly what it counted.
 */
class ClearChatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('clearChat', $this->route('project'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'through' => ['required', 'integer', 'min:1'],
        ];
    }
}
