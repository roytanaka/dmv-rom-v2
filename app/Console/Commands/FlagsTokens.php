<?php

namespace App\Console\Commands;

use App\Mcp\Servers\FlagsServer;
use Illuminate\Console\Command;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * List Flags tokens (ADR-0042 §11, #1088), or revoke one with `--revoke=<id>`. Mirrors
 * `feedback:tokens`: revoking deletes the token, so it stops working on the next request. The
 * tokens themselves are never shown: only their hashes are stored.
 */
class FlagsTokens extends Command
{
    protected $signature = 'flags:tokens {--revoke= : The id of the Flags token to revoke}';

    protected $description = 'List Flags tokens, or revoke one';

    public function handle(): int
    {
        $tokens = PersonalAccessToken::with('tokenable')
            ->orderBy('id')
            ->get()
            ->filter(fn (PersonalAccessToken $token) => in_array(FlagsServer::ABILITY, $token->abilities ?? [], true));

        if ($this->option('revoke') !== null) {
            $token = $tokens->firstWhere('id', (int) $this->option('revoke'));

            if ($token === null) {
                $this->error("No Flags token {$this->option('revoke')}.");

                return self::FAILURE;
            }

            $token->delete();
            $this->info("Flags token {$token->id} (\"{$token->name}\") revoked.");

            return self::SUCCESS;
        }

        $this->table(
            ['Id', 'Name', 'Owner', 'Created', 'Last used'],
            $tokens->map(fn (PersonalAccessToken $token) => [
                $token->id,
                $token->name,
                $token->tokenable?->email ?? '(no owner)',
                $token->created_at?->toDateTimeString(),
                $token->last_used_at?->toDateTimeString() ?? 'never',
            ])->all(),
        );

        return self::SUCCESS;
    }
}
