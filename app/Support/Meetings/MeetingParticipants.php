<?php

namespace App\Support\Meetings;

use App\Enums\Category;
use App\Enums\Kind;
use App\Enums\ParticipantType;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Meeting;
use App\Models\MeetingParticipant;
use App\Models\Member;
use App\Rules\MeetingParticipantEntry;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;

/**
 * Who a meeting is for (ADR-0044 §2): the one place that turns a meeting's Participant entries
 * into people. Resolved live on every call, never stored as expanded rosters, so a Group's
 * entry follows its roster as it changes.
 *
 * - `group`: the Group's own roster in present standing ({@see GroupMember::scopeInPresentStanding()},
 *   the "Whole Group" Audience's rule); never its sub-groups. The root DMV Group stores no
 *   roster (ADR-0036 §9): it means exactly the "All Members" Audience set
 *   ({@see Category::allMembers()}, {@see countsInRoot()}).
 * - `executive`: memberships in present standing holding at least one Role there ({@see GroupMember::scopeHoldingRole()},
 *   the "The group's Executive" Audience's rule).
 * - `member`: that one Member.
 *
 * Both questions are answered by one query constraint ({@see constrain()}), so "is X a
 * Participant of M" and "which meetings is X a Participant of" cannot disagree.
 */
final class MeetingParticipants
{
    /**
     * Whether the Member is a Participant of the meeting, through any entry. Draft or published
     * alike: who may see a draft is the policy's question, not this one.
     */
    public static function includes(Meeting $meeting, Member $member): bool
    {
        return self::constrain(Meeting::query()->whereKey($meeting->getKey()), $member)->exists();
    }

    /**
     * The ids, among the given meetings, that the Member is a Participant of, in one query.
     *
     * @param  iterable<Meeting>  $meetings
     * @return Collection<int, int>
     */
    public static function idsAmong(iterable $meetings, Member $member): Collection
    {
        $ids = collect($meetings)->map(fn (Meeting $meeting): int => $meeting->getKey())->all();

        if ($ids === []) {
            return collect();
        }

        return self::constrain(Meeting::query()->whereKey($ids), $member)->pluck('id');
    }

    /**
     * The published meetings the Member is a Participant of, held in `[from, until)`, as a query
     * (My Calendar's read). Chain ordering and eager loads onto it.
     *
     * @return Builder<Meeting>
     */
    public static function publishedFor(Member $member, CarbonInterface $from, CarbonInterface $until): Builder
    {
        return self::constrain(Meeting::query()->published(), $member)
            ->where('held_at', '>=', $from)
            ->where('held_at', '<', $until);
    }

    /**
     * Limit a Meeting query to meetings the Member is a Participant of.
     *
     * @param  Builder<Meeting>  $meetings
     * @return Builder<Meeting>
     */
    public static function constrain(Builder $meetings, Member $member): Builder
    {
        return $meetings->whereHas('participants', function (Builder $entries) use ($member): void {
            $entries->where(function (Builder $entries) use ($member): void {
                $entries
                    ->where(fn (Builder $q) => $q
                        ->where('type', ParticipantType::Member)
                        ->where('member_id', $member->getKey()))
                    ->orWhere(fn (Builder $q) => $q
                        ->where('type', ParticipantType::Group)
                        ->whereIn('group_id', self::groupIds($member, fn (Builder $m) => $m->inPresentStanding(), exceptRoot: true)))
                    ->orWhere(fn (Builder $q) => $q
                        ->where('type', ParticipantType::Executive)
                        ->whereIn('group_id', self::groupIds($member, fn (Builder $m) => $m->holdingRole(), exceptRoot: false)));

                if (self::countsInRoot($member)) {
                    $entries->orWhere(fn (Builder $q) => $q
                        ->where('type', ParticipantType::Group)
                        ->whereIn('group_id', Group::query()->where('slug', Group::ROOT_SLUG)->select('id')));
                }
            });
        });
    }

    /**
     * Whether the Member is a Participant through a `group` entry for the root DMV Group: exactly
     * the "All Members" Audience set ({@see Category::allMembers()}), the one definition both
     * share. On leave is out, as present standing excludes leave everywhere else (ADR-0024 §5).
     */
    public static function countsInRoot(Member $member): bool
    {
        return in_array($member->category, Category::allMembers(), true);
    }

