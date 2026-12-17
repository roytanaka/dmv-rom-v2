<?php

namespace App\Mail;

use App\Enums\LegacyImportStatus;
use App\Legacy\Import;
use App\Models\LegacyImportRun;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The Legacy import's report to the Support-operator (spec #1114, ADR-0035 §4): how the run
 * ended, what it changed per table and each problem. {@see Import} sends it only for a run that
 * failed or has errors, in the operator's locale; a clean night is silent.
 */
class LegacyImportReport extends Mailable
{
    public function __construct(public LegacyImportRun $run) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->heading());
    }

    public function content(): Content
    {
        $lines = ['id' => $this->run->id, 'date' => $this->run->started_at->timezone(config('app.org_timezone'))->format('Y-m-d H:i')];

        return new Content(
            markdown: 'mail.legacy-import-report',
            with: [
                'heading' => $this->heading(),
                'intro' => $this->failed()
                    ? __('legacy_import.mail.intro.failed', $lines)
                    : __('legacy_import.mail.intro.errors', $lines),
                'counts' => $this->run->counts,
                // Errors first: they are why the mail was sent.
                'problems' => [...$this->run->problemsOf('error'), ...$this->run->problemsOf('warning')],
            ],
        );
    }

    /** The subject, and the mail's first line. */
    private function heading(): string
    {
        return $this->failed()
            ? __('legacy_import.mail.subject.failed', ['id' => $this->run->id])
            : __('legacy_import.mail.subject.errors', ['id' => $this->run->id]);
    }

    private function failed(): bool
    {
        return $this->run->status === LegacyImportStatus::Failed;
    }
}
