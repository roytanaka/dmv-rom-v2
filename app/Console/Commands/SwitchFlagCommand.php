<?php

namespace App\Console\Commands;

use App\Actions\SwitchFlag;
use App\Enums\FlagSwitchChannel;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * Switch a Feature flag on or off (ADR-0042 §11), for everyone (`--everyone`) or for the
 * Members with the given emails. One of the two is required, so a forgotten email list never
 * switches everyone. Off for everyone also clears the named Members. The switch is logged with
 * channel = command and the server account that ran it as the actor.
 */
class SwitchFlagCommand extends Command
{
    protected $signature = 'flags:switch
        {flag : The flag\'s name (see flags:list)}
        {state : on or off}
        {emails?* : Switch for the Members with these emails}
        {--everyone : Switch for everyone}';

    protected $description = 'Switch a Feature flag on or off for everyone or for named Members';

    public function handle(SwitchFlag $switchFlag): int
    {
        $flag = (string) $this->argument('flag');
        $state = (string) $this->argument('state');
        $emails = array_values($this->argument('emails'));
        $everyone = (bool) $this->option('everyone');

        if (! in_array($state, ['on', 'off'], true)) {
            $this->error("The state must be \"on\" or \"off\", not \"{$state}\".");

            return self::FAILURE;
        }

        if ($everyone === ($emails !== [])) {
            $this->error('Give either --everyone or one or more Member emails.');

            return self::FAILURE;
        }

        try {
            $switchFlag->handle($flag, $state === 'on', $emails, $this->actor(), FlagSwitchChannel::Command);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("{$flag} is now {$state} for ".($everyone ? 'everyone' : implode(', ', $emails)).'.');

        return self::SUCCESS;
    }

    /** The server account running the command: there is no signed-in Member on the shell. */
    private function actor(): string
    {
        return (getenv('USER') ?: get_current_user()) ?: 'unknown';
    }
}