    /**
     * The Groups a Participant entry may name: active Groups, Containers aside (they hold no
     * roster of their own). The picker offers these and the Form Requests accept only these.
     *
     * @return Builder<Group>
     */
    public static function pickableGroups(): Builder
    {
        return Group::query()->active()->where('kind', '!=', Kind::Container);
    }

    /**
     * What the Participant picker offers (#1194): each pickable Group, then its Executive, A to Z
     * by Group name, then every Member with a record, by last name. The same `{type, id, label}`
     * shape the edit dialog's entries carry.
     *
     * @return list<array{type: string, id: int, label: string}>
     */
    public static function options(): array
    {
        $groups = self::pickableGroups()->orderBy('name')->get(['id', 'name'])
            ->flatMap(fn (Group $group): array => [
                ['type' => ParticipantType::Group->value, 'id' => $group->id, 'label' => $group->name],
                ['type' => ParticipantType::Executive->value, 'id' => $group->id, 'label' => __('group.meetings.executive_label', ['group' => $group->name])],
            ]);

        $members = Member::query()->orderBy('last_name')->orderBy('first_name')->get(['id', 'first_name', 'last_name'])
            ->map(fn (Member $member): array => ['type' => ParticipantType::Member->value, 'id' => $member->id, 'label' => $member->fullName()]);

        return $groups->concat($members)->values()->all();
    }

    /**
     * Make a meeting's Participant entries the picked set (#1194, ADR-0044 §2), each save sending
     * the whole intended set as `{type, id}` pairs (validated by {@see MeetingParticipantEntry}).
     * A repeated pick is kept once. Only the difference is written: an entry still picked keeps
     * its row, so the Legacy import's keyed entry on an imported meeting survives a v2 save.
     *
     * @param  list<array{type: string, id: int|string}>  $entries
     */
    public static function sync(Meeting $meeting, array $entries): void
    {
        $rows = collect($entries)
            ->map(function (array $entry): array {
                $type = ParticipantType::from($entry['type']);

                return [
                    'type' => $type,
                    'group_id' => $type === ParticipantType::Member ? null : (int) $entry['id'],
                    'member_id' => $type === ParticipantType::Member ? (int) $entry['id'] : null,
                ];
            })
            ->keyBy(fn (array $row): string => self::entryKey($row['type'], $row['group_id'], $row['member_id']));

        $current = $meeting->participants()->get()
            ->keyBy(fn (MeetingParticipant $entry): string => self::entryKey($entry->type, $entry->group_id, $entry->member_id));

        $meeting->participants()->whereKey($current->diffKeys($rows)->modelKeys())->delete();
        $meeting->participants()->createMany($rows->diffKeys($current)->values()->all());
    }

    /**
     * Copy every Participant entry of one meeting onto another (Copy, #1197).
     */
    public static function copy(Meeting $from, Meeting $to): void
    {
        $to->participants()->createMany($from->participants()->get()
            ->map(fn (MeetingParticipant $entry): array => $entry->only(['type', 'group_id', 'member_id']))
            ->all());
    }

    /** One entry's identity: its type and the Group or Member it names. */
    private static function entryKey(ParticipantType $type, ?int $groupId, ?int $memberId): string
    {
        return $type->value.':'.($groupId ?? $memberId);
    }

    /**
     * The label an entry shows on a chip: the Group's name, "Group name · Executive", or the
     * Member's name.
     */
    public static function label(MeetingParticipant $entry): string
    {
        return match ($entry->type) {
            ParticipantType::Group => $entry->group->name,
            ParticipantType::Executive => __('group.meetings.executive_label', ['group' => $entry->group->name]),
            ParticipantType::Member => $entry->member->fullName(),
        };
    }

    /**
     * The ids of the Groups where the Member holds a membership passing the given roster rule,
     * as a subquery. `exceptRoot` leaves the root out: its whole-Group roster is derived from
     * Category, never from stored rows.
     *
     * @param  callable(Builder<GroupMember>): mixed  $rule
     */
    private static function groupIds(Member $member, callable $rule, bool $exceptRoot): QueryBuilder
    {
        $memberships = GroupMember::query()
            ->where('member_id', $member->getKey())
            ->when($exceptRoot, fn (Builder $q) => $q->whereNotIn('group_id', Group::query()->where('slug', Group::ROOT_SLUG)->select('id')));

        $rule($memberships);

        return $memberships->select('group_id')->toBase();
    }
}
