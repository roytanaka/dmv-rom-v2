/**
 * Unit tests for the Agenda's day-grouping (#355, ADR-0021 §5).
 *
 * Runs on Node's built-in test runner with native TypeScript support — no test
 * framework dependency (`node --test resources/js/scheduling/agenda.test.ts`, or
 * `pnpm test:unit`). Prior art: `resources/js/chrome/railFilter.test.ts`.
 *
 * The load-bearing case is the timezone one: a Shift's day is the day on the org wall
 * clock, not the viewer's zone and not UTC. A late-evening Toronto Shift stored as the
 * next UTC day must still group under the Toronto day it happens on — otherwise the
 * Agenda splits one evening across two headings. Grouping is a pure function of the
 * delivered instants and the org timezone; it issues no network request.
 */
import assert from 'node:assert/strict';
import test from 'node:test';
import {
    buildAgenda,
    buildMonthGrid,
    formatShiftDate,
    groupShiftsByDay,
    monthIndexOf,
    monthsInRange,
    orgDayKey,
    splitAtDay,
    weekdayLabels,
} from './agenda.ts';

const TORONTO = 'America/Toronto';

test('orgDayKey resolves the calendar day on the org wall clock', () => {
    // 01:00 UTC on Aug 6 is 21:00 EDT on Aug 5 in Toronto (UTC-4 in summer).
    assert.equal(orgDayKey('2026-08-06T01:00:00Z', TORONTO), '2026-08-05');
    assert.equal(orgDayKey('2026-08-05T14:00:00Z', TORONTO), '2026-08-05');
});

test('groups Shifts sharing an org-wall-clock day under one heading', () => {
    const groups = groupShiftsByDay(
        [
            { id: 1, starts_at: '2026-08-05T13:00:00Z' },
            { id: 2, starts_at: '2026-08-05T18:00:00Z' },
        ],
        TORONTO,
    );

    assert.equal(groups.length, 1);
    assert.equal(groups[0].date, '2026-08-05');
    assert.deepEqual(
        groups[0].shifts.map((s) => s.id),
        [1, 2],
    );
});

test('splits Shifts across days and orders the days ascending', () => {
    const groups = groupShiftsByDay(
        [
            { id: 1, starts_at: '2026-08-07T13:00:00Z' },
            { id: 2, starts_at: '2026-08-05T13:00:00Z' },
        ],
        TORONTO,
    );

    assert.deepEqual(
        groups.map((g) => g.date),
        ['2026-08-05', '2026-08-07'],
    );
});

test('buckets a late-evening Toronto Shift under the day it happens on, not the UTC day', () => {
    // 02:00 UTC on Aug 6 is 22:00 EDT on Aug 5 — the same Agenda day as an afternoon one.
    const groups = groupShiftsByDay(
        [
            { id: 1, starts_at: '2026-08-05T18:00:00Z' },
            { id: 2, starts_at: '2026-08-06T02:00:00Z' },
        ],
        TORONTO,
    );

    assert.equal(groups.length, 1);
    assert.equal(groups[0].date, '2026-08-05');
});

test('returns no groups for no Shifts', () => {
    assert.deepEqual(groupShiftsByDay([], TORONTO), []);
});

// ── Month-grid construction (#360, ADR-0021 §7) — the Calendar's shared pure layout ──

test('buildMonthGrid lays a month out as whole weeks of seven with leading and trailing blanks', () => {
    // Aug 2026: the 1st is a Saturday, so six leading blanks precede it under a Sunday
    // week start; 6 + 31 = 37 cells round up to six weeks (42), leaving five trailing blanks.
    const grid = buildMonthGrid([], 2026, 8);

    assert.equal(grid.year, 2026);
    assert.equal(grid.month, 8);
    assert.equal(grid.weeks.length, 6);
    assert.ok(
        grid.weeks.every((week) => week.length === 7),
        'every week is seven cells',
    );

    const flat = grid.weeks.flat();
    assert.deepEqual(
        flat.slice(0, 6).map((cell) => cell.date),
        [null, null, null, null, null, null],
        'six leading blanks before Saturday the 1st',
    );
    assert.equal(flat[6].date, '2026-08-01');
    assert.equal(flat[36].date, '2026-08-31');
    assert.deepEqual(
        flat.slice(37).map((cell) => cell.date),
        [null, null, null, null, null],
        'five trailing blanks fill the last week',
    );
});

