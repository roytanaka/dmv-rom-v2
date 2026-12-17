<?php

namespace Tests\Fixtures\Scheduling;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\LegacyFixture;

/**
 * Gallery Interpreters' scheduling tables in the fixture Legacy schema (#1131): `gitour` (the
 * stations, which are the shift kinds), `giSchedules` (one row per month) and
 * `gischeduledTours` (one row per shift, with its sign-up). Listed in
 * {@see LegacyFixture::SCHEDULING}, which creates and drops them with the rest.
 */
final class GalleryInterpretersTables
{
    public const TABLES = ['gitour', 'giSchedules', 'gischeduledTours'];

    public static function create(): void
    {
        $schema = Schema::connection('legacy');

        $schema->create('gitour', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->string('Name', 255);
            $table->string('FullName', 255)->default('');
            $table->integer('Floor')->default(1);
            $table->integer('CategoryID')->default(1);
            $table->tinyInteger('Active')->default(1);
        });

        $schema->create('giSchedules', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->char('YYYYMM', 50)->nullable();
            $table->char('MONTH_YEAR', 50)->nullable();
            $table->char('notes', 255)->nullable()->default('');
            $table->char('status', 12)->nullable()->default('edit');
            $table->tinyInteger('confirmed')->default(0);
        });

        $schema->create('gischeduledTours', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->char('Day', 255)->nullable();
            $table->time('Time')->nullable();
            $table->date('Date')->nullable();
            $table->char('YYYYMM', 10)->nullable();
            $table->double('Visitors')->nullable();
            $table->integer('MemberID')->default(0);
            $table->integer('TourID')->default(0);
            $table->integer('EventID')->default(0);
            $table->string('ObjectID', 100)->default('0');
            $table->string('ObjectText', 512)->nullable();
            $table->integer('Count')->default(1);
            $table->tinyInteger('Confirmed')->default(0);
        });
    }

    /**
     * Insert one `gitour` station and return its ID.
     *
     * @param  array<string, mixed>  $row
     */
    public static function tour(int $id, string $name, array $row = []): int
    {
        return LegacyFixture::insert('gitour', $row + ['ID' => $id, 'Name' => $name, 'FullName' => $name]);
    }

    /**
     * Insert one month's `giSchedules` row, open for sign-up, and return its ID.
     *
     * @param  array<string, mixed>  $row
     */
    public static function schedule(string $yyyymm, array $row = []): int
    {
        return LegacyFixture::insert('giSchedules', $row + [
            'YYYYMM' => $yyyymm,
            'MONTH_YEAR' => date('F, Y', strtotime(substr($yyyymm, 0, 4).'-'.substr($yyyymm, 4, 2).'-01')),
            'status' => 'signup',
        ]);
    }

    /**
     * Insert one `gischeduledTours` row and return its ID: an empty template row for that start
     * (nobody, no station, one unit), unless the row says otherwise. The month comes from the date.
     *
     * @param  array<string, mixed>  $row
     */
    public static function seat(string $date, string $time, array $row = []): int
    {
        return LegacyFixture::insert('gischeduledTours', $row + [
            'Date' => $date,
            'Time' => $time,
            'YYYYMM' => str_replace('-', '', substr($date, 0, 7)),
            'Day' => strtoupper(date('D', strtotime($date))),
        ]);
    }
}
