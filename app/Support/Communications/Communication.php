<?php

namespace App\Support\Communications;

use App\Enums\AudienceKey;
use Illuminate\Http\UploadedFile;

/**
 * One Communications › Post or email message, as validated (ADR-0043 §2): the org-wide Audience
 * (its key and the parameter that pins it), which of Post to News and Email are ticked, and what
 * goes out. {@see CommunicationSender} sends it.
 */
final class Communication
{
    /**
     * @param  list<UploadedFile>  $attachments
     */
    public function __construct(
        public readonly AudienceKey $audience,
        public readonly ?string $parameter,
        public readonly bool $post,
        public readonly bool $email,
        public readonly string $subject,
        public readonly string $body,
        public readonly array $attachments,
    ) {}
}
