<?php

namespace Tests\Fixtures\Scheduling;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\LegacyFixture;

/**
 * Docents' and GDR's Tours, qualifications and group tours in the fixture Legacy schema (#1135):
 * `gdrtour` (`docenttour` is the Documents fixture's), `docentToTour` / `gdrToTour`
 * (qualifications), `docentsignupTourToTour` / `gdrsignupTourToTour` (slot to Tours),
 * `docentgroupTourType` / `gdrgroupTourType` (booking types), `docentgroupTours` /
 * `gdrgroupTours` (Bookings) and `docentgroupToDocent` / `gdrgroupToGDR` (who gives them).
 * Listed in {@see LegacyFixture::SCHEDULING}. Every table is latin1, whatever Legacy declares:
 * the MariaDB test connection is latin1.
 */
final class BookingsTables
{
    public const TABLES = [
        'gdrtour', 'docentToTour', 'gdrToTour', 'docentsignupTourToTour', 'gdrsignupTourToTour',
        'docentgroupTourType', 'gdrgroupTourType', 'docentgroupTours', 'gdrgroupTours',
        'docentgroupToDocent', 'gdrgroupToGDR',
    ];

    /** The roster link column of each committee's tables. */
    private const ROSTER_LINK = ['docent' => 'DocentID', 'gdr' => 'GDRID'];

    public static function create(): void
    {
        $schema = Schema::connection('legacy');

        $schema->create('gdrtour', function (Blueprint $table) {
            $table->charset('latin1');
            $table->char('Name', 255)->nullable();
            $table->integer('SectionID')->nullable();
            $table->integer('ID', true);
            $table->tinyInteger('Active')->default(1);
            $table->tinyInteger('ChoiceTour')->default(1);
            $table->tinyInteger('PublicTour')->default(1);
        });

        $schema->create('docentToTour', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('TourID')->default(1);
            $table->integer('DocentID')->default(0);
            $table->tinyInteger('Active')->default(1);
            $table->date('LastVetDate');
        });

        $schema->create('gdrToTour', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('TourID')->default(1);
            $table->integer('GDRID')->default(0);
            $table->char('Status', 50)->default('Active');
            $table->date('LastVetDate');
            $table->tinyInteger('Active')->default(1);
        });

        foreach (['docentsignupTourToTour', 'gdrsignupTourToTour'] as $name) {
            $schema->create($name, function (Blueprint $table) {
                $table->charset('latin1');
                $table->integer('SignUpTourID')->default(0);
                $table->integer('TourID')->default(0);
            });
        }

        foreach (['docentgroupTourType', 'gdrgroupTourType'] as $name) {
            $schema->create($name, function (Blueprint $table) {
                $table->charset('latin1');
                $table->integer('ID', true);
                $table->char('Name', 50);
                $table->char('PaidType', 50);
                $table->integer('RatePerVisitor')->default(5);
                $table->integer('RatePerDocentHour')->default(25);
            });
        }

        foreach (['docentgroupTours' => 'DocentShifts', 'gdrgroupTours' => 'GDRShifts'] as $name => $shifts) {
            $schema->create($name, function (Blueprint $table) use ($shifts) {
                $table->charset('latin1');
                $table->integer('ID', true);
                $table->char('Client_Name', 255)->nullable();
                $table->integer('TourID')->default(0);
                $table->integer('GroupTourTypeID')->default(0);
                $table->date('Date')->nullable();
                $table->time('Start_Time')->nullable();
                $table->time('End_Time')->nullable();
                $table->integer('Visitors')->default(0);
                $table->decimal('Earned', 20, 2)->default(0);
                $table->char('YYYYMM', 10)->nullable();
                $table->integer($shifts)->default(0);
                $table->integer('Required')->default(1);
                $table->string('OrderNumber', 255)->nullable();
                $table->string('OrderDate', 255)->nullable();
                $table->text('Comments')->nullable();
                $table->string('GroupLeader', 255)->nullable();
                $table->integer('NumberOfShifts')->default(1);
            });
        }

        foreach (['docentgroupToDocent' => 'DocentID', 'gdrgroupToGDR' => 'GDRID'] as $name => $link) {
            $schema->create($name, function (Blueprint $table) use ($link) {
                $table->charset('latin1');
                $table->integer('GroupTourID')->default(0);
                $table->integer($link)->default(0);
                $table->integer('Shifts')->default(1);
            });
        }
    }

    /** Legacy's five booking types for the committee, with their real IDs and rates. */
    public static function seedTypes(string $symbol): void
    {
        $free = $symbol === 'gdr' ? 'Libre' : 'Free';

        foreach ([1 => ['Tour', 'Paid', 5, 0], 2 => ['Tour', $free, 0, 0], 3 => ['Tour', 'Internal', 0, 0], 4 => ['Spot', 'Paid', 0, 25], 5 => ['Spot', $free, 0, 0]] as $id => [$name, $paid, $perVisitor, $perHour]) {
            LegacyFixture::table("{$symbol}groupTourType")->insert([
                'ID' => $id, 'Name' => $name, 'PaidType' => $paid, 'RatePerVisitor' => $perVisitor, 'RatePerDocentHour' => $perHour,
            ]);
        }
    }

    /** Insert one Tour of the committee (`docent`, `gdr`) and return its ID. */
    public static function tour(string $symbol, string $name, array $row = []): int
    {
        return LegacyFixture::insert("{$symbol}tour", $row + ['Name' => $name]);
    }

    /** Insert one qualification: the roster row holds the Tour. */
    public static function qualification(string $symbol, int $rosterId, int $tourId, array $row = []): void
    {
        LegacyFixture::table("{$symbol}ToTour")->insert($row + [
            'TourID' => $tourId, self::ROSTER_LINK[$symbol] => $rosterId, 'LastVetDate' => '2024-05-01',
        ]);
    }

    /** Map a tour slot (shift kind) to a Tour. */
    public static function slotTour(string $symbol, int $signupTourId, int $tourId): void
    {
        LegacyFixture::table("{$symbol}signupTourToTour")->insert(['SignUpTourID' => $signupTourId, 'TourID' => $tourId]);
    }

    /**
     * Insert one group tour (a Booking) and return its ID: a Tour Paid booking for one docent,
     * 10:00 to 11:00, unless the row says otherwise. The month comes from the date.
     *
     * @param  array<string, mixed>  $row
     */
    public static function booking(string $symbol, string $date, int $tourId, array $row = []): int
    {
        return LegacyFixture::insert("{$symbol}groupTours", $row + [
            'Client_Name' => 'Bloor Collegiate',
            'TourID' => $tourId,
            'GroupTourTypeID' => 1,
            'Date' => $date,
            'Start_Time' => '10:00:00',
            'End_Time' => '11:00:00',
            'YYYYMM' => str_replace('-', '', substr($date, 0, 7)),
            'Required' => 1,
        ]);
    }

    /** Put a roster row on a group tour. */
    public static function give(string $symbol, int $bookingId, int $rosterId): void
    {
        LegacyFixture::table($symbol === 'gdr' ? 'gdrgroupToGDR' : 'docentgroupToDocent')->insert([
            'GroupTourID' => $bookingId, self::ROSTER_LINK[$symbol] => $rosterId, 'Shifts' => 1,
        ]);
    }
}
