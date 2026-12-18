<?php

namespace App\Http\Requests\Concerns;

use App\Support\Mail\HtmlSanitizer;
use App\Support\OrgTime;
use Closure;
use Illuminate\Validation\Validator;

/**
 * A Flash Message's body and end date, shared by create and edit (ADR-0043 §3). The body is
 * reduced to the Post allowlist ({@see HtmlSanitizer}, which has no images); one with no text left
 * is refused. The end date is required and not before today on the org clock.
 */
trait ValidatesFlashMessageContent
{
    private ?string $sanitizedBody = null;

    /**
     * @return array<string, array<mixed>>
     */
    protected function flashContentRules(): array
    {
        return [
            'body' => ['required', 'string'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.OrgTime::today()->toDateString()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'body.required' => __('communications.flash.error.body'),
            'ends_on.required' => __('communications.flash.error.ends_on'),
            'ends_on.date_format' => __('communications.flash.error.ends_on'),
            'ends_on.after_or_equal' => __('communications.flash.error.ends_on_past'),
        ];
    }

    /**
     * Refuse a body that sanitises down to nothing.
     *
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $validator->errors()->has('body') && trim(strip_tags($this->sanitizedBody())) === '') {
                $validator->errors()->add('body', __('communications.flash.error.body'));
            }
        }];
    }

    /** The body as it is stored: sanitised. */
    public function sanitizedBody(): string
    {
        return $this->sanitizedBody ??= app(HtmlSanitizer::class)->sanitize($this->string('body')->value());
    }
}
