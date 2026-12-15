<?php

namespace App\Http\Controllers;

use App\Models\Invitation;
use App\Models\Member;
use App\Models\SignUp;
use App\Support\Invitations\AcceptedInvitations;
use App\Support\LocalizedUrl;
use App\Support\OrgTime;
use App\Support\Scheduling\MemberSignUps;
use App\Support\Scheduling\ScheduleLinks;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * My Calendar (spec #898): everything one Member has committed to, across every Group, a month
 * at a time. Read-only: each entry is a link to where it can be changed. Sign-ups (#1044) and
 * accepted Invitations (#1046) mix on one start-ordered list. The month is a query parameter
 * (#1045).
 */
class MyCalendarController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $member = $request->user();
        $today = OrgTime::today();
        // The month's first instant on the org clock; the window runs to the next month's first.
        $monthStart = $this->monthStart($request->query('month'));

        return Inertia::render('MyCalendar', [
            'month' => ['year' => $monthStart->year, 'month' => $monthStart->month],
            'today' => $today->toDateString(),
            // The day the Agenda opens at (#697's split): today in the current month, so earlier
            // days fold behind "show earlier"; the first day of any other month.
            'opensOn' => $monthStart->format('Y-m') === $today->format('Y-m')
                ? $today->toDateString()
                : $monthStart->toDateString(),
            'entries' => $this->entries($member, $monthStart, $monthStart->addMonthNoOverflow()),
            // The empty line's links: the Member's own scheduling Groups, only while nothing is
            // ahead of them (no Sign-up and no accepted Invitation still to start), as the
            // Dashboard's My next Shifts empty line has them.
            'scheduleLinks' => MemberSignUps::upcoming($member, 1)->isEmpty() && ! AcceptedInvitations::hasUpcoming($member)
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
     * The month's entries, Sign-ups and accepted Invitations together, sorted by start then id.
     * Times are instants; the client reads them on the org wall clock. `title` is the entry's
     * headline (a Sign-up's Group name, an Invitation's name).
     *
     * @return list<array<string, mixed>>
     */
    private function entries(Member $member, CarbonImmutable $from, CarbonImmutable $until): array
    {
        $now = CarbonImmutable::now();

        $signUps = MemberSignUps::between($member, $from, $until)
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
        $invitations = AcceptedInvitations::between($member, $from, $until)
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

        return $signUps->concat($invitations)
            ->sortBy([
                fn (array $a, array $b) => CarbonImmutable::parse($a['starts_at'])->getTimestamp() <=> CarbonImmutable::parse($b['starts_at'])->getTimestamp(),
                fn (array $a, array $b) => $a['id'] <=> $b['id'],
            ])
            ->values()
            ->all();
    }
}