test('buildMonthGrid pads a month that starts on the week start to exact weeks', () => {
    // Feb 2026: the 1st is a Sunday and the month has 28 days — four clean weeks, no blanks.
    const grid = buildMonthGrid([], 2026, 2);

    assert.equal(grid.weeks.length, 4);
    assert.equal(grid.weeks[0][0].date, '2026-02-01');
    assert.equal(grid.weeks[3][6].date, '2026-02-28');
});

test('buildMonthGrid drops each day-group into its own cell and leaves other days empty', () => {
    const grid = buildMonthGrid(
        [
            { date: '2026-08-05', shifts: [{ id: 1 }, { id: 2 }] },
            { date: '2026-08-06', shifts: [{ id: 3 }] },
        ],
        2026,
        8,
    );

    const cell = (date: string) => grid.weeks.flat().find((c) => c.date === date)!;

    assert.deepEqual(
        cell('2026-08-05').shifts.map((s) => s.id),
        [1, 2],
    );
    assert.deepEqual(
        cell('2026-08-06').shifts.map((s) => s.id),
        [3],
    );
    assert.deepEqual(cell('2026-08-07').shifts, [], 'a day with no group is an empty cell');
});

test('buildMonthGrid honours a Monday week start', () => {
    // Aug 1 2026 is a Saturday: five leading blanks under a Monday start, not six.
    const grid = buildMonthGrid([], 2026, 8, 1);
    const flat = grid.weeks.flat();

    assert.deepEqual(
        flat.slice(0, 5).map((cell) => cell.date),
        [null, null, null, null, null],
    );
    assert.equal(flat[5].date, '2026-08-01');
});

// ── Own-vs-foreign partition (#361, ADR-0021 §Sign-up) — cross-Group open Shifts ──

test('buildAgenda keeps own Shifts and foreign open Shifts on the same day, never interleaved', () => {
    const days = buildAgenda(
        [{ id: 1, starts_at: '2026-08-05T14:00:00Z' }],
        [{ id: 9, starts_at: '2026-08-05T18:00:00Z', group_name: 'Visitor Wayfinders' }],
        TORONTO,
    );

    assert.equal(days.length, 1);
    assert.equal(days[0].date, '2026-08-05');
    // Own Shifts stay in `shifts`; the foreign one is never mixed in.
    assert.deepEqual(
        days[0].shifts.map((s) => s.id),
        [1],
    );
    // The foreign Shift lives in an attributed band, out of the own list.
    assert.equal(days[0].bands.length, 1);
    assert.equal(days[0].bands[0].group, 'Visitor Wayfinders');
    assert.deepEqual(
        days[0].bands[0].shifts.map((s) => s.id),
        [9],
    );
});

test('buildAgenda groups a day’s foreign Shifts into one band per owning Group', () => {
    const days = buildAgenda(
        [],
        [
            { id: 9, starts_at: '2026-08-05T14:00:00Z', group_name: 'Visitor Wayfinders' },
            { id: 10, starts_at: '2026-08-05T15:00:00Z', group_name: 'Visitor Guides' },
            { id: 11, starts_at: '2026-08-05T16:00:00Z', group_name: 'Visitor Wayfinders' },
        ],
        TORONTO,
    );

    assert.equal(days.length, 1);
    // One band per owning Group, in first-seen (start) order; each attributed.
    assert.deepEqual(
        days[0].bands.map((b) => b.group),
        ['Visitor Wayfinders', 'Visitor Guides'],
    );
    assert.deepEqual(
        days[0].bands[0].shifts.map((s) => s.id),
        [9, 11],
    );
});

