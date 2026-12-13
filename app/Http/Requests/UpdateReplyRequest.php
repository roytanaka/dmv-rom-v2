<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesReply;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A Guest setting their own Reply (ADR-0034 §10): only the signed-in Member's own row, and
 * only until Closed. The super-tier gets no exception here.
 */
class UpdateReplyRequest extends FormRequest
{
    use ValidatesReply;

    public function authorize(): bool
    {
        return $this->route('invitation')->takesReplyFrom($this->user());
    }

    /**
     * `from` names where to return after the Reply. Only the Dashboard (#1028) is taken;
     * without it the Guest returns to the Invitation page. A fixed name, never a URL.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->replyRules($this->route('invitation')),
            'from' => ['nullable', Rule::in(['dashboard'])],
        ];
    }
}
