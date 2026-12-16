<?php

namespace App\Support\Scheduling;

use App\Models\Schedule;
use App\Models\Shift;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The Shifts a bulk Shift filter matches (#362, #734, ADR-0021 §2) — the one place the bulk
 * actions on the Bulk Shift dialog (Delete, Change kind #1096) decide which Shifts they act on.
 * A Shift matches when its weekday, capacity and current kind match the filter, its wall-clock
 * times equal one of the start / end pairs, and it falls in the date range. A Booking's Shift
 * never matches: it goes with its Booking (#795), never in a bulk run.
 */
class BulkShiftMatch
{
    /**
     * The matching Shifts on the Schedule, earliest first. `$filter` is a validated bulk filter:
     * `times` (list of `starts_time` / `ends_time` as H:i), `days_of_week` (0–6), `from_date`,
     * `to_date`, and optional `capacity` (defaults to 1) and `shift_kind_id` (null matches
     * Shifts with no kind).
     *
     * @param  array{times: array<int, array{starts_time: string, ends_time: string}>, days_of_week: array<int, int>, from_date: string, to_date: string, capacity?: int, shift_kind_id?: int|null}  $filter
     * @return Collection<int, Shift>
     */
    public static function in(Schedule $schedule, array $filter): Collection
    {
        $days = $filter['days_of_week'];
        $capacity = $filter['capacity'] ?? 1;
        $kindId = $filter['shift_kind_id'] ?? null;
        $times = collect($filter['times']);
        $zone = config('app.org_timezone');

        // The filter is read on the same wall clock that wrote it: the range bounds are
        // org-local days converted to instants for the query, and each candidate's weekday
        // and time are read org-local before they are compared. Comparing the stored UTC
        // representation instead would match nothing for any Group whose Shifts cross the
        // UTC day boundary — the museum's whole evening.
        $from = CarbonImmutable::parse($filter['from_date'], $zone)->startOfDay()->utc();
        $to = CarbonImmutable::parse($filter['to_date'], $zone)->endOfDay()->utc();

        return $schedule->shifts()
            ->whereBetween('starts_at', [$from, $to])
            ->whereDoesntHave('booking')
            ->orderBy('starts_at')
            ->get()
            ->filter(function (Shift $shift) use ($days, $times, $capacity, $kindId, $zone): bool {
                $startsAt = $shift->starts_at->setTimezone($zone);
                $endsAt = $shift->ends_at->setTimezone($zone);

                return in_array($startsAt->dayOfWeek, $days, true)
                    && $times->contains(fn (array $time): bool => $time['starts_time'] === $startsAt->format('H:i')
                        && $time['ends_time'] === $endsAt->format('H:i'))
                    && $shift->capacity === $capacity
                    && $shift->shift_kind_id === $kindId;
            })
            ->values();
    }
}
