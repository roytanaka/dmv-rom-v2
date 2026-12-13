<?php

namespace Database\Seeders;

use App\Http\Middleware\AuthenticateFeedbackToken;
use App\Models\Member;
use Illuminate\Database\Seeder;

/**
 * Recreate the staging Feedback token on every reseed (ADR-0041 §6). Staging's
 * `migrate:fresh --seed` wipes `personal_access_tokens`, so this puts the seeded
 * Support-operator's token back from the secret in the `.env` (`FEEDBACK_MCP_TOKEN`) and
 * the same secret keeps working. Only its sha256 hash is stored: Sanctum looks a token
 * with no `|` up by that hash. The token's name, which its comments are signed with, comes
 * from `FEEDBACK_MCP_NAME`, or the Member's full name when empty. The repo is public, so
 * neither value is in the code. An empty secret, or no Support-operator, seeds nothing.
 */
class FeedbackTokenSeeder extends Seeder
{
    public function run(): void
    {
        $secret = trim((string) config('services.feedback_mcp.token'));

        if ($secret === '') {
            return;
        }

        $operator = Member::where('support_operator', true)->orderBy('id')->first();

        if ($operator === null) {
            return;
        }

        $name = trim((string) config('services.feedback_mcp.name')) ?: $operator->fullName();

        // Keyed on the hash so a reseed on a database that kept its tokens heals, never duplicates.
        $operator->tokens()->updateOrCreate(
            ['token' => hash('sha256', $secret)],
            ['name' => $name, 'abilities' => [AuthenticateFeedbackToken::ABILITY]],
        );
    }
}
