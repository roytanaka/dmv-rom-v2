<?php

namespace App\Console\Commands;

use App\Models\Member;
use App\Models\SavedRememberToken;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Save every Member's remember_token and password hash by email before staging reseeds (#1022).
 * The staging deploy runs it just before `migrate:fresh --seed`; `remember-tokens:restore` puts
 * them back after. The remember cookie also carries a hash of the password hash, and the seeders
 * hash the demo password afresh, so the token alone would not do.
 *
 * Each email's row is replaced; rows for emails not found stay, so a reseed that failed halfway
 * cannot wipe the tokens saved before it. Refuses outside local and staging: production never
 * reseeds, and its tokens and hashes never leave its own database.
 */
class SaveRememberTokens extends Command
{
    protected $signature = 'remember-tokens:save';

    protected $description = 'Save each Member\'s remember token and password hash by email, before a staging reseed';

    public function handle(): int
    {
        if (! app()->environment('local', 'staging')) {
            $this->error('remember-tokens:save runs only in local and staging.');

            return self::FAILURE;
        }

        // A new staging database has no members table yet; there is nothing to save.
        if (! Schema::hasTable((new Member)->getTable())) {
            $this->info('No members table. Nothing to save.');

            return self::SUCCESS;
        }

        $rows = Member::query()
            ->whereNotNull('email')
            ->whereNotNull('remember_token')
            ->where('remember_token', '!=', '')
            ->get(['email', 'remember_token', 'password'])
            ->map(fn (Member $member) => [
                'email' => SavedRememberToken::normalize($member->email),
                'remember_token' => $member->remember_token,
                'password' => $member->password,
            ])
            ->unique('email');

        DB::connection('feedback')->transaction(function () use ($rows) {
            $rows->each(fn (array $row) => SavedRememberToken::updateOrCreate(
                ['email' => $row['email']],
                ['remember_token' => $row['remember_token'], 'password' => $row['password']],
            ));
        });

        $this->info("Saved {$rows->count()} remember tokens.");

        return self::SUCCESS;
    }
}
