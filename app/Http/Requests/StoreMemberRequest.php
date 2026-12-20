<?php

namespace App\Http\Requests;

use App\Enums\Category;
use App\Models\Member;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Add member (#1215, ADR-0038 §5): names, an optional email and the starting Category, any value.
 * The email stays unique to one Member (ADR-0001).
 */
class StoreMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Member::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'lowercase', 'email', 'max:255', Rule::unique(Member::class)],
            'category' => ['required', Rule::enum(Category::class)],
        ];
    }
}
