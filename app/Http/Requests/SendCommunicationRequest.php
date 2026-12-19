<?php

namespace App\Http\Requests;

use App\Enums\AudienceKey;
use App\Http\Requests\Concerns\ValidatesPostContent;
use App\Support\Communications\Communication;
use App\Support\Communications\CommunicationAudiences;
use App\Support\Communications\CommunicationSender;
use App\Support\Mail\BroadcastAttachmentStorage;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

/**
 * Communications › Post or email (#1160, ADR-0043 §2). Entering Communications is the
 * authority (`enter-communications`); the Audience must be one the page offers this sender.
 * Refused: neither tick; Post to News with an Audience other than All Members (a Post has no
 * other org-wide Audience, ADR-0040); attachments without Email; attachments over
 * {@see BroadcastAttachmentStorage::MAX_BYTES} together (ADR-0024 §4). The subject doubles as the Post's title, so the Post's content rules
 * apply ({@see ValidatesPostContent}).
 */
class SendCommunicationRequest extends FormRequest
{
    use ValidatesPostContent {
        after as private postContentAfter;
    }

    public function authorize(): bool
    {
        return $this->user()->can('enter-communications');
    }

    /**
     * The subject arrives as `subject` and is the Post's `title`.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['title' => $this->input('subject')]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'audience' => ['required', 'string'],
            'parameter' => ['nullable', 'string'],
            'news' => ['boolean'],
            'email' => ['boolean'],
            'subject' => ['required', 'string', 'max:255'],
            ...$this->postContentRules(),
            'attachments' => ['array'],
            'attachments.*' => ['file'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [...$this->postContentAfter(), function (Validator $validator): void {
            $key = AudienceKey::tryFrom((string) $this->input('audience'));
            $parameter = $this->filled('parameter') ? (string) $this->input('parameter') : null;

            if (! $validator->errors()->has('audience') && ! app(CommunicationAudiences::class)->offers($this->user(), $key, $parameter)) {
                $validator->errors()->add('audience', __('communications.error.audience'));
            }

            if (! $this->boolean('news') && ! $this->boolean('email')) {
                $validator->errors()->add('news', __('communications.error.no_tick'));
            }

            if ($this->boolean('news') && $key !== AudienceKey::AllMembers) {
                $validator->errors()->add('news', __('communications.error.post_all_members'));
            }

            $files = $this->attachmentFiles();

            if ($files !== [] && ! $this->boolean('email')) {
                $validator->errors()->add('attachments', __('communications.error.attachments_email'));
            }

            if (array_sum(array_map(fn (UploadedFile $file): int => $file->getSize(), $files)) > BroadcastAttachmentStorage::MAX_BYTES) {
                $validator->errors()->add('attachments', __('communications.error.attachments_size', ['size' => BroadcastAttachmentStorage::MAX_MEGABYTES]));
            }
        }];
    }

    /**
     * The validated message, for {@see CommunicationSender}.
     */
    public function communication(): Communication
    {
        return new Communication(
            audience: AudienceKey::from($this->string('audience')->value()),
            parameter: $this->filled('parameter') ? $this->string('parameter')->value() : null,
            post: $this->boolean('news'),
            email: $this->boolean('email'),
            subject: $this->string('subject')->value(),
            body: $this->sanitizedBody(),
            attachments: $this->attachmentFiles(),
        );
    }

    /**
     * The uploaded attachment files, as a plain list.
     *
     * @return list<UploadedFile>
     */
    public function attachmentFiles(): array
    {
        return array_values(array_filter(
            (array) $this->file('attachments', []),
            fn ($file): bool => $file instanceof UploadedFile,
        ));
    }
}
