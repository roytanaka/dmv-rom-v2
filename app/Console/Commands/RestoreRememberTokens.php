<?php

namespace App\Console\Commands;

use App\Models\Member;
use App\Models\SavedRememberToken;
use Illuminate\Console\Command;

/**
 * Put the remember tokens saved by `remember-tokens:save` back after staging reseeds (#1022).
 * Each token goes only to the Member with the same email (trimmed, lowercased); a saved email
 * that no longer exists is skipped. Laravel accepts a remember cookie only when the Member with
 * the cookie's id holds that exact token, so a cookie can never sign in someone else. Refuses
 * outside local and staging.
 */
class RestoreRememberTokens extends Command
{
    protected $signature = 'remember-tokens:restore';

    protected $description = 'Put saved remember tokens back on the Members with the same email, after a staging reseed';

    public function handle(): int
    {
        if (! app()->environment('local', 'staging')) {
            $this->error('remember-tokens:restore runs only in local and staging.');

            return self::FAILURE;
        }

        $saved = SavedRememberToken::query()->pluck('remember_token', 'email');

        $restored = 0;

        Member::query()->whereNotNull('email')->each(function (Member $member) use ($saved, &$restored) {
            $token = $saved->get(SavedRememberToken::normalize($member->email));

            if ($token === null) {
                return;
            }

            Member::withoutTimestamps(fn () => $member->forceFill(['remember_token' => $token])->saveQuietly());
            $restored++;
        });

        $this->info("Restored {$restored} remember tokens.");

        return self::SUCCESS;
    }
}
