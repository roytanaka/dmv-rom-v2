<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\HoursRecord;
use App\Models\Shift;
use App\Models\SignUp;
use App\Support\CsvExport;
use App\Support\OrgTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Wayfinders activity (#1152, spec #1147) — the org report that replaces Legacy's Project
 * Activity Report. For one month (`?month=YYYY-MM`, last month on the org wall clock by default),
 * each Member beside each Visitor Wayfinders Schedule they held a Sign-up on, one row per pair
 * however many Shifts they worked. Every Schedule state counts, draft included: about 40% of
 * Legacy's rows came from events hidden from sign-up. Sub-groups of Visitor Wayfinders are not
 * included (Legacy had none). A malformed month is a 404. Behind `viewOrgReports`, like the other
 * org reports (ADR-0022 §4).
 */
class WayfindersActivityController extends Controller
{
    public function show(Request $request): Response
    {
        return Inertia::render('hours/WayfindersActivity', $this->payload($request));
    }

    /** The same rows as the screen, two columns: Member and Schedule. */
    public function csv(Request $request): StreamedResponse
    {
        $payload = $this->payload($request);

        $rows = [[__('hours.dmv.wayfinders.column.member'), __('hours.dmv.wayfinders.column.schedule')]];
        foreach ($payload['rows'] as $row) {
            $rows[] = [$row['member'], $row['schedule']];
        }

        return CsvExport::download("wayfinders-activity-{$payload['month']['value']}.csv", $rows);
    }

    /**
     * The gate, the month in view, the months the picker offers, and the rows.
     *
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
    {
        abort_unless($request->user()->can('viewOrgReports', HoursRecord::class), 403);

        $wayfinders = Group::where('slug', Group::WAYFINDERS_SLUG)->firstOrFail();
        $month = $this->month($request);
        $zone = config('app.org_timezone');

        $rows = SignUp::query()
            ->whereHas('shift', fn (Builder $shift) => $this->onWayfinders($shift, $wayfinders)
                ->where('starts_at', '>=', $month->utc())
                ->where('starts_at', '<', $month->addMonth()->utc()))
            ->with(['member', 'shift.schedule'])
            ->get()
            ->unique(fn (SignUp $signUp): string => $signUp->member_id.'-'.$signUp->shift->schedule_id)
            ->sortBy(fn (SignUp $signUp): string => $signUp->member->surnameKey()."\0".mb_strtolower($signUp->shift->schedule->name))
            ->map(fn (SignUp $signUp): array => [
                'member' => trim("{$signUp->member->last_name}, {$signUp->member->first_name}", ', '),
                'schedule' => $signUp->shift->schedule->name,
            ])
            ->values()
            ->all();

        // The picker runs from this month back to the earliest month any Wayfinders Sign-up's
        // Shift started in, reaching the month in view if that is older still.
        $earliest = $this->onWayfinders(Shift::query(), $wayfinders)->whereHas('signUps')->min('starts_at');
        $oldest = $earliest !== null
            ? $month->min(CarbonImmutable::parse($earliest, 'UTC')->setTimezone($zone)->startOfMonth())
            : $month;
        $months = [];
        for ($cursor = OrgTime::now()->startOfMonth(); $cursor->gte($oldest); $cursor = $cursor->subMonth()) {
            $months[] = $this->monthOption($cursor);
        }

        return [
            'month' => $this->monthOption($month),
            'months' => $months,
            'rows' => $rows,
        ];
    }

    /**
     * The first instant of the month in view on the org wall clock: `?month=YYYY-MM`, or last month
     * when absent. Anything else is a 404, so a mistyped link never shows a month it didn't ask for.
     */
    private function month(Request $request): CarbonImmutable
    {
        $zone = config('app.org_timezone');

        if (! $request->has('month')) {
            return OrgTime::now()->startOfMonth()->subMonth();
        }

        $value = $request->query('month');
        abort_unless(is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) === 1, 404);

        return CarbonImmutable::createFromFormat('Y-m-d H:i:s', "{$value}-01 00:00:00", $zone);
    }

    /**
     * Shifts on a Schedule Visitor Wayfinders owns, whatever its state.
     *
     * @param  Builder<Shift>  $shifts
     * @return Builder<Shift>
     */
    private function onWayfinders(Builder $shifts, Group $wayfinders): Builder
    {
        return $shifts->whereHas('schedule', fn (Builder $schedule) => $schedule->where('group_id', $wayfinders->getKey()));
    }

    /**
     * A month as the page reads it: the `YYYY-MM` query value and its first day as an ISO date,
     * for a localized month name.
     *
     * @return array{value: string, month: string}
     */
    private function monthOption(CarbonImmutable $month): array
    {
        return ['value' => $month->format('Y-m'), 'month' => $month->toDateString()];
    }
}
