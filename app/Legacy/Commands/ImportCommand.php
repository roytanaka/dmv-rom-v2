<?php

namespace App\Legacy\Commands;

use App\Enums\LegacyImportStatus;
use App\Legacy\Import;
use App\Models\LegacyImportRun;
use Illuminate\Console\Command;

/**
 * `legacy:import` (spec #1114, ADR-0035 §4): one run of the Legacy import, and its report. The
 * scheduler runs it nightly at 04:30 where `LEGACY_IMPORT_ENABLED` is on (Beta); a developer
 * runs it by hand against the local Legacy Docker database.
 *
 * It fails (exit code 1) when the run rolled back or has errors, which is what blocks the Beta
 * and Cutover gates.
 */
class ImportCommand extends Command
{
    protected $signature = 'legacy:import
        {--final : The Cutover run: every warning counts as an error}
        {--allow-mass-delete : Let this one run delete more than 5% of a table}';

    protected $description = 'Copy the Legacy app\'s data into v2 (ADR-0035)';

    public function handle(Import $import): int
    {
        $run = $import->run(final: $this->option('final'), allowMassDelete: $this->option('allow-mass-delete'));

        $this->report($run);

        return $run->status->isClean() ? self::SUCCESS : self::FAILURE;
    }

    /** Print what the run row holds: how it ended, the counts per table, then each problem. */
    private function report(LegacyImportRun $run): void
    {
        $seconds = (int) $run->started_at->diffInSeconds($run->finished_at);
        $this->line("Legacy import: {$run->status->value} (run {$run->id}, {$seconds}s)");

        if ($run->status === LegacyImportStatus::Failed) {
            $this->line('Rolled back: nothing changed.');
        } else {
            $this->table(
                ['Table', 'Inserted', 'Updated', 'Deleted', 'Unchanged'],
                collect($run->counts)->map(fn (array $counts, string $table) => [$table, ...array_values($counts)])->values()->all(),
            );
        }

        foreach ($run->problems as $problem) {
            $line = ucfirst($problem['level'])." [{$problem['area']}] {$problem['message']}";
            $problem['level'] === 'error' ? $this->error($line) : $this->warn($line);
        }
    }
}
