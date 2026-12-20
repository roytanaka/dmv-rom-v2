<?php

namespace App\Legacy\Importers;

use App\Legacy\DateText;
use App\Legacy\Importer;
use App\Legacy\Run;
use App\Legacy\TableSync;
use App\Models\Donation;
use App\Models\GroupMember;

/**
 * Donations (spec #1205, #1214, ADR-0038 §16), on the memberships {@see MembershipImporter} wrote.
 *
 * - **`donations`**, Les Amis' history of gifts: each row is a Donation with its amount. An
 *   amount of 0 is none, as Legacy shows it.
 * - **The Friends Group rosters' `DonationDate`**: each row's date is a Donation with no amount.
 *   Legacy writes a Les Amis gift to both places, so a roster date that a `donations` row of the
 *   same Member and Group already holds is that gift, kept once with its amount. The date is the
 *   last gift only: when Legacy writes the next one over it, the Donation's date follows.
 *
 * Zero dates are no gift. Legacy's permissive SQL mode let in dates with no day or month: a year
 * alone (`2021-00-00`) is January 1 of it, and a month with no day (`2021-06-00`) its first. A donation whose membership v2 does not have is left out, counted in
 * one warning per Legacy table. Donations are Legacy-sourced: one made in v2 goes on the next run.
 */
final class DonationImporter implements Importer
{
    public const OWNED = ['group_member_id', 'date', 'amount'];

    public const DONATIONS = 'donations';

    /** The `legacy_keys` source of a roster row's date: a column on the row, not a row. */
    public const DONATION_DATE = 'DonationDate';

    private Run $run;

    private TableSync $donations;

    /** @var array<string, true> "symbol:MemberID:date" of every gift `donations` holds */
    private array $gifts = [];

    public function import(Run $run): void
    {
        $this->run = $run;
        $this->donations = $run->sync(Donation::class, self::OWNED);

        $this->history();

        foreach (GroupImporter::TAKES_DONORS as $symbol) {
            $this->roster($symbol);
        }
    }

    /** `donations`: one Donation per row, with its amount. */
    private function history(): void
    {
        $legacy = $this->run->legacy;
        $undated = [];
        $orphans = [];

        foreach ($legacy->rows($legacy->table(self::DONATIONS)->orderBy('ID')) as $row) {
            $date = $this->date($row, $undated);

            if ($date === null) {
                continue;
            }

            $symbol = trim((string) $row->committee);
            $this->gifts["{$symbol}:{$row->MemberID}:{$date}"] = true;
            $membershipId = $this->run->idOf(GroupMember::class, $symbol, (string) $row->MemberID);

            if ($membershipId === null) {
                $orphans[] = (int) $row->MemberID;

                continue;
            }

            $amount = (int) $row->DonationAmount;

            $this->donations->put(self::DONATIONS, (int) $row->ID, [
                'group_member_id' => $membershipId,
                'date' => $date,
                'amount' => $amount === 0 ? null : number_format($amount, 2, '.', ''),
            ]);
        }

        $this->reportUndated(self::DONATIONS, $undated);
        $this->reportOrphans(self::DONATIONS, $orphans);
    }

    /** One Friends Group's roster: a Donation per Member and date. */
    private function roster(string $symbol): void
    {
        $legacy = $this->run->legacy;

        $undated = [];
        $orphans = [];

        foreach ($legacy->rows($legacy->table($symbol)->whereNotNull('DonationDate')->orderBy('ID')) as $row) {
            $date = $this->date($row, $undated);

            // A gift `donations` holds, or a second roster row of the Member with the same date.
            if ($date === null || isset($this->gifts["{$symbol}:{$row->MemberID}:{$date}"])) {
                continue;
            }

            $this->gifts["{$symbol}:{$row->MemberID}:{$date}"] = true;

            $membershipId = $this->run->idOf(GroupMember::class, $symbol, (string) $row->MemberID);

            if ($membershipId === null) {
                $orphans[] = (int) $row->MemberID;

                continue;
            }

            // Keyed on the roster row: Legacy overwrites the date with the next gift, so does v2.
            $this->donations->put("{$symbol}:".self::DONATION_DATE, (int) $row->ID, [
                'group_member_id' => $membershipId,
                'date' => $date,
                'amount' => null,
            ]);
        }

        $this->reportUndated($symbol, $undated);
        $this->reportOrphans($symbol, $orphans);
    }

    /**
     * A row's `DonationDate` as `Y-m-d`, or null for none. A zero date is no date. A year alone
     * (`2021-00-00`) is January 1 of it, a month with no day (`2021-06-00`) its first. Any other
     * text that is not a date is kept in `$undated` for one warning per table.
     *
     * @param  list<string>  $undated
     */
    private function date(object $row, array &$undated): ?string
    {
        $text = trim((string) $row->DonationDate);

        if (DateText::isBlank($text)) {
            return null;
        }

        if (preg_match('/^(\d{4})-(\d{1,2})-0{1,2}$/', $text, $parts) === 1) {
            $text = sprintf('%s-%02d-01', $parts[1], max(1, (int) $parts[2]));
        }

        $date = DateText::date($text);

        if ($date === null) {
            $undated[] = $text;
        }

        return $date;
    }

    /** @param  list<string>  $undated */
    private function reportUndated(string $table, array $undated): void
    {
        if ($undated === []) {
            return;
        }

        $count = count($undated);
        $dates = array_unique($undated);
        sort($dates);

        $this->run->warn('donations', "{$count} {$table} ".($count === 1 ? 'row has' : 'rows have')
            .' a DonationDate that is not a date ('.implode(', ', $dates).'): not imported.');
    }

    /** @param  list<int>  $memberIds */
    private function reportOrphans(string $table, array $memberIds): void
    {
        if ($memberIds === []) {
            return;
        }

        $count = count($memberIds);
        $named = array_unique($memberIds);
        sort($named);

        $this->run->warn('donations', "{$count} {$table} ".($count === 1 ? 'row points' : 'rows point')
            .' at a membership v2 does not have (MemberIDs '.implode(', ', $named).'): not imported.');
    }
}
