<?php

namespace App\Support\Sentry;

use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\EventHint;

/**
 * The `before_send` scrubber for Sentry (ADR-0024 §10, #493). Member data stays out of error
 * payloads: every email address in an event's message, exception messages, breadcrumbs, request
 * data and extra context is replaced with {@see REDACTED} before the event leaves the server.
 * An SMTP rejection names its recipient, and log breadcrumbs carry whatever the log line held,
 * so this runs on every event, not only the Drain's.
 *
 * A static method rather than a closure, so `php artisan config:cache` can still cache
 * config/sentry.php.
 */
class ScrubEmailAddresses
{
    public const REDACTED = '[email]';

    /** Loose on purpose: a false positive costs a redacted word, a miss leaks an address. */
    private const PATTERN = '/[A-Z0-9._%+\-]+@[A-Z0-9\-]+(?:\.[A-Z0-9\-]+)*\.[A-Z]{2,}/i';

    public static function beforeSend(Event $event, ?EventHint $hint = null): Event
    {
        if ($event->getMessage() !== null) {
            $event->setMessage(
                self::scrub($event->getMessage()),
                self::scrubArray($event->getMessageParams()),
                $event->getMessageFormatted() === null ? null : self::scrub($event->getMessageFormatted()),
            );
        }

        foreach ($event->getExceptions() as $exception) {
            $exception->setValue(self::scrub($exception->getValue()));
        }

        $event->setBreadcrumb(array_map(self::scrubBreadcrumb(...), $event->getBreadcrumbs()));
        $event->setRequest(self::scrubArray($event->getRequest()));
        $event->setExtra(self::scrubArray($event->getExtra()));

        return $event;
    }

    public static function scrub(string $text): string
    {
        return preg_replace(self::PATTERN, self::REDACTED, $text) ?? $text;
    }

    private static function scrubBreadcrumb(Breadcrumb $breadcrumb): Breadcrumb
    {
        return new Breadcrumb(
            $breadcrumb->getLevel(),
            $breadcrumb->getType(),
            $breadcrumb->getCategory(),
            $breadcrumb->getMessage() === null ? null : self::scrub($breadcrumb->getMessage()),
            self::scrubArray($breadcrumb->getMetadata()),
            $breadcrumb->getTimestamp(),
        );
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private static function scrubArray(array $values): array
    {
        $scrubbed = [];

        foreach ($values as $key => $value) {
            $key = is_string($key) ? self::scrub($key) : $key;

            $scrubbed[$key] = match (true) {
                is_string($value) => self::scrub($value),
                is_array($value) => self::scrubArray($value),
                default => $value,
            };
        }

        return $scrubbed;
    }
}
