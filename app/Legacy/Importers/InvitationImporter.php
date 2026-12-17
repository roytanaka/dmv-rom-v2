<?php

namespace App\Legacy\Importers;

use App\Enums\InvitationState;
use App\Enums\Reply;
use App\Legacy\Importer;
use App\Legacy\Run;
use App\Models\Guest;
use App\Models\Invitation;
use App\Models\Member;
use App\Models\Option;
use App\Support\OrgTime;
use Illuminate\Support\Facades\DB;

/**
 * Legacy Invitations from today on (spec #1114, #1128): `invitationEvents` → Invitations and
 * their Options, `invitationGuestList` and `invitationSchedule` → the guest list and the replies.
 * Past Invitations are not imported. After {@see MemberImporter}: an Invitation points at its
 * Host and a Guest at a Member.
 *
 * An Invitation imports while its Legacy row is live (`Active` 1; Legacy's delete switches it
 * off) and its date is today or later on the museum's clock. One that has passed its date, or
 * that Legacy deleted, is removed before anything is written: its row is still in Legacy, so
 * this is not a broken read, and it does not count toward the deletion brake. Its Options and
 * Guests go with it. Because Invitations are synced after Members, they are also deleted before
 * Members, so a Member who hosts one (`invitations.host_id` restricts the delete) can go.
 *
 * - `visible` (Legacy's "Show in RSVP?", set when the invitation is mailed) → Open, else Draft.
 * - `MaxInvitees` → the Guest limit; 0 is no limit. `overflow`, `reminder`, `committee` are not
 *   imported.
 * - `event1`, `event2` → up to two Options.
 * - A Guest is a Member on the guest list or with a reply (a Host can record a reply for a
 *   Member they did not invite). `eventok` 1 → Accepted, 0 → Declined, no reply row → No reply.
 *   An Accepted Guest's `event1ok`/`event2ok` are the Options they chose.
 *
 * The import owns every column, and the guest list is Legacy's: a Guest, reply or Option choice
 * made in v2 is put back.
 */
final class InvitationImporter implements Importer
{
    public const OWNED = ['host_id', 'name', 'date', 'start_time', 'end_time', 'description', 'guest_limit', 'state', 'deleted_at'];

    public const OPTION_OWNED = ['invitation_id', 'name'];

    public const GUEST_OWNED = ['invitation_id', 'member_id', 'reply'];

    public const SOURCE = 'invitationEvents';

    /** The `legacy_keys` source of an Option: key `<event ID>:<1 or 2>`. */
    public const OPTION = 'invitationEvents:option';

    /** The `legacy_keys` source of a Guest: key `<event ID>:<MemberID>`. */
    public const GUEST = 'invitationGuest';

    private const GUEST_OPTION = 'guest_option';

    private const BATCH = 500;

    private Run $run;

    public function import(Run $run): void
    {
        $this->run = $run;
        $today = OrgTime::today()->toDateString();

        $this->removeEnded($today);

        $invitations = $run->sync(Invitation::class, self::OWNED);
        $options = $run->sync(Option::class, self::OPTION_OWNED);

        /** @var array<int, int> Legacy event ID => v2 Invitation id */
        $imported = [];
        /** @var array<int, array<int, int>> Legacy event ID => [1 or 2 => v2 Option id] */
        $optionIds = [];
        $orphans = [];

        $query = $run->legacy->table(self::SOURCE)->where('Active', 1)->where('startdate', '>=', $today)->orderBy('ID');

        foreach ($run->legacy->rows($query) as $row) {
            $hostId = $this->memberId($row->CreatorID);

            if ($hostId === null) {
                $orphans[] = (int) $row->CreatorID;

                continue;
            }

            $id = $invitations->put(self::SOURCE, $row->ID, owned: [
                'host_id' => $hostId,
                'name' => trim((string) $row->Name),
                'date' => $row->startdate,
                'start_time' => $row->starttime,
                'end_time' => $row->endtime,
                'description' => trim((string) $row->comments),
                'guest_limit' => (int) $row->MaxInvitees > 0 ? (int) $row->MaxInvitees : null,
                'state' => (int) $row->visible === 1 ? InvitationState::Open : InvitationState::Draft,
                'deleted_at' => null,
            ]);
            $imported[(int) $row->ID] = $id;

            foreach ([1 => $row->event1, 2 => $row->event2] as $number => $name) {
                $name = trim((string) $name);

                if ($name !== '') {
                    $optionIds[(int) $row->ID][$number] = $options->put(self::OPTION, "{$row->ID}:{$number}", owned: [
                        'invitation_id' => $id,
                        'name' => $name,
                    ]);
                }
            }
        }

        $this->reportOrphans('invitations', self::SOURCE, $orphans);

        $this->guests($imported, $optionIds);
    }

