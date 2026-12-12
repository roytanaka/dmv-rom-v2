<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesPostContent;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Editing a Post (ADR-0040, ADR-0017 §4). Only the content changes: the author, Audience and
 * Group are fixed at creation. `authorize()` delegates to the PostPolicy.
 */
class UpdatePostRequest extends FormRequest
{
    use ValidatesPostContent;

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('post'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return $this->postContentRules();
    }
}
