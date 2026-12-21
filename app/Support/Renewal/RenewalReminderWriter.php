<?php

namespace App\Support\Renewal;

use App\Enums\Category;
use App\Enums\DeliveryKind;
use App\Enums\DeliveryState;
use App\Mail\RenewalReminderSummary;
use App\Models\Delivery;
use App\Models\Member;
use App\Models\RenewalSetting;
use App\Support\Notices\RecordsRoster;
use App\Support\OrgTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * The Renewal reminders (#942, ADR-0038 §9, §14.9), a step of the daily pass. It **only writes
 * rows**; the Drain sends them.
 *
 * For each of Active and Sustaining there are three series, counted from the Category's send date
 * (org time): the opening message (#1233) is open from the send date for seven days; the first
 * reminder opens at six weeks; at ten weeks the second replaces it, and a week later the second
 * closes and nothing more goes. Every Member of the Category whose paid-through year is below the
 * renewal year (or unset), without the no-email flag, gets one {@see DeliveryKind::RenewalReminder}
 * Delivery in the open series, written with {@see Delivery::firstOrCreate} on the (kind, series,
 * series year, Member) grain. That is the sent record that makes the pass a window rather than the
 * Legacy app's exact-day match: a second run writes nothing, and a missed day, or a Member missed
 * earlier, catches up.
 *
 * The body is the settings text, snapshotted into the payload so the sent record shows what went.
 * The opening message is optional: blank sends none, so Records can still send it by hand
 * as in the Legacy app, where the send date is the day they did. Nothing is written while the show
 * flag is off or no renewal year is set. The Beta mail-off switch is read by the pass before this
 * step runs.
 */
class RenewalReminderWriter
{
    /**
     * Each series by its key: the days after the send date it opens, and how many days it stays
     * open (null: until the next series opens). The latest series reached wins, so the first
     * reminder closes when the second opens: a Member first caught after ten weeks gets the second
     * reminder only, never both on one day.
     *
     * The opening message and the second reminder stay open a week. The Legacy app sent each reminder on its
     * one day and nothing after; the window keeps a missed pass's catch-up and then closes, so a
     * Member first caught weeks later, or a renewal year bumped before the send dates move, gets
     * nothing, and a send date Records already used by hand in the Legacy app sends no opening message at
     * Cutover.
     *
     * @var array<string, array{opens: int, open_days: int|null}>
     */
    private const SERIES = [
        'opening' => ['opens' => 0, 'open_days' => 7],
        '1' => ['opens' => 6 * 7, 'open_days' => null],
        '2' => ['opens' => 10 * 7, 'open_days' => 7],
    ];

    public function write(): void
    {
        $settings = RenewalSetting::current();

        if (! $settings->show_renewal || $settings->renewal_year === null) {
            return;
        }

        $today = OrgTime::today();

        /** @var array<string, list<string>> $mailed */
        $mailed = [];

        foreach ($this->families($settings) as $family => [$category, $sendDate, $messages]) {
            $key = $sendDate === null ? null : $this->openSeries(CarbonImmutable::parse($sendDate), $today);

            // A blank opening message means Records sends it by hand, or not at all.
            if ($key === null || ($key === 'opening' && blank($messages[$key]))) {
                continue;
            }

            $series = $family.'-'.$key;
            $names = $this->writeSeries($series, $category, $settings->renewal_year, $messages[$key]);

            if ($names !== []) {
                $mailed[$series] = $names;
            }
        }

        if ($mailed !== []) {
            // The Legacy app mailed this list to the Records mailbox after each series.
            RecordsRoster::writeNotice(RenewalReminderSummary::snapshot($mailed, $settings->renewal_year));
        }
    }

    /**
     * The key of the one open series for a send date, or null when none is: before the send date,
     * from the opening message's eighth day until six weeks, and once the second reminder has closed.
     */
    private function openSeries(CarbonImmutable $sendDate, CarbonImmutable $today): ?string
    {
        $open = null;

        foreach (self::SERIES as $key => $window) {
            $opens = $sendDate->addDays($window['opens'])->startOfDay();

            if ($today->lt($opens)) {
                break;
            }

            $closed = $window['open_days'] !== null && $today->gte($opens->addDays($window['open_days']));
            $open = $closed ? null : (string) $key;
        }

        return $open;
    }

    /**
     * The two series families: their Category, send date and message text by series key.
     *
     * @return array<string, array{Category, Carbon|null, array<string, ?string>}>
     */
    private function families(RenewalSetting $settings): array
    {
        return [
            'active' => [Category::Active, $settings->active_send_date, [
                'opening' => $settings->active_opening_message,
                '1' => $settings->active_message_1,
                '2' => $settings->active_message_2,
            ]],
            'sustaining' => [Category::Sustaining, $settings->sustaining_send_date, [
                'opening' => $settings->sustaining_opening_message,
                '1' => $settings->sustaining_message_1,
                '2' => $settings->sustaining_message_2,
            ]],
        ];
    }

    /**
     * Write one series' missing rows. Returns the full names of the Members this run wrote for.
     *
     * @return list<string>
     */
    private function writeSeries(string $series, Category $category, int $renewalYear, ?string $message): array
    {
        $members = Member::query()
            ->where('category', $category)
            ->where('no_email', false)
            ->where(fn (Builder $query) => $query
                ->whereNull('paid_through_year')
                ->orWhere('paid_through_year', '<', $renewalYear))
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        $names = [];

        foreach ($members as $member) {
            $row = Delivery::firstOrCreate(
                [
                    'kind' => DeliveryKind::RenewalReminder,
                    'series' => $series,
                    'series_year' => $renewalYear,
                    'member_id' => $member->getKey(),
                ],
                [
                    'email' => $member->email,
                    'payload' => [
                        'series' => $series,
                        'renewal_year' => $renewalYear,
                        'message' => (string) $message,
                    ],
                    'state' => DeliveryState::Pending,
                    'next_attempt_at' => now(),
                ],
            );

            if ($row->wasRecentlyCreated) {
                $names[] = $member->fullName();
            }
        }

        return $names;
    }
}