    /**
     * Delete the imported Invitations whose Legacy row has passed its date or was deleted, with
     * their Options and Guests. Before the syncs read their keys, so the keys go too.
     */
    private function removeEnded(string $today): void
    {
        $ended = $this->run->legacy->table(self::SOURCE)
            ->where(fn ($query) => $query->where('Active', '!=', 1)->orWhere('startdate', '<', $today))
            ->pluck('ID')
            ->map(fn ($id) => (string) $id)
            ->all();

        $ids = [];

        foreach (array_chunk($ended, self::BATCH) as $chunk) {
            $ids = [...$ids, ...DB::table('legacy_keys')
                ->where('model_type', (new Invitation)->getMorphClass())
                ->where('source', self::SOURCE)
                ->whereIn('source_key', $chunk)
                ->pluck('model_id')->all()];
        }

        foreach (array_chunk($ids, self::BATCH) as $chunk) {
            $guests = DB::table('guests')->whereIn('invitation_id', $chunk);

            $this->run->counts(self::GUEST_OPTION)->deleted += DB::table(self::GUEST_OPTION)->whereIn('guest_id', (clone $guests)->select('id'))->count();
            $this->run->counts('guests')->deleted += $guests->count();
            $this->run->counts('options')->deleted += DB::table('options')->whereIn('invitation_id', $chunk)->count();

            // Plain delete: no soft delete, and the foreign keys take the Options and Guests.
            $this->run->counts('invitations')->deleted += (new Invitation)->newQueryWithoutScopes()->whereKey($chunk)->delete();
        }
    }

    /**
     * The guest lists and replies of the imported Invitations.
     *
     * @param  array<int, int>  $imported  Legacy event ID => v2 Invitation id
     * @param  array<int, array<int, int>>  $optionIds  Legacy event ID => [1 or 2 => v2 Option id]
     */
    private function guests(array $imported, array $optionIds): void
    {
        $sync = $this->run->sync(Guest::class, self::GUEST_OWNED);

        /** @var array<string, array{event: int, member: int, reply: Reply, options: list<int>}> */
        $guests = [];
        $orphans = [];

        foreach (array_chunk(array_keys($imported), self::BATCH) as $events) {
            $listed = $this->run->legacy->table('invitationGuestList')->whereIn('EventID', $events)->orderBy('EventID')->orderBy('MemberID');

            foreach ($this->run->legacy->rows($listed) as $row) {
                $guests["{$row->EventID}:{$row->MemberID}"] ??= ['event' => (int) $row->EventID, 'member' => (int) $row->MemberID, 'reply' => Reply::NoReply, 'options' => []];
            }

            // In ID order, so a Member's newest reply wins.
            $replies = $this->run->legacy->table('invitationSchedule')->whereIn('EventID', $events)->orderBy('ID');

            foreach ($this->run->legacy->rows($replies) as $row) {
                $accepted = (int) $row->eventok === 1;
                $chosen = [];

                foreach ([1 => $row->event1ok, 2 => $row->event2ok] as $number => $ok) {
                    if ($accepted && (int) $ok === 1 && isset($optionIds[(int) $row->EventID][$number])) {
                        $chosen[] = $optionIds[(int) $row->EventID][$number];
                    }
                }

                $guests["{$row->EventID}:{$row->MemberID}"] = [
                    'event' => (int) $row->EventID,
                    'member' => (int) $row->MemberID,
                    'reply' => $accepted ? Reply::Accepted : Reply::Declined,
                    'options' => $chosen,
                ];
            }
        }

        /** @var array<string, array{int, int}> "guest|option" => [guest id, option id] */
        $ticked = [];

        foreach ($guests as $key => $guest) {
            // A negative MemberID is a Legacy Applicant; v2 Guests are Members.
            if ($guest['member'] <= 0) {
                continue;
            }

            $memberId = $this->memberId($guest['member']);

            if ($memberId === null) {
                $orphans[] = $guest['member'];

                continue;
            }

            $owned = ['invitation_id' => $imported[$guest['event']], 'member_id' => $memberId, 'reply' => $guest['reply']];

            $id = $sync->has(self::GUEST, $key)
                ? $sync->put(self::GUEST, $key, $owned)
                : $this->putNewGuest($key, $owned);

            foreach ($guest['options'] as $optionId) {
                $ticked["{$id}|{$optionId}"] = [$id, $optionId];
            }
        }

        $this->reportOrphans('guests', 'invitationGuestList and invitationSchedule', $orphans);

        $this->run->flush();
        $this->syncChosenOptions($ticked);
    }

