<?php

namespace App\Console\Commands;

use App\Models\Member;
use App\Models\SavedRememberToken;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Save every Member's remember_token by email before staging reseeds (#1022). The staging
 * deploy runs it just before `migrate:fresh --seed`; `remember-tokens:restore` puts the tokens
 * back after. Replaces what was saved before. Refuses outside local and staging: production
 * never reseeds, and its tokens stay where they are.
 */
class SaveRememberTokens extends Command
{
    protected $signature = 'remember-tokens:save';

    protected $description = 'Save each Member\'s remember token by email, before a staging reseed';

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
            ->get(['email', 'remember_token'])
            ->map(fn (Member $member) => [
                'email' => SavedRememberToken::normalize($member->email),
                'remember_token' => $member->remember_token,
            ])
            ->unique('email');

        DB::connection('feedback')->transaction(function () use ($rows) {
            SavedRememberToken::query()->delete();
            $rows->each(fn (array $row) => SavedRememberToken::create($row));
        });

        $this->info("Saved {$rows->count()} remember tokens.");

        return self::SUCCESS;
    }
}
