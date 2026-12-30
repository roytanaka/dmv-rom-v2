<?php

use App\Console\Commands\BlankExpiredSignIns;
use App\Console\Commands\DrainDeliveries;
use App\Console\Commands\RunDailyMailPass;
use App\Legacy\Commands\ImportCommand;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// The Drain (spec #479, ADR-0024) — every minute, empties a slice of the Delivery queue. The
// overlap lock (10-minute expiry, on the database cache store, which is this app's default)
// keeps a slow pass from double-sending and a crashed one from jamming the queue. The crontab
// line that runs the scheduler is a per-environment human step in the deploy docs.
//
// The heartbeat (ADR-0024 §10, #493): a Sentry cron monitor checks in at the start and end of
// each pass. Sentry emails the developer when a minute's check-in is more than two minutes late,
// which is how a dead cron is noticed from outside the host. A pass longer than the overlap lock's
// 10 minutes counts as failed. No DSN, no check-ins. The daily pass is not monitored: a dead
// scheduler trips this monitor, and a throwing daily pass reports as an error.
Schedule::command(DrainDeliveries::class)
    ->everyMinute()
    ->withoutOverlapping(10)
    ->sentryMonitor(monitorSlug: 'mail-drain', checkInMargin: 2, maxRuntime: 10);

// The daily pass (spec #479, ADR-0024 §7, §10) — 06:00 in the org timezone, writes the day's
// Reminder Deliveries; the Drain sends them within the hour. The same 10-minute overlap lock as
// the Drain guards it, so a crashed pass cannot jam the queue for the default 24 hours. It only
// writes rows and never talks SMTP; a throwing pass reports as an error rather than tripping the
// Drain's cron monitor.
Schedule::command(RunDailyMailPass::class)
    ->dailyAt('06:00')
    ->timezone(config('app.org_timezone'))
    ->withoutOverlapping(10);

// The Sign-in log's retention (#926, ADR-0038 §12) — nightly, blanks the IP address and user agent
// on rows past one year.
Schedule::command(BlankExpiredSignIns::class)
    ->dailyAt('03:00')
    ->timezone(config('app.org_timezone'))
    ->withoutOverlapping(10);

// The Legacy import (spec #1114, ADR-0035 §4): nightly at 04:30, after the Legacy app's own
// 03:00 job, and only where LEGACY_IMPORT_ENABLED is on (Beta). Elsewhere the scheduler skips
// it, and `legacy:import` still runs by hand. The overlap lock lasts six hours (360 minutes).
// It must outlast the slowest run: a first run inserts every row of every table (5 minutes
// against the local Legacy copy, with no files) and then copies every Legacy document file,
// on shared hosting. A run that outlived its lock would have a second one start beside it. Six
// hours still frees a lock a crashed run left before the next night's run.
Schedule::command(ImportCommand::class)
    ->dailyAt('04:30')
    ->timezone(config('app.org_timezone'))
    ->withoutOverlapping(360)
    ->when(fn () => config('legacy.import_enabled'));
