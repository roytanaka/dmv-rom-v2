<?php

namespace Tests\Fixtures\Scheduling;

use App\Models\Group;
use App\Models\LegacyImportRun;
use App\Models\Shift;
use App\Models\SignUp;
use Illuminate\Support\Facades\DB;

/**
 * What the Legacy import made of a Group's scheduling (#1129), for the scheduling import tests
 * of every Group: the Group, a day as the Schedule shows it, and the run's report.
 */
final class ImportedSchedules
{
    /** The imported Group of a Legacy committee, by its `Committee.ID` (Visitor Guides is 6). */
    public static function group(int $committeeId): Group
    {
        $id = DB::table('legacy_keys')->where('model_type', (new Group)->getMorphClass())
            ->where('source', 'Committee')->where('source_key', (string) $committeeId)->value('model_id');

        return Group::findOrFail($id);
    }

    /**
     * One day of a Group's Schedules, as a reader of the Schedule sees it on the org's wall
     * clock: each Shift's times, kind and capacity, and who holds a seat with the visitors they
     * recorded. In time order, then by kind.
     *
     * @return list<array{string, ?string, int, array<string, ?int>}> [times, kind, capacity, [last name => visitor count]]
     */
    public static function day(Group $group, string $date): array
    {
        $zone = config('app.org_timezone');

        return Shift::query()
            ->whereHas('schedule', fn ($schedule) => $schedule->where('group_id', $group->id))
            ->with(['kind', 'signUps.member'])
            ->get()
            ->filter(fn (Shift $shift) => $shift->starts_at->setTimezone($zone)->toDateString() === $date)
            ->sortBy(fn (Shift $shift) => [$shift->starts_at->toDateTimeString(), $shift->kind?->name, $shift->ends_at->toDateTimeString()])
            ->map(fn (Shift $shift) => [
                $shift->starts_at->setTimezone($zone)->format('H:i').'-'.$shift->ends_at->setTimezone($zone)->format('H:i'),
                $shift->kind?->name,
                $shift->capacity,
                $shift->signUps
                    ->sortBy(fn (SignUp $signUp) => $signUp->member->last_name)
                    ->mapWithKeys(fn (SignUp $signUp) => [$signUp->member->last_name => $signUp->visitor_count])
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /** The latest run's report. */
    public static function run(): LegacyImportRun
    {
        return LegacyImportRun::latest('id')->firstOrFail();
    }

    /**
     * The latest run's counts for the four scheduling tables.
     *
     * @return array<string, array{inserted: int, updated: int, deleted: int, unchanged: int}>
     */
    public static function counts(): array
    {
        return array_intersect_key(self::run()->counts, array_flip(['shift_kinds', 'schedules', 'shifts', 'sign_ups']));
    }

    /**
     * The messages of the latest run's problems at that level, for one area (a v2 table).
     *
     * @return list<string>
     */
    public static function problems(string $level, string $area): array
    {
        return array_values(array_column(
            array_filter(self::run()->problemsOf($level), fn (array $problem) => $problem['area'] === $area),
            'message',
        ));
    }
}
