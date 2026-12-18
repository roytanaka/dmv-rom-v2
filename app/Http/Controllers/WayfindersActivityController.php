<?php

namespace App\Http\Controllers;

use App\Models\HoursRecord;
use App\Support\CsvExport;
use App\Support\OrgTime;
use App\Support\WayfindersActivity;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Wayfinders activity (#1152, spec #1147) — the org report that replaces Legacy's Project
 * Activity Report, for one month (`?month=YYYY-MM`, last month on the org wall clock by default).
 * The rows and the month picker come from {@see WayfindersActivity}. A malformed month is a 404.
 * Behind `viewOrgReports`, like the other org reports (ADR-0022 §4).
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
     * The gate, then the report for the month in view.
     *
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
    {
        abort_unless($request->user()->can('viewOrgReports', HoursRecord::class), 403);

        return WayfindersActivity::for($this->month($request));
    }

    /**
     * The first instant of the month in view on the org wall clock: `?month=YYYY-MM`, or last month
     * when absent. Anything else is a 404, so a mistyped link never shows a month it didn't ask for.
     */
    private function month(Request $request): CarbonImmutable
    {
        if (! $request->has('month')) {
            return OrgTime::now()->startOfMonth()->subMonth();
        }

        $value = $request->query('month');
        abort_unless(is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) === 1, 404);

        return CarbonImmutable::createFromFormat('Y-m-d H:i:s', "{$value}-01 00:00:00", config('app.org_timezone'));
    }
}
