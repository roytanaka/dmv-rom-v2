<?php

namespace App\Legacy;

use App\Enums\LegacyImportStatus;
use App\Legacy\Importers\ApplicantImporter;
use App\Legacy\Importers\BookingImporter;
use App\Legacy\Importers\DocumentImporter;
use App\Legacy\Importers\DonationImporter;
use App\Legacy\Importers\FlashMessageImporter;
use App\Legacy\Importers\GroupImporter;
use App\Legacy\Importers\HoursImporter;
use App\Legacy\Importers\InvitationImporter;
use App\Legacy\Importers\MemberDetailImporter;
use App\Legacy\Importers\MemberImporter;
use App\Legacy\Importers\MembershipImporter;
use App\Legacy\Importers\NewsImporter;
use App\Legacy\Importers\ObjectImporter;
use App\Legacy\Importers\RecordsSettingsImporter;
use App\Legacy\Importers\ReferenceListCheck;
use App\Legacy\Importers\SavedQueryImporter;
use App\Legacy\Importers\SchedulingImporter;
use App\Legacy\Importers\SignInImporter;
use App\Legacy\Importers\TourImporter;
use App\Mail\LegacyImportReport;
use App\Models\LegacyImportRun;
use App\Models\Member;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The Legacy import (spec #1114, ADR-0035 §4): copies the Legacy app's data into v2, one way.
 * Running it twice has the same effect as running it once.
 *
 * A run is one v2 transaction. Each {@see Importer} writes its area, then the run deletes what
 * Legacy no longer has. Anything that throws rolls the whole run back, so v2 keeps the previous
 * night's data. Work that cannot roll back (the document file copy) waits for the commit
 * ({@see Run::afterCommit()}). The run's report is a {@see LegacyImportRun} row, written outside the
 * transaction so that a failed run leaves one too.
 */
final class Import
{
    /**
     * The importers, in dependency order: an area comes after the areas its rows point at
     * (reference lists, Groups, Members, memberships and roles, then everything that points at
     * a Member).
     *
     * @var list<class-string<Importer>>
     */
    public const IMPORTERS = [
        ReferenceListCheck::class,
        GroupImporter::class,
        MemberImporter::class,
        MemberDetailImporter::class,
        MembershipImporter::class,
        // After Memberships: a Donation is recorded on a membership.
        DonationImporter::class,
        HoursImporter::class,
        // After Hours: a meeting's files attach to the meeting.
        DocumentImporter::class,
        NewsImporter::class,
        FlashMessageImporter::class,
        InvitationImporter::class,
        ObjectImporter::class,
        // Before Scheduling: a Sign-up names its Tour, and Tours are deleted after Sign-ups.
        TourImporter::class,
        // After Objects: a Gallery Interpreters Sign-up names the Objects it reserves.
        SchedulingImporter::class,
        // After Scheduling: a Booking's Shift takes the slots' Group, and slots map to Tours.
        BookingImporter::class,
        // The Records office (#1126): everything here points at Members or Groups.
        ApplicantImporter::class,
        RecordsSettingsImporter::class,
        SavedQueryImporter::class,
        SignInImporter::class,
    ];

    public function run(bool $final = false, bool $allowMassDelete = false): LegacyImportRun
    {
        $record = LegacyImportRun::create([
            'started_at' => now(),
            'status' => LegacyImportStatus::Running,
            'final' => $final,
        ]);

        $run = new Run($record->id, $final, $allowMassDelete);

        $failure = null;

        try {
            DB::transaction(function () use ($run) {
                foreach (self::IMPORTERS as $importer) {
                    app($importer)->import($run);
                    $run->flush();
                }

                $run->deleteUnseen();
            });
        } catch (Throwable $e) {
            report($e);
            $failure = $e;
        }

        if ($failure === null) {
            $run->committed();
        }

        // A failed run rolled back: nothing changed, so it has no counts. The problems found
        // before the throw stay in the report, under the reason the run failed.
        $record->update($failure === null ? [
            'finished_at' => now(),
            'status' => $this->status($run),
            'counts' => $run->countsByTable(),
            'problems' => $run->problems(),
        ] : [
            'finished_at' => now(),
            'status' => LegacyImportStatus::Failed,
            'counts' => [],
            'problems' => [
                ['level' => 'error', 'area' => 'run', 'message' => $this->reason($failure)],
                ...$run->problems(),
            ],
        ]);

        $this->notify($record);

        return $record;
    }

    /**
     * Mail the Support-operators about a run that failed or has errors. A clean run, or one with
     * warnings only, is silent. A mail that cannot be sent is logged: it never changes how the
     * run ended.
     */
    private function notify(LegacyImportRun $record): void
    {
        if ($record->status->isClean()) {
            return;
        }

        foreach (Member::query()->supportOperators()->whereNotNull('email')->get() as $operator) {
            try {
                Mail::to($operator)->send(new LegacyImportReport($record));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /** Why the run failed, in one line: the brake's own words, or the exception's class and message. */
    private function reason(Throwable $e): string
    {
        return $e instanceof DeletionBrake
            ? $e->getMessage()
            : 'The run threw and rolled back. '.$e::class.': '.$e->getMessage();
    }

    /** How a run that committed ended: its worst problem decides. */
    private function status(Run $run): LegacyImportStatus
    {
        $levels = array_column($run->problems(), 'level');

        return match (true) {
            in_array('error', $levels, true) => LegacyImportStatus::Errors,
            in_array('warning', $levels, true) => LegacyImportStatus::Warnings,
            default => LegacyImportStatus::Clean,
        };
    }
}
