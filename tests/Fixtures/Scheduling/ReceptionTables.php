<?php

namespace Tests\Fixtures\Scheduling;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\LegacyFixture;

/**
 * Reception's scheduling tables in the fixture Legacy schema (#1134): `receptionSchedules` (one
 * row per month) and `receptionscheduledTours` (one row per seat). Reception has no shift kinds.
 * Listed in {@see LegacyFixture::SCHEDULING}, which creates and drops them with the rest.
 */
final class ReceptionTables
{
    public const TABLES = ['receptionSchedules', 'receptionscheduledTours'];

    public static function create(): void
    {
        $schema = Schema::connection('legacy');

        $schema->create('receptionSchedules', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->char('YYYYMM', 10)->nullable();
            $table->string('MONTH_YEAR', 50)->default('');
            $table->string('notes', 255)->nullable()->default('');
            $table->string('status', 12)->default('edit');
            $table->tinyInteger('confirmed')->default(0);
        });

        $schema->create('receptionscheduledTours', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->string('Day', 11)->nullable();
            $table->time('Time')->nullable();
            $table->time('TimeEnd')->nullable();
            $table->date('Date')->nullable();
            $table->char('YYYYMM', 10)->nullable();
            $table->double('Visitors')->nullable();
            $table->integer('commID')->nullable()->default(0);
            $table->enum('Colour', ['red', 'blue'])->nullable();
            $table->tinyInteger('IsVet')->default(0);
            $table->char('VetText', 5)->nullable();
            $table->decimal('Count', 10, 0)->default(3);
            $table->tinyInteger('Confirmed')->default(0);
        });
    }

    /**
     * Insert one month's `receptionSchedules` row, posted for sign-up, and return its ID.
     *
     * @param  array<string, mixed>  $row
     */
    public static function schedule(string $yyyymm, array $row = []): int
    {
        return LegacyFixture::insert('receptionSchedules', $row + [
            'YYYYMM' => $yyyymm,
            'MONTH_YEAR' => date('F, Y', strtotime(substr($yyyymm, 0, 4).'-'.substr($yyyymm, 4, 2).'-01')),
            'status' => 'final',
        ]);
    }

    /**
     * Insert one `receptionscheduledTours` seat row and return its ID: a seat nobody holds, from
     * the start to the end given. The month comes from the date.
     *
     * @param  array<string, mixed>  $row
     */
    public static function seat(string $date, string $time, string $timeEnd, array $row = []): int
    {
        return LegacyFixture::insert('receptionscheduledTours', $row + [
            'Date' => $date,
            'Time' => $time,
            'TimeEnd' => $timeEnd,
            'YYYYMM' => str_replace('-', '', substr($date, 0, 7)),
            'Day' => strtoupper(date('D', strtotime($date))),
            'Colour' => 'blue',
            'Count' => 3,
        ]);
    }
}