test('buildAgenda surfaces a foreign-only day and orders all days ascending', () => {
    const days = buildAgenda(
        [{ id: 1, starts_at: '2026-08-07T14:00:00Z' }],
        [{ id: 9, starts_at: '2026-08-05T14:00:00Z', group_name: 'Visitor Wayfinders' }],
        TORONTO,
    );

    assert.deepEqual(
        days.map((d) => d.date),
        ['2026-08-05', '2026-08-07'],
    );
    // The foreign-only day carries no own Shifts but still its band.
    assert.deepEqual(days[0].shifts, []);
    assert.equal(days[0].bands[0].group, 'Visitor Wayfinders');
    // The own-only day carries no bands.
    assert.deepEqual(days[1].bands, []);
});

test('buildAgenda returns no days when there is nothing to show', () => {
    assert.deepEqual(buildAgenda([], [], TORONTO), []);
});

test('monthsInRange yields the single month a within-month range sits in', () => {
    assert.deepEqual(monthsInRange('2026-08-03', '2026-08-05'), [{ year: 2026, month: 8 }]);
});

test('monthsInRange yields every month a range spans, across a year boundary', () => {
    assert.deepEqual(monthsInRange('2026-11-20', '2027-02-02'), [
        { year: 2026, month: 11 },
        { year: 2026, month: 12 },
        { year: 2027, month: 1 },
        { year: 2027, month: 2 },
    ]);
});

test("formatShiftDate names a Shift's org-wall-clock day in the Agenda's long format", () => {
    // 14:00 UTC on Aug 5 is 10:00 EDT — the Toronto day is Aug 5.
    assert.equal(formatShiftDate('2026-08-05T14:00:00Z', 'en-CA', TORONTO), 'Wednesday, August 5');
});

test('formatShiftDate reads the date on the org wall clock, not UTC', () => {
    // 01:00 UTC on Aug 6 is 21:00 EDT on Aug 5 in Toronto — the card names Aug 5, not Aug 6.
    assert.equal(formatShiftDate('2026-08-06T01:00:00Z', 'en-CA', TORONTO), 'Wednesday, August 5');
});

test('splitAtDay folds the days before the opening day and keeps the rest', () => {
    const days = [{ date: '2026-08-01' }, { date: '2026-08-14' }, { date: '2026-08-15' }, { date: '2026-08-20' }];
    const { earlier, later } = splitAtDay(days, '2026-08-15');

    assert.deepEqual(
        earlier.map((d) => d.date),
        ['2026-08-01', '2026-08-14'],
    );
    assert.deepEqual(
        later.map((d) => d.date),
        ['2026-08-15', '2026-08-20'],
    );
});

test('splitAtDay at the first day leaves no earlier days', () => {
    const { earlier, later } = splitAtDay([{ date: '2026-09-01' }, { date: '2026-09-02' }], '2026-09-01');

    assert.equal(earlier.length, 0);
    assert.equal(later.length, 2);
});

test('monthIndexOf finds the month that holds a date, else the first month', () => {
    const months = monthsInRange('2026-07-20', '2026-09-10');

    assert.equal(monthIndexOf(months, '2026-08-15'), 1);
    assert.equal(monthIndexOf(months, '2026-09-10'), 2);
    assert.equal(monthIndexOf(months, '2026-12-01'), 0);
});

test('weekdayLabels names the seven columns Sunday first, in the locale', () => {
    assert.deepEqual(weekdayLabels('en-CA'), ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']);
    assert.deepEqual(weekdayLabels('fr-CA'), ['dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.']);
});

test('buildMonthGrid lays out any month, with no Schedule to bound it (My Calendar, #1047)', () => {
    // March 2031: the 1st is a Saturday. A day's entries land in its cell, so My Calendar can
    // feed it one month at a time years ahead.
    const grid = buildMonthGrid([{ date: '2031-03-14', shifts: [{ id: 7 }] }], 2031, 3);

    assert.equal(grid.weeks[0][6].date, '2031-03-01');
    const cell = grid.weeks.flat().find((c) => c.date === '2031-03-14');
    assert.deepEqual(cell?.shifts, [{ id: 7 }]);
});
