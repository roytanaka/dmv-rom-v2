<?php

namespace App\Support\Mail;

use App\Support\Notices\NoticeDelivery;

/**
 * The Beta mail-off switch (ADR-0035 §6), read in one place. When on, the daily mail pass writes
 * nothing, no Notice is queued (ADR-0038, checked once in {@see NoticeDelivery}, #1281), composer
 * and Invitation sends are held (ADR-0043 §7, {@see BroadcastWriter}), and every page shows the
 * Beta banner (ADR-0035 §6, #1178). Account email is never covered. The config
 * key keeps its first name, `mail.daily_pass_off`, so the env var does not change.
 */
final class BetaMailSwitch
{
    public static function on(): bool
    {
        return (bool) config('mail.daily_pass_off');
    }
}
