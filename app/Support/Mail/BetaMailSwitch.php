<?php

namespace App\Support\Mail;

/**
 * The Beta mail-off switch (ADR-0035 §6), read in one place. When on, the daily mail pass writes
 * nothing, every Notice is off (ADR-0038), composer sends are held (ADR-0043 §7), and every page
 * shows the Beta banner (ADR-0035 §6, #1178). The config
 * key keeps its first name, `mail.daily_pass_off`, so the env var does not change.
 */
final class BetaMailSwitch
{
    public static function on(): bool
    {
        return (bool) config('mail.daily_pass_off');
    }
}
