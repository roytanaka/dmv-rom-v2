<?php

namespace Tests\Fixtures\Scheduling;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\LegacyFixture;

/**
 * Visitor Guides' scheduling tables in the fixture Legacy schema (#1129): `vgShiftTypes` (the
 * shift kinds), `vgSchedules` (one row per month) and `vgscheduledTours` (one row per seat).
 * Listed in {@see LegacyFixture::SCHEDULING}, which creates and drops them with the rest.
 */
final class VisitorGuidesTables
{
    public const TABLES = ['vgShiftTypes', 'vgSchedules', 'vgscheduledTours'];

    public static function create(): void
    {
        $schema = Schema::connection('legacy');

        $schema->create('vgShiftTypes', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->string('Shift', 255);
            $table->tinyInteger('Active')->default(1);
        });

        $schema->create('vgSchedules', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->char('YYYYMM', 10)->nullable();
            $table->char('MONTH_YEAR', 50)->default('');
            $table->char('notes', 255)->nullable()->default('');
            $table->char('status', 12)->default('edit');
            $table->tinyInteger('confirmed')->default(0);
        });

        $schema->create('vgscheduledTours', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->char('Day', 11)->nullable();
            $table->time('Time')->nullable();
            $table->date('Date')->nullable();
            $table->char('YYYYMM', 10)->nullable();
            $table->double('Visitors')->nullable();
            $table->integer('VgID')->nullable()->default(0);
            $table->enum('Colour', ['red', 'blue'])->nullable();
            $table->tinyInteger('IsVet')->default(0);
            $table->char('VetText', 5)->nullable();
            $table->float('Count')->default(1);
            $table->integer('MemberID')->default(0);
            $table->string('Type', 255)->default('Desk');
            $table->integer('SPScheduleID')->default(0);
            $table->tinyInteger('Confirmed')->default(0);
        });
    }

    /** Legacy's five live shift kinds, with their real IDs, and one of its two blank rows. */
    public static function seedShiftTypes(): void
    {
        foreach ([1 => 'Desk', 2 => 'Chen Court Bar', 3 => 'Rotunda', 4 => 'Shadow', 5 => 'Wayfinding'] as $id => $name) {
            LegacyFixture::table('vgShiftTypes')->insert(['ID' => $id, 'Shift' => $name]);
        }

        LegacyFixture::table('vgShiftTypes')->insert(['ID' => 6, 'Shift' => '', 'Active' => 0]);
    }

    /**
     * Insert one month's `vgSchedules` row, posted for sign-up, and return its ID.
     *
     * @param  array<string, mixed>  $row
     */
    public static function schedule(string $yyyymm, array $row = []): int
    {
        return LegacyFixture::insert('vgSchedules', $row + [
            'YYYYMM' => $yyyymm,
            'MONTH_YEAR' => date('F, Y', strtotime(substr($yyyymm, 0, 4).'-'.substr($yyyymm, 4, 2).'-01')),
            'status' => 'final',
        ]);
    }

    /**
     * Insert one `vgscheduledTours` seat row and return its ID: a one-hour Desk seat nobody
     * holds, unless the row says otherwise. The month comes from the date.
     *
     * @param  array<string, mixed>  $row
     */
    public static function seat(string $date, string $time, array $row = []): int
    {
        return LegacyFixture::insert('vgscheduledTours', $row + [
            'Date' => $date,
            'Time' => $time,
            'YYYYMM' => str_replace('-', '', substr($date, 0, 7)),
            'Day' => strtoupper(date('D', strtotime($date))),
            'Colour' => 'blue',
            'Count' => 1,
            'Type' => 'Desk',
        ]);
    }
}
