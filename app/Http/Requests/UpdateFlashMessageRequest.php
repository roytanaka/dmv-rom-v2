<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesFlashMessageContent;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Editing a Flash Message (ADR-0043 §3): the body and end date change; the author, Audience and
 * Group are fixed. Hidden rows are untouched, so an edit brings it back to nobody.
 */
class UpdateFlashMessageRequest extends FormRequest
{
    use ValidatesFlashMessageContent;

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('flashMessage'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return $this->flashContentRules();
    }
}
