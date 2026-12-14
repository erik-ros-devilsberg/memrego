<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Taking back a sprint's approval. Whoever may approve may take it back, so it
 * is the approve ability (a product owner, never a token). Any body is ignored.
 */
class UnapproveSprintRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('approve', $this->route('sprint'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
