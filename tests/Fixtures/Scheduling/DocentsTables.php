<?php

namespace Tests\Fixtures\Scheduling;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\LegacyFixture;

/**
 * Docents' daily-tour scheduling tables in the fixture Legacy schema (#1130):
 * `docentsignupTour` (the tour slots, which are the shift kinds), `docentSchedules` (a daily-tour
 * row and a group-tour row per month) and `docentscheduledTours` (one row per tour, so per seat).
 * Listed in {@see LegacyFixture::SCHEDULING}, which creates and drops them with the rest.
 */
final class DocentsTables
{
    public const TABLES = ['docentsignupTour', 'docentSchedules', 'docentscheduledTours'];

    public static function create(): void
    {
        $schema = Schema::connection('legacy');

        $schema->create('docentsignupTour', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->string('Name', 255);
            $table->tinyInteger('Active')->default(1);
            $table->tinyInteger('VetTour')->default(0);
        });

        $schema->create('docentSchedules', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->char('YYYYMM', 50)->nullable();
            $table->char('MONTH_YEAR', 50)->nullable();
            $table->char('notes', 255)->nullable()->default('');
            $table->char('status', 12)->nullable()->default('edit');
            $table->double('ExhibitionRevenue')->default(0);
            $table->tinyInteger('confirmed')->default(0);
        });

        $schema->create('docentscheduledTours', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->char('Day', 255)->nullable();
            $table->dateTime('Time')->nullable();
            $table->dateTime('Date')->nullable();
            $table->char('YYYYMM', 10)->nullable();
            $table->char('PostedTour', 255)->nullable();
            $table->double('Visitors')->nullable();
            $table->integer('Interactions')->default(0);
            $table->integer('DocentID')->nullable()->default(0);
            $table->integer('TourID')->nullable();
            $table->integer('SignupTourID')->default(1);
            $table->tinyInteger('IsVet')->default(0);
            $table->tinyInteger('DocentNOTQualified')->default(0);
            $table->char('VetText', 5)->nullable();
            $table->integer('Count')->default(1);
            $table->tinyInteger('Confirmed')->default(0);
        });
    }

    /** Legacy's first four tour slots, with their real IDs and names, trailing spaces included. */
    public static function seedSignupTours(): void
    {
        foreach ([1 => 'Gallery/Theme      >', 2 => 'Museum Highlights', 3 => 'Family Museum', 5 => 'Water'] as $id => $name) {
            LegacyFixture::table('docentsignupTour')->insert(['ID' => $id, 'Name' => $name, 'Active' => $id === 5 ? 0 : 1]);
        }
    }

    /**
     * Insert one month's daily-tour `docentSchedules` row, posted for sign-up, and return its ID.
     *
     * @param  array<string, mixed>  $row
     */
    public static function schedule(string $yyyymm, array $row = []): int
    {
        return LegacyFixture::insert('docentSchedules', $row + [
            'YYYYMM' => $yyyymm,
            'MONTH_YEAR' => date('F, Y', strtotime(substr($yyyymm, 0, 4).'-'.substr($yyyymm, 4, 2).'-01')),
            'notes' => 'You may sign up for any remaining tours.',
            'status' => 'signup',
        ]);
    }

    /**
     * Insert one `docentscheduledTours` row and return its ID: a free Museum Highlights tour,
     * unless the row says otherwise. Legacy keeps the day as a DATETIME at midnight and the time
     * as a DATETIME on 30 December 1899. The month comes from the date.
     *
     * @param  array<string, mixed>  $row
     */
    public static function tour(string $date, string $time, array $row = []): int
    {
        return LegacyFixture::insert('docentscheduledTours', $row + [
            'Date' => "{$date} 00:00:00",
            'Time' => "1899-12-30 {$time}",
            'YYYYMM' => str_replace('-', '', substr($date, 0, 7)),
            'Day' => strtoupper(date('D', strtotime($date))),
            'SignupTourID' => 2,
        ]);
    }
}
