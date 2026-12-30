<?php

use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Sentry\Breadcrumb;
use Sentry\CheckInStatus;
use Sentry\Event;
use Sentry\EventType;
use Sentry\Laravel\Features\ConsoleSchedulingIntegration;
use Sentry\Laravel\Integration;
use Sentry\SentrySdk;
use Sentry\State\Hub;
use Sentry\State\HubInterface;
use Sentry\Transport\Result;
use Sentry\Transport\ResultStatus;
use Sentry\Transport\TransportInterface;

/*
 * Sentry (#493, ADR-0024 §10): crash reports for the whole app, the Drain's cron monitor, and the
 * email-address scrubber. Test runs have no DSN (phpunit.xml), so Sentry is off for the rest of
 * the suite. The tests that need it on give the app a fake DSN and a transport that keeps every
 * event in memory, so nothing leaves the machine.
 */

/** A Sentry transport that records events instead of sending them. */
final class RecordingSentryTransport implements TransportInterface
{
    /** @var list<Event> */
    public array $events = [];

    public function send(Event $event): Result
    {
        // The SDK sends the same check-in object twice, changing its status in between: keep a
        // copy of each send as it was.
        if ($event->getCheckIn() !== null) {
            $event->setCheckIn(clone $event->getCheckIn());
        }

        $this->events[] = $event;

        return new Result(ResultStatus::success(), $event);
    }

    public function close(?int $timeout = null): Result
    {
        return new Result(ResultStatus::success());
    }

    /** @return list<Event> */
    public function ofType(EventType $type): array
    {
        return array_values(array_filter($this->events, fn (Event $event) => $event->getType() === $type));
    }
}

/**
 * Turn Sentry on in the booted app, sending to a recording transport: rebuild the hub from the
 * real config/sentry.php plus a DSN, and boot the scheduling feature that saw no DSN at boot.
 */
function turnSentryOn(): RecordingSentryTransport
{
    $transport = new RecordingSentryTransport;

    config(['sentry.dsn' => 'https://public@sentry.invalid/1', 'sentry.transport' => $transport]);
    app()->forgetInstance(HubInterface::class);
    app(HubInterface::class);
    app(ConsoleSchedulingIntegration::class)->boot();

    return $transport;
}

/** Run a scheduled task's before and after steps, without spawning its command. */
function runScheduledSteps(string $command): void
{
    /** @var ScheduledEvent $task */
    $task = collect(app(Schedule::class)->events())
        ->first(fn (ScheduledEvent $event) => str_contains($event->command, $command));

    $task->callBeforeCallbacks(app());
    $task->exitCode = 0;
    $task->callAfterCallbacks(app());
}

afterEach(function () {
    // The SDK keeps its hub in a static; leave the next test a hub with no client.
    SentrySdk::setCurrentHub(new Hub);
});

it('keeps Sentry off when no DSN is set', function () {
    expect(config('sentry.dsn'))->toBeEmpty()
        ->and(app('sentry')->getClient()->getOptions()->getDsn())->toBeNull();
});

it('sends no personal data and no request bodies', function () {
    expect(config('sentry.send_default_pii'))->toBeFalse()
        ->and(config('sentry.max_request_body_size'))->toBe('never');
});

it('reports exceptions with email addresses redacted from the message and breadcrumbs', function () {
    $transport = turnSentryOn();

    Integration::addBreadcrumb(new Breadcrumb(Breadcrumb::LEVEL_INFO, Breadcrumb::TYPE_DEFAULT, 'log.info', 'Queued a Notice for ada.lovelace@example.com', ['to' => 'ada.lovelace@example.com']));
    report(new RuntimeException('Expected response code 250 but got "550 <grace+rom@mail.example.org> rejected"'));

    $errors = $transport->ofType(EventType::event());

    expect($errors)->toHaveCount(1);

    $payload = json_encode([
        array_map(fn ($exception) => $exception->getValue(), $errors[0]->getExceptions()),
        array_map(fn ($breadcrumb) => [$breadcrumb->getMessage(), $breadcrumb->getMetadata()], $errors[0]->getBreadcrumbs()),
    ]);

    expect($payload)
        ->toContain('550 <[email]> rejected')
        ->toContain('Queued a Notice for [email]')
        ->not->toContain('@');
});

it('checks the Drain in with its cron monitor at the start and end of each pass', function () {
    $transport = turnSentryOn();

    runScheduledSteps('mail:drain');

    $checkIns = array_map(fn (Event $event) => $event->getCheckIn(), $transport->ofType(EventType::checkIn()));

    expect($checkIns)->toHaveCount(2)
        ->and($checkIns[0]->getMonitorSlug())->toBe('mail-drain')
        ->and($checkIns[0]->getStatus())->toEqual(CheckInStatus::inProgress())
        ->and($checkIns[0]->getMonitorConfig()->getSchedule()->getValue())->toBe('* * * * *')
        ->and($checkIns[0]->getMonitorConfig()->getCheckinMargin())->toBe(2)
        ->and($checkIns[0]->getMonitorConfig()->getMaxRuntime())->toBe(10)
        ->and($checkIns[1]->getStatus())->toEqual(CheckInStatus::ok())
        ->and($checkIns[1]->getId())->toBe($checkIns[0]->getId());
});

it('does not monitor the daily pass', function () {
    $transport = turnSentryOn();

    runScheduledSteps('mail:daily-pass');

    expect($transport->ofType(EventType::checkIn()))->toBeEmpty();
});
