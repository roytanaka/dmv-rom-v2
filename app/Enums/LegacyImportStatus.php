<?php

namespace App\Enums;

/**
 * How a Legacy import run ended (spec #1114). "Runs cleanly" in ADR-0035 §2 means no errors:
 * `Clean` or `Warnings`.
 */
enum LegacyImportStatus: string
{
    // Still going, or the process died before it could write an end.
    case Running = 'running';

    // Committed, with nothing to report.
    case Clean = 'clean';

    // Committed, with warnings only.
    case Warnings = 'warnings';

    // Committed, but at least one row was wrong enough to block the Beta and Cutover gates.
    case Errors = 'errors';

    // Threw, or tripped the deletion brake: rolled back, the previous data stays.
    case Failed = 'failed';

    /** Whether the run passes the gates: it committed and has no errors. */
    public function isClean(): bool
    {
        return $this === self::Clean || $this === self::Warnings;
    }
}
