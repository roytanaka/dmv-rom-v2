<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Models\SignUp;
use App\Support\OrgTime;
use App\Support\Scheduling\MemberSignUps;
use App\Support\Scheduling\ScheduleLinks;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * My Calendar (spec #898): everything one Member has committed to, across every Group, a month
 * at a time. Read-only: each entry is a link to where it can be changed. The month is a query
 * parameter (#1045).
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
            // The empty line's links: the Member's own scheduling Groups, only while nothing
            // is ahead of them, as the Dashboard's My next Shifts empty line has them.
            'scheduleLinks' => MemberSignUps::upcoming($member, 1)->isEmpty() ? ScheduleLinks::for($member) : [],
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
     * The month's entries, sorted by start then id. Times are instants; the client reads them on
     * the org wall clock. `title` is the entry's headline (a Sign-up's Group name).
     *
     * @return list<array<string, mixed>>
     */
    private function entries(Member $member, CarbonImmutable $from, CarbonImmutable $until): array
    {
        $now = CarbonImmutable::now();

        return MemberSignUps::between($member, $from, $until)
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
            ])
            ->values()
            ->all();
    }
}
