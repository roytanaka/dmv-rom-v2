<?php

namespace App\Legacy\Importers;

use App\Enums\ParticipantType;
use App\Legacy\DateText;
use App\Legacy\Importer;
use App\Legacy\Run;
use App\Legacy\TableSync;
use App\Models\Group;
use App\Models\HoursRecord;
use App\Models\Meeting;
use App\Models\MeetingParticipant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Meetings and hours (spec #1114, #1125, ADR-0022). After {@see MembershipImporter}: meetings
 * point at a Group, hours at a Member, a Group and sometimes a meeting.
 *
 * `Meeting` → `meetings`. A meeting belongs to its committee (`SectionID` -1, -2 the committee's
 * executive, -3 ROMWalks' coordinators: v2 has no Group for those two) or to the sub-committee
 * `SectionID` names. GI's and Outreach's sections 1 and 2 (Training Sessions, Trainer Meetings,
 * Tours) are not sub-committees but kinds of the committee's own meetings
 * ({@see COMMITTEE_SECTIONS}). Legacy's Delete only hides a meeting (`ShowHide` 0): it imports
 * unpublished, because hours still point at it. The agenda, minutes and report columns hold files
 * in Legacy's upload tree, not links: {@see DocumentImporter} attaches them to the
 * meeting as meeting files.
 *
 * Each meeting gets one Participant entry (ADR-0044 §7), keyed by its Legacy ID, so every run
 * rewrites it: the Group's Executive for section -2, the whole Group for every other.
 *
 * `MemberActivity` → `hours_records`, one per Member, Group, month and meeting. `subCommitteeID`
 * above 0 is the sub-committee (but for {@see COMMITTEE_SECTIONS}); 0, and the negative section
 * ids meeting rows carry, are the committee `committee` names. A row that names a meeting lands
 * on the meeting's Group. `MeetingID` 0 is no meeting, as in v2, and so is a meeting Legacy
 * hard-deleted: its hours add to the month's own on the Group. `Interactions` becomes
 * extra interactions (ADR-0023); `Visitors` is dropped. Paused programs import like any other.
 *
 * Legacy's extra-hours UPDATE has no row id, so where a month has two rows (the interactions
 * dialog inserts its own) both carry the same hours: copies of one Legacy row are folded by their
 * largest value, which is the number the Member sees in Legacy. Rows of different Legacy grains
 * that land on one v2 row add up.
 */
final class HoursImporter implements Importer
{
    public const MEETING_OWNED = ['group_id', 'title', 'description', 'held_at', 'location', 'video_url', 'is_published'];

    public const OWNED = ['member_id', 'group_id', 'year_month', 'meeting_id', 'scheduled_hours', 'extra_hours', 'total_hours', 'extra_interactions'];

    public const PARTICIPANT_OWNED = ['meeting_id', 'type', 'group_id', 'member_id'];

    public const MEETING = 'Meeting';

    /** Legacy's Executive meetings: their Participants are the Group's Executive. */
    private const EXECUTIVE_SECTION = -2;

    /**
     * The committees whose positive section ids 1 and 2 name a kind of the committee's own
     * meetings, not the sub-committee with that id (ADR-0044 §7).
     *
     * @var array<string, list<int>>
     */
    public const COMMITTEE_SECTIONS = ['gi' => [1, 2], 'outreach' => [1, 2]];

    public const SOURCE = 'MemberActivity';

    private Run $run;

    /** @var array<string, int> lowercase committee symbol => v2 Group id */
    private array $committees;

    /** @var array<int, array{string, int}> Legacy Meeting ID => where it landed, as {@see place()} gives it */
    private array $meetingPlaces = [];

    public function import(Run $run): void
    {
        $this->run = $run;
        $this->committees = GroupImporter::committeeIds($run);

        $this->meetings();
        $this->hours();
    }

    private function meetings(): void
    {
        $meetings = $this->run->sync(Meeting::class, self::MEETING_OWNED);
        // After meetings, so the run deletes a meeting's entries before the meeting.
        $participants = $this->run->sync(MeetingParticipant::class, self::PARTICIPANT_OWNED);
        $madeInV2 = $this->participantsMadeInV2($participants);

        foreach ($this->run->legacy->rows($this->run->legacy->table(self::MEETING)->orderBy('ID')) as $row) {
            $place = $this->place((string) $row->committee, (int) $row->SectionID);

            if ($place === null) {
                $this->run->warn('meetings', "Meeting {$row->ID} belongs to the committee \"{$row->committee}\" (section {$row->SectionID}), which Legacy does not have: not imported.");

                continue;
            }

            if (DateText::isBlank($row->_When)) {
                $this->run->warn('meetings', "Meeting {$row->ID} (\"".trim((string) $row->Description).'") has no date: not imported.');

                continue;
            }

            [, $groupId] = $place;

            $meetingId = $meetings->put(self::MEETING, $row->ID, [
                'group_id' => $groupId,
                'title' => trim((string) $row->Description),
                'description' => self::text($row->Education),
                'held_at' => CarbonImmutable::parse($row->_When, config('app.org_timezone'))->utc(),
                'location' => self::text($row->Location),
                'video_url' => self::videoUrl($row),
                'is_published' => (int) $row->ShowHide === 1,
            ]);

            $this->meetingPlaces[(int) $row->ID] = $place;

            $type = (int) $row->SectionID === self::EXECUTIVE_SECTION ? ParticipantType::Executive : ParticipantType::Group;

            // A v2-made entry the same as this one would block it at the unique index; the run
            // deletes it at the end anyway (Legacy is the system of record), so it goes now.
            if ($clash = $madeInV2->pull("{$meetingId}|{$type->value}|{$groupId}")) {
                $clash->delete();
                $this->run->counts($clash->getTable())->deleted++;
            }

            $participants->put(self::MEETING, $row->ID, [
                'meeting_id' => $meetingId,
                'type' => $type,
                'group_id' => $groupId,
                'member_id' => null,
            ]);
        }
    }

    /**
     * The `group` and `executive` Participant entries made in v2 (no Legacy key), by
     * "meeting|type|group": a v2 save that changed an imported meeting's entries leaves one.
     *
     * @return Collection<string, MeetingParticipant>
     */
    private function participantsMadeInV2(TableSync $participants): Collection
    {
        return MeetingParticipant::query()->whereNotNull('group_id')->get()
            ->reject(fn (MeetingParticipant $entry): bool => $participants->isKeyed($entry->id))
            ->keyBy(fn (MeetingParticipant $entry): string => "{$entry->meeting_id}|{$entry->type->value}|{$entry->group_id}");
    }

    private function hours(): void
    {
        $records = $this->run->sync(HoursRecord::class, self::OWNED);

        // Fold first, write after: one v2 row can gather several Legacy rows.
        $grains = [];
        $badMonths = [];

        $query = $this->run->legacy->table(self::SOURCE)
            ->select(['ID', 'committee', 'subCommitteeID', 'MemberID', 'YYYYMM', 'MeetingID', 'Total_Scheduled', 'Extra_Hours', 'Interactions'])
            ->orderBy('ID');

        foreach ($this->run->legacy->rows($query) as $row) {
            if ((int) $row->MemberID === 0) {
                continue;
            }

            $month = trim((string) $row->YYYYMM);

            if (preg_match('/^\d{4}(0[1-9]|1[0-2])$/', $month) !== 1) {
                $badMonths[] = (int) $row->ID;

                continue;
            }

            $grain = implode('|', [strtolower(trim((string) $row->committee)), (int) $row->subCommitteeID, (int) $row->MemberID, $month, (int) $row->MeetingID]);
            $values = [(int) $row->Total_Scheduled, (int) $row->Extra_Hours, (int) $row->Interactions];

            $grains[$grain] = isset($grains[$grain])
                ? array_map(max(...), $grains[$grain], $values)
                : $values;
        }

        $rows = [];
        $orphans = ['member' => [], 'meeting' => [], 'subCommittee' => [], 'committee' => []];

        foreach ($grains as $grain => [$scheduled, $extra, $interactions]) {
            [$symbol, $subId, $memberId, $month, $meetingId] = explode('|', $grain);
            $subId = (int) $subId;

            // A row that names a meeting lands where the meeting did.
            $place = $this->meetingPlaces[(int) $meetingId] ?? $this->place($symbol, $subId);

            if ($place === null) {
                if ($subId > 0) {
                    $orphans['subCommittee'][] = $subId;
                } else {
                    $orphans['committee'][] = $symbol;
                }

                continue;
            }

            $v2Member = MemberImporter::memberId($this->run, (int) $memberId);

            if ($v2Member === null) {
                $orphans['member'][] = (int) $memberId;

                continue;
            }

            $v2Meeting = HoursRecord::NO_MEETING;

            if ((int) $meetingId !== 0) {
                $v2Meeting = $this->run->idOf(Meeting::class, self::MEETING, (int) $meetingId);

                // Legacy hard-deleted the meeting: the hours stay on the Group, with no meeting.
                if ($v2Meeting === null) {
                    $orphans['meeting'][] = (int) $meetingId;
                    $v2Meeting = HoursRecord::NO_MEETING;
                    $meetingId = '0';
                }
            }

            [$where, $groupId] = $place;
            $key = "{$where}:{$memberId}:{$month}:{$meetingId}";

            $rows[$key] ??= [
                'member_id' => $v2Member,
                'group_id' => $groupId,
                'year_month' => $month,
                'meeting_id' => $v2Meeting,
                'scheduled_hours' => 0,
                'extra_hours' => 0,
                'total_hours' => 0,
                'extra_interactions' => 0,
            ];

            $rows[$key]['scheduled_hours'] += $scheduled;
            $rows[$key]['extra_hours'] += $extra;
            $rows[$key]['total_hours'] += $scheduled + $extra;
            $rows[$key]['extra_interactions'] += $interactions;
        }

        foreach ($rows as $key => $owned) {
            $records->put(self::SOURCE, $key, $owned);
        }

        $this->report($orphans, $badMonths);
    }

    /**
     * Where a row belongs: the sub-committee when the id is above 0 (but for
     * {@see COMMITTEE_SECTIONS}), else the committee. Gives the hours key's Group part
     * (`sub<ID>` or the committee symbol) and the v2 Group id, or null when Legacy has no such
     * Group.
     *
     * @return ?array{string, int}
     */
    private function place(string $symbol, int $subCommitteeId): ?array
    {
        $symbol = strtolower(trim($symbol));

        if ($subCommitteeId > 0 && ! in_array($subCommitteeId, self::COMMITTEE_SECTIONS[$symbol] ?? [], true)) {
            $groupId = $this->run->idOf(Group::class, GroupImporter::SUB_COMMITTEE, $subCommitteeId);

            return $groupId === null ? null : ["sub{$subCommitteeId}", $groupId];
        }

        $groupId = $this->committees[$symbol] ?? null;

        return $groupId === null ? null : [$symbol, $groupId];
    }

    /**
     * One line per kind of missing reference: Legacy's Delete leaves hours behind, so these
     * come back every night until the rows go. Hours on a deleted meeting are imported, so
     * theirs is a warning.
     *
     * @param  array{member: list<int>, meeting: list<int>, subCommittee: list<int>, committee: list<string>}  $orphans
     * @param  list<int>  $badMonths
     */
    private function report(array $orphans, array $badMonths): void
    {
        $this->run->missingMembers('hours_records', self::SOURCE, $orphans['member'], unit: 'month');

        if ($orphans['meeting'] !== []) {
            $count = count($orphans['meeting']);
            $ids = array_unique($orphans['meeting']);
            sort($ids);

            $this->run->warn('hours_records', $count.' MemberActivity '.($count === 1 ? 'month points' : 'months point')
                .' at Meetings Legacy does not have (MeetingIDs '.implode(', ', $ids).'): imported on their Group with no meeting.');
        }

        $lines = [
            'subCommittee' => 'sub-committees Legacy does not have (IDs %s)',
            'committee' => 'committees Legacy does not have (%s)',
        ];

        foreach ($lines as $kind => $what) {
            if ($orphans[$kind] === []) {
                continue;
            }

            $count = count($orphans[$kind]);
            $ids = array_unique($orphans[$kind]);
            sort($ids);

            $this->run->warn('hours_records', $count.' MemberActivity '.($count === 1 ? 'month points' : 'months point').' at '.sprintf($what, implode(', ', $ids)).': not imported.');
        }

        if ($badMonths !== []) {
            $this->run->warn('hours_records', count($badMonths).' MemberActivity rows have no month YYYYMM (IDs '.implode(', ', $badMonths).'): not imported.');
        }
    }

    /** Legacy's text, trimmed, or null when there is none. */
    private static function text(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }

    /**
     * The meeting's video link, as Legacy shows it: only on a video meeting, only when the
     * Zoom field starts with a link (it also holds bare meeting ids and pasted invitations),
     * and only up to the first space.
     */
    private static function videoUrl(object $row): ?string
    {
        $zoom = trim((string) $row->ZoomHostID);

        if ((int) $row->isVideo !== 1 || ! str_starts_with($zoom, 'http')) {
            return null;
        }

        return strtok($zoom, " \t\r\n") ?: null;
    }
}