    /**
     * Put a Guest the import has no key for yet. A Guest v2 added to an imported Invitation with
     * the same Member is adopted: the guest list allows a Member once.
     *
     * @param  array{invitation_id: int, member_id: int, reply: Reply}  $owned
     */
    private function putNewGuest(string $key, array $owned): int
    {
        $sync = $this->run->sync(Guest::class, self::GUEST_OWNED);

        $existing = Guest::query()
            ->where('invitation_id', $owned['invitation_id'])
            ->where('member_id', $owned['member_id'])
            ->value('id');

        return $existing !== null && ! $sync->isKeyed((int) $existing)
            ? $sync->adopt(self::GUEST, $key, (int) $existing, $owned)
            : $sync->put(self::GUEST, $key, $owned);
    }

    /**
     * Make `guest_option` exactly the choices Legacy has. The pivot has no id, so it is compared
     * whole. It has no brake of its own: the Guests and Invitations it hangs off have theirs.
     *
     * @param  array<string, array{int, int}>  $ticked
     */
    private function syncChosenOptions(array $ticked): void
    {
        $counts = $this->run->counts(self::GUEST_OPTION);
        $stale = [];

        foreach (DB::table(self::GUEST_OPTION)->orderBy('guest_id')->orderBy('option_id')->get() as $row) {
            if (isset($ticked["{$row->guest_id}|{$row->option_id}"])) {
                unset($ticked["{$row->guest_id}|{$row->option_id}"]);
                $counts->unchanged++;
            } else {
                $stale[(int) $row->guest_id][] = (int) $row->option_id;
            }
        }

        foreach ($stale as $guestId => $optionIds) {
            DB::table(self::GUEST_OPTION)->where('guest_id', $guestId)->whereIn('option_id', $optionIds)->delete();
            $counts->deleted += count($optionIds);
        }

        foreach (array_chunk(array_values($ticked), self::BATCH) as $rows) {
            DB::table(self::GUEST_OPTION)->insert(array_map(fn (array $row) => ['guest_id' => $row[0], 'option_id' => $row[1]], $rows));
        }

        $counts->inserted += count($ticked);
    }

    /** The v2 Member of a Legacy MemberID, or null when Legacy no longer has that Member. */
    private function memberId(mixed $legacyId): ?int
    {
        return $this->run->idOf(Member::class, MemberImporter::SOURCE, (int) $legacyId);
    }

    /**
     * Report the rows that point at a Member Legacy does not have, in one line per table, as
     * {@see MemberDetailImporter} does.
     *
     * @param  list<int>  $memberIds  one per orphan row
     */
    private function reportOrphans(string $area, string $table, array $memberIds): void
    {
        if ($memberIds === []) {
            return;
        }

        $rows = count($memberIds);
        $members = array_unique($memberIds);
        sort($members);

        $this->run->error($area, $rows.' '.$table.($rows === 1 ? ' row points' : ' rows point').' at Members Legacy does not have (MemberIDs '.implode(', ', $members).'): not imported.');
    }
}
