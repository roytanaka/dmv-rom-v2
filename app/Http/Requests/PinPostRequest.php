<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Pinning or unpinning a Post (spec #980, ticket #985). `authorize()` delegates to the
 * PostPolicy's `pin`: anyone who may post to the Post's Audience.
 */
class PinPostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('pin', $this->route('post'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'pinned' => ['required', 'boolean'],
        ];
    }
}
