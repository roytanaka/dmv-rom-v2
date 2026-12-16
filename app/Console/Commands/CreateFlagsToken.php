<?php

namespace App\Console\Commands;

use App\Mcp\Servers\FlagsServer;
use App\Models\Member;
use Illuminate\Console\Command;

/**
 * Create a Flags token (ADR-0042 §11, #1088) for a Support-operator, so an assistant can list
 * and switch Feature flags through the flag MCP server. Mirrors `feedback:token`: the token is
 * named for the Member's full name unless `--name` says otherwise, printed once as the last
 * line, and only its hash is stored. It lasts until revoked (`flags:tokens --revoke`).
 */
class CreateFlagsToken extends Command
{
    protected $signature = 'flags:token
        {email : The Support-operator\'s email address}
        {--name= : The token\'s name (default: the Member\'s full name)}';

    protected $description = 'Create a Flags token for the flag MCP server and print it once';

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
        $token = $member->createToken($name, [FlagsServer::ABILITY]);

        $this->info("Flags token {$token->accessToken->id} for {$email}, named \"{$name}\". It is shown only once:");
        $this->line($token->plainTextToken);

        return self::SUCCESS;
    }
}
