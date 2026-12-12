<?php

namespace App\Http\Requests\Concerns;

use App\Support\Mail\HtmlSanitizer;
use Closure;
use Illuminate\Validation\Validator;

/**
 * A Post's title and body, shared by create and edit (ADR-0040). The body is reduced to the
 * Broadcast allowlist ({@see HtmlSanitizer}); a body with no text left after that is refused.
 */
trait ValidatesPostContent
{
    private ?string $sanitizedBody = null;

    /**
     * @return array<string, array<mixed>>
     */
    protected function postContentRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string'],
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
            if ($validator->errors()->has('body')) {
                return;
            }

            if (trim(strip_tags($this->sanitizedBody())) === '') {
                $validator->errors()->add('body', __('news.error.body_empty', ['attribute' => __('news.form.body')]));
            }
        }];
    }

    /** The body as it is stored: sanitised. */
    public function sanitizedBody(): string
    {
        return $this->sanitizedBody ??= app(HtmlSanitizer::class)->sanitize($this->string('body')->value());
    }
}
