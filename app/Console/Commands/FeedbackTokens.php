<?php

namespace App\Console\Commands;

use App\Http\Middleware\AuthenticateFeedbackToken;
use Illuminate\Console\Command;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * List Feedback tokens (ADR-0041), or revoke one with `--revoke=<id>`. Revoking deletes the
 * token, so it stops working on the next request. The tokens themselves are never shown:
 * only their hashes are stored.
 */
class FeedbackTokens extends Command
{
    protected $signature = 'feedback:tokens {--revoke= : The id of the Feedback token to revoke}';

    protected $description = 'List Feedback tokens, or revoke one';

    public function handle(): int
    {
        $tokens = PersonalAccessToken::with('tokenable')
            ->orderBy('id')
            ->get()
            ->filter(fn (PersonalAccessToken $token) => in_array(AuthenticateFeedbackToken::ABILITY, $token->abilities ?? [], true));

        if ($this->option('revoke') !== null) {
            $token = $tokens->firstWhere('id', (int) $this->option('revoke'));

            if ($token === null) {
                $this->error("No Feedback token {$this->option('revoke')}.");

                return self::FAILURE;
            }

            $token->delete();
            $this->info("Feedback token {$token->id} (\"{$token->name}\") revoked.");

            return self::SUCCESS;
        }

        $this->table(
            ['Id', 'Signed as', 'Owner', 'Created', 'Last used'],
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
