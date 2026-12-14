<?php

namespace App\Console\Commands;

use App\Models\Member;
use App\Models\SavedRememberToken;
use Illuminate\Console\Command;

/**
 * Put the remember tokens and password hashes saved by `remember-tokens:save` back after staging
 * reseeds (#1022). Each pair goes only to the Member with the same email (trimmed, lowercased);
 * a saved email that no longer exists is skipped. Every demo account's password is "password", so
 * putting the old hash back changes nothing a person types. If a seeder ever gives a demo account
 * a different password, empty `saved_remember_tokens` once, or the old hash keeps coming back. Laravel accepts a remember cookie only when the Member with
 * the cookie's id holds that exact token, so a cookie can never sign in someone else. Refuses
 * outside local and staging.
 */
class RestoreRememberTokens extends Command
{
    protected $signature = 'remember-tokens:restore';

    protected $description = 'Put saved remember tokens and password hashes back on the Members with the same email, after a staging reseed';

    public function handle(): int
    {
        if (! app()->environment('local', 'staging')) {
            $this->error('remember-tokens:restore runs only in local and staging.');

            return self::FAILURE;
        }

        $saved = SavedRememberToken::query()->get()->keyBy('email');

        $restored = 0;

        Member::query()->whereNotNull('email')->each(function (Member $member) use ($saved, &$restored) {
            $row = $saved->get(SavedRememberToken::normalize($member->email));

            if ($row === null) {
                return;
            }

            Member::withoutTimestamps(fn () => $member->forceFill([
                'remember_token' => $row->remember_token,
                'password' => $row->password,
            ])->saveQuietly());
            $restored++;
        });

        $this->info("Restored {$restored} remember tokens.");

        return self::SUCCESS;
    }
}
