<?php

namespace Tests\Fixtures\Scheduling;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\LegacyFixture;

/**
 * GDR's daily-tour scheduling tables in the fixture Legacy schema (#1132): `gdrsignupTour` (the
 * slots a guide signs up for, the shift kinds), `gdrSchedules` (one daily row and one `group`
 * row per month) and `gdrscheduledTours` (one row per seat). Listed in
 * {@see LegacyFixture::SCHEDULING}, which creates and drops them with the rest.
 */
final class GdrTables
{
    public const TABLES = ['gdrsignupTour', 'gdrSchedules', 'gdrscheduledTours'];

    public static function create(): void
    {
        $schema = Schema::connection('legacy');

        $schema->create('gdrsignupTour', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->char('Name', 150);
            $table->tinyInteger('Active')->default(1);
        });

        $schema->create('gdrSchedules', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->char('YYYYMM', 50)->nullable();
            $table->char('MONTH_YEAR', 50)->nullable();
            $table->char('notes', 255)->nullable()->default('');
            $table->char('status', 12)->nullable()->default('edit');
            $table->tinyInteger('confirmed')->default(0);
        });

        $schema->create('gdrscheduledTours', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->char('Day', 255)->nullable();
            $table->dateTime('Time')->nullable();
            $table->dateTime('Date')->nullable();
            $table->char('YYYYMM', 10)->nullable();
            $table->char('PostedTour', 255)->nullable();
            $table->double('Visitors')->nullable();
            $table->double('Visitorsfr')->nullable();
            $table->double('Visitorspq')->nullable();
            $table->double('Visitorsto')->nullable();
            $table->double('Visitorsroc')->nullable();
            $table->double('Visitorsoth')->nullable();
            $table->integer('Interactions')->default(0);
            $table->integer('GDRID')->nullable()->default(0);
            $table->integer('TourID')->nullable();
            $table->integer('SignupTourID')->default(1);
            $table->tinyInteger('IsVet')->default(0);
            $table->tinyInteger('DocentNOTQualified')->default(0);
            $table->char('VetText', 5)->nullable();
            $table->integer('Count')->default(1);
            $table->tinyInteger('Confirmed')->default(0);
        });
    }

    /** Four of Legacy's slots, with their real IDs and names as Legacy stores them. */
    public static function seedSignupTours(): void
    {
        foreach ([
            1 => 'Le choix du guide               >',
            2 => 'Les trésors du musée',
            3 => 'Le Canada au musée ',
            8 => 'Gallerie ou Musee              >',
        ] as $id => $name) {
            LegacyFixture::table('gdrsignupTour')->insert(['ID' => $id, 'Name' => $name]);
        }
    }

    /**
     * Insert one month's daily `gdrSchedules` row, posted for sign-up, and return its ID.
     *
     * @param  array<string, mixed>  $row
     */
    public static function schedule(string $yyyymm, array $row = []): int
    {
        return LegacyFixture::insert('gdrSchedules', $row + [
            'YYYYMM' => $yyyymm,
            'MONTH_YEAR' => date('F, Y', strtotime(substr($yyyymm, 0, 4).'-'.substr($yyyymm, 4, 2).'-01')),
            'notes' => '',
            'status' => 'signup',
        ]);
    }

    /**
     * Insert one `gdrscheduledTours` seat row and return its ID: a free "Les trésors du musée"
     * seat, unless the row says otherwise. Legacy keeps the day and the time in two DATETIME
     * columns, the time on Access's day zero.
     *
     * @param  array<string, mixed>  $row
     */
    public static function seat(string $date, string $time, array $row = []): int
    {
        return LegacyFixture::insert('gdrscheduledTours', $row + [
            'Date' => "{$date} 00:00:00",
            'Time' => "1899-12-30 {$time}",
            'YYYYMM' => str_replace('-', '', substr($date, 0, 7)),
            'Day' => 'Jeu',
            'SignupTourID' => 2,
            'Count' => 1,
        ]);
    }
}
