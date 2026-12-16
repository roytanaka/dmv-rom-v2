<?php

namespace App\Support;

/**
 * The deployed app version (#673, #1089, ADR-0029 §11, ADR-0042 §15), read from the
 * version.json that scripts/deploy.sh writes: the Version the deploy workflow passed, the
 * commit and the deploy instant (UTC). Null in local development, where no deploy wrote
 * the file.
 *
 * Production reports the Version, such as `0.4.1`. Staging runs ahead of every Release, so
 * it reports the last Version plus the short commit, such as `0.4.1+a2b699e` (`0.0.0+…`
 * before the first tag). The footer shows it on every page, and each Feedback item stores it.
 */
final class AppVersion
{
    /**
     * @return array{version: string, deployedAt: string}|null
     */
    public static function current(): ?array
    {
        $file = config('app.version');

        if (! isset($file['commit'], $file['deployed_at'])) {
            return null;
        }

        $version = $file['version'] ?? '0.0.0';

        if (! app()->environment('production')) {
            $version .= '+'.substr($file['commit'], 0, 7);
        }

        return [
            'version' => $version,
            'deployedAt' => $file['deployed_at'],
        ];
    }

    /** The version string, "0.4.1" or "0.4.1+a2b699e", or null. */
    public static function label(): ?string
    {
        return self::current()['version'] ?? null;
    }
}
