<?php

namespace App\Console\Commands;

use App\Support\Flags\Flags;
use Illuminate\Console\Command;

/**
 * List the Feature flags (ADR-0042 §11): each flag's name, who it is on for, and its cleanup
 * issue. The same state the Flag status page shows.
 */
class ListFlags extends Command
{
    protected $signature = 'flags:list';

    protected $description = 'List the Feature flags and who each is on for';

    public function handle(): int
    {
        $this->table(['Flag', 'On for', 'Cleanup issue'], array_map(fn (array $flag) => [
            $flag['name'],
            match (true) {
                $flag['everyone'] => 'Everyone',
                $flag['members'] === [] && $flag['groups'] === [] => 'No one',
                default => implode(', ', [
                    ...array_map(fn (string $group) => "Group: {$group}", $flag['groups']),
                    ...$flag['members'],
                ]),
            },
            $flag['cleanupIssue'] ? "#{$flag['cleanupIssue']}" : 'None',
        ], Flags::states()));

        return self::SUCCESS;
    }
}
