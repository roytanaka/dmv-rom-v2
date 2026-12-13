<?php

namespace App\Console\Commands;

use App\Http\Middleware\AuthenticateFeedbackToken;
use App\Models\Member;
use Illuminate\Console\Command;

/**
 * Create a Feedback token (ADR-0041) for a Support-operator, so an assistant can work the
 * feedback board through the MCP server. The token's name is the name its comments are
 * signed with, the Member's full name unless `--name` says otherwise. The token is printed
 * once, as the last line; only its hash is stored. It lasts until revoked
 * (`feedback:tokens --revoke`).
 */
class CreateFeedbackToken extends Command
{
    protected $signature = 'feedback:token
        {email : The Support-operator\'s email address}
        {--name= : The name the token\'s comments are signed with (default: the Member\'s full name)}';

    protected $description = 'Create a Feedback token for the feedback MCP server and print it once';

    public function handle(): int
    {
        $email = $this->argument('email');
        $member = Member::where('email', $email)->first();

        if ($member === null) {
            $this->error("No Member with email \"{$email}\".");

            return self::FAILURE;
        }

        // Direct predicate, never a Gate (ADR-0017 §5).
        if (! $member->isSupportOperator()) {
            $this->error("{$email} is not a Support-operator.");

            return self::FAILURE;
        }

        $name = trim((string) $this->option('name')) ?: $member->fullName();
        $token = $member->createToken($name, [AuthenticateFeedbackToken::ABILITY]);

        $this->info("Feedback token {$token->accessToken->id} for {$email}, signed \"{$name}\". It is shown only once:");
        $this->line($token->plainTextToken);

        return self::SUCCESS;
    }
}
