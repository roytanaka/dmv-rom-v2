<?php

namespace App\Http\Controllers;

use App\Features\Meetings;
use App\Models\Group;
use App\Models\Invitation;
use App\Models\Meeting;
use App\Models\Member;
use App\Models\SignUp;
use App\Support\Invitations\AcceptedInvitations;
use App\Support\LocalizedUrl;
use App\Support\Meetings\MeetingParticipants;
use App\Support\OrgTime;
use App\Support\RouteSegments;
use App\Support\Scheduling\MemberSignUps;
use App\Support\Scheduling\ScheduleLinks;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * My Calendar (spec #898): everything one Member has committed to, across every Group, a month
 * at a time. Read-only: each entry is a link to where it can be changed. Sign-ups (#1044) and
 * accepted Invitations (#1046) mix on one start-ordered list. The month is a query parameter
 * (#1045), and so is the Group filter (#1048). Behind the `meetings` flag, the published meetings
 * the Member is a Participant of join them, with a Meetings option of their own (#1196).
 */
class MyCalendarController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $member = $request->user();
        $today = OrgTime::today();
        // The month's first instant on the org clock; the window runs to the next month's first.
        $monthStart = $this->monthStart($request->query('month'));
        $filterGroups = $this->filterGroups($member);
        $meetingsOn = Meetings::isOnFor($member);
        $filter = $this->filter($request->query('filter'), $filterGroups, $meetingsOn);

        return Inertia::render('MyCalendar', [
            'month' => ['year' => $monthStart->year, 'month' => $monthStart->month],
            'today' => $today->toDateString(),
            // The day the Agenda opens at (#697's split): today in the current month, so earlier
            // days fold behind "show earlier"; the first day of any other month.
            'opensOn' => $monthStart->format('Y-m') === $today->format('Y-m')
                ? $today->toDateString()
                : $monthStart->toDateString(),
            'entries' => $this->entries($member, $monthStart, $monthStart->addMonthNoOverflow(), $filter, $meetingsOn),
            // The filter (#1048): "all", "invitations", "meetings" (flag on) or one of
            // `filterGroups`' slugs.
            'filter' => $filter,
            'meetingsOption' => $meetingsOn,
            'filterGroups' => $filterGroups->map(fn (Group $group) => ['slug' => $group->slug, 'name' => $group->name])->all(),
            // The empty line's links: the Member's own scheduling Groups, only while nothing is
            // ahead of them (no Sign-up and no accepted Invitation still to start), as the
            // Dashboard's My next Shifts empty line has them. None on the Invitations
            // or Meetings filter, where a Schedule is beside the point.
            'scheduleLinks' => $this->shows($filter, 'sign_up') && MemberSignUps::upcoming($member, 1)->isEmpty() && ! AcceptedInvitations::hasUpcoming($member)
                ? ScheduleLinks::for($member)
                : [],
        ]);
    }

    /**
     * The first instant of the month shown, on the org clock: `?month=YYYYMM` (#1045, the same
     * shape the Hours and Tour reports page by), with no earliest or latest month. Without one,
     * or with one that is not a month (an array included), the org's current month.
     */
    private function monthStart(mixed $month): CarbonImmutable
    {
        if (! is_string($month) || preg_match('/^\d{4}(0[1-9]|1[0-2])$/', $month) !== 1) {
            return OrgTime::now()->startOfMonth();
        }

        return CarbonImmutable::create((int) substr($month, 0, 4), (int) substr($month, 4, 2), 1, 0, 0, 0, config('app.org_timezone'));
    }

    /**
     * The Groups the filter offers, by name: the Member's own Groups that run scheduling, and
     * the Group of any Sign-up they hold (another Group's open Shift included).
     *
     * @return Collection<int, Group>
     */
    private function filterGroups(Member $member): Collection
    {
        return ScheduleLinks::groups($member)
            ->concat(MemberSignUps::groups($member))
            ->unique('id')
            ->sortBy('name')
            ->values();
    }

    /**
     * The filter chosen by `?filter=`: "invitations", "meetings" while the flag is on, or the
     * slug of a Group on offer. Anything else, an array included, is "all". "meetings" wins over
     * a Group whose slug happens to be `meetings`.
     *
     * @param  Collection<int, Group>  $groups
     */
    private function filter(mixed $filter, Collection $groups, bool $meetingsOn): string
    {
        if (! is_string($filter)) {
            return 'all';
        }

        if ($filter === 'meetings') {
            return $meetingsOn ? 'meetings' : 'all';
        }

        return $filter === 'invitations' || $groups->contains('slug', $filter) ? $filter : 'all';
    }

    /**
     * Whether the filter shows entries of the kind (`sign_up`, `invitation` or `meeting`). A
     * Group's slug shows Sign-ups only, and of that Group alone ({@see entries()}).
     */
    private function shows(string $filter, string $kind): bool
    {
        return match ($kind) {
            'sign_up' => ! in_array($filter, ['invitations', 'meetings'], true),
            'invitation' => in_array($filter, ['all', 'invitations'], true),
            'meeting' => in_array($filter, ['all', 'meetings'], true),
        };
    }

    /**
     * The month's entries, Sign-ups, accepted Invitations and (flag on) meetings together,
     * sorted by start, then Sign-ups, Invitations, meetings, then id.
     * Times are instants; the client reads them on the org wall clock. `title` is the entry's
     * headline (a Sign-up's Group name, an Invitation's or meeting's title).
     *
     * @return list<array<string, mixed>>
     */
    private function entries(Member $member, CarbonImmutable $from, CarbonImmutable $until, string $filter, bool $meetingsOn): array
    {
        $now = CarbonImmutable::now();

        // A Group filter hides Invitations, meetings and other Groups' Sign-ups; "invitations"
        // and "meetings" each show their own kind only.
        $signUps = ($this->shows($filter, 'sign_up') ? MemberSignUps::between($member, $from, $until) : collect())
            ->filter(fn (SignUp $signUp) => $filter === 'all' || $signUp->shift->schedule->group->slug === $filter)
            ->map(fn (SignUp $signUp) => [
                'kind' => 'sign_up',
                'id' => $signUp->id,
                'starts_at' => $signUp->shift->starts_at->toIso8601String(),
                'ends_at' => $signUp->shift->ends_at->toIso8601String(),
                'title' => $signUp->shift->schedule->group->name,
                'href' => ScheduleLinks::toSchedule($signUp),
                // Past once the Shift has ended.
                'is_past' => ! $now->isBefore($signUp->shift->ends_at),
                'group' => $signUp->shift->schedule->group->name,
                'shift_kind' => $signUp->shift->kind?->name,
                'tour' => $signUp->tour?->name,
            ]);

        // An Invitation's date and times are museum wall clock; as instants they sort with Shifts.
        $invitations = ($this->shows($filter, 'invitation') ? AcceptedInvitations::between($member, $from, $until) : collect())
            ->map(fn (Invitation $invitation) => [
                'kind' => 'invitation',
                'id' => $invitation->id,
                'starts_at' => $invitation->startsAt()->toIso8601String(),
                'ends_at' => $invitation->endsAt()->toIso8601String(),
                'title' => $invitation->name,
                'href' => LocalizedUrl::path('invitations.invitation', ['invitation' => $invitation->id]),
                'is_past' => ! $now->isBefore($invitation->endsAt()),
                'host' => $invitation->host->fullName(),
                'options' => $invitation->guests->first()->options->pluck('name')->all(),
            ]);

        // A meeting has no end time (ADR-0044): it shows its start only, and is past once begun.
        // Only Groups with meetings on, whose Meetings tab the entry links to.
        $meetings = ($meetingsOn && $this->shows($filter, 'meeting')
            ? MeetingParticipants::publishedFor($member, $from, $until)
                ->whereHas('group', fn ($group) => $group->where('has_meetings', true))
                ->with('group')
                ->get()
            : collect())
            ->map(fn (Meeting $meeting) => [
                'kind' => 'meeting',
                'id' => $meeting->id,
                'starts_at' => $meeting->held_at->toIso8601String(),
                'ends_at' => null,
                'title' => $meeting->title,
                // To the meeting's own card on its Group's Meetings tab.
                'href' => LocalizedUrl::path('groups.show', [
                    'group' => $meeting->group->slug,
                    'section' => RouteSegments::localized('meetings', app()->getLocale()),
                ])."#meeting-{$meeting->id}",
                'is_past' => ! $now->isBefore($meeting->held_at),
                'group' => $meeting->group->name,
                'location' => $meeting->location,
            ]);

        $kindOrder = ['sign_up' => 0, 'invitation' => 1, 'meeting' => 2];

        return $signUps->concat($invitations)->concat($meetings)
            ->sortBy([
                fn (array $a, array $b) => CarbonImmutable::parse($a['starts_at'])->getTimestamp() <=> CarbonImmutable::parse($b['starts_at'])->getTimestamp(),
                // At the same start, Sign-ups, then Invitations, then meetings.
                fn (array $a, array $b) => $kindOrder[$a['kind']] <=> $kindOrder[$b['kind']],
                fn (array $a, array $b) => $a['id'] <=> $b['id'],
            ])
            ->values()
            ->all();
    }
}
