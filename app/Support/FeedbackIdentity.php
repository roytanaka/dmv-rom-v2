<?php

namespace App\Support;

/**
 * How the Feedback tool knows who a Tester is (ADR-0029 §15, ADR-0035 §8 as amended
 * 2026-10-27).
 *
 * On staging and local, logins are shared, so the tool knows a Tester only by what they
 * type. On Beta, each Tester signs in as themselves, so the tool "uses account identity":
 * a Tester reads only their own items, and a Follower's address is the account's email.
 *
 * This is the one predicate for that. Beta is the production install (ADR-0035), so it is
 * on in production and off everywhere else (#1186). {@see self::CONFIG_KEY}, when set, wins:
 * tests force it on with `TestCase::forceAccountIdentity()`.
 */
final class FeedbackIdentity
{
    public const CONFIG_KEY = 'feedback.account_identity';

    public static function usesAccountIdentity(): bool
    {
        return (bool) config(self::CONFIG_KEY, app()->isProduction());
    }
}
