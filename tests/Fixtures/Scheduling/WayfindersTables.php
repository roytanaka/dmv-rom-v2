<?php

namespace Tests\Fixtures\Scheduling;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\LegacyFixture;

/**
 * Visitor Wayfinders' scheduling tables in the fixture Legacy schema (#1133): `specialEvents`
 * (one row per event, Wayfinders' and the Friends committees'), `specialActivities` (the shift
 * kinds), `specialRoles` (an activity on one event, with who may take it) and `specialSchedule`
 * (one row per seat). Listed in {@see LegacyFixture::SCHEDULING}.
 */
final class WayfindersTables
{
    public const TABLES = ['specialEvents', 'specialActivities', 'specialRoles', 'specialSchedule'];

    public static function create(): void
    {
        $schema = Schema::connection('legacy');

        $schema->create('specialEvents', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->string('committee', 24)->default('special');
            $table->string('Name', 255);
            $table->date('startdate');
            $table->date('enddate');
            $table->tinyInteger('visible')->default(0);
            $table->mediumText('comments')->default('');
            $table->tinyInteger('ScheduleUsing')->default(0);
            $table->integer('DisplayStyle')->default(1);
            $table->integer('CreatorID')->default(1);
            $table->tinyInteger('Confirmed')->default(0);
            $table->tinyInteger('Active')->default(1);
        });

        $schema->create('specialActivities', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->string('Name', 255);
            $table->string('VGActivity', 64)->default('');
            $table->tinyInteger('Active')->default(1);
        });

        $schema->create('specialRoles', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->integer('EventID')->default(4);
            $table->string('Name', 255);
            $table->string('Description', 255)->default('');
            $table->integer('Eligible')->default(0);
            $table->integer('Required')->default(1);
            $table->string('VGActivity', 64)->default('');
            $table->integer('ActivityID')->default(0);
        });

        $schema->create('specialSchedule', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->integer('EventID');
            $table->integer('ActivityID')->nullable();
            $table->date('shiftDate');
            $table->char('YYYYMM', 6)->nullable();
            $table->time('shiftStartTime');
            $table->time('shiftEndTime')->nullable();
            $table->integer('RoleID');
            $table->integer('Visitors')->default(0);
            $table->integer('MemberID')->default(0);
            $table->tinyInteger('Confirmed')->default(0);
            $table->integer('Count')->default(2);
            $table->string('VGActivity', 16)->default('');
            $table->integer('VGScheduleID')->default(0);
            $table->integer('VgID')->default(0);
        });
    }

    /** Some of Legacy's activities, with their real IDs. */
    public static function seedActivities(): void
    {
        foreach ([58 => 'LEVEL 1 WAYFINDING', 68 => 'LEVEL 2 WAYFINDING', 114 => 'MAIN INFO DESK'] as $id => $name) {
            LegacyFixture::table('specialActivities')->insert(['ID' => $id, 'Name' => $name]);
        }

        LegacyFixture::table('specialActivities')->insert(['ID' => 3, 'Name' => 'Digital WAYFINDING', 'Active' => 0]);
    }

    /**
     * Insert one Wayfinders event, posted for sign-up, and return its ID.
     *
     * @param  array<string, mixed>  $row
     */
    public static function event(string $name, string $startdate, string $enddate, array $row = []): int
    {
        return LegacyFixture::insert('specialEvents', $row + [
            'Name' => $name,
            'startdate' => $startdate,
            'enddate' => $enddate,
            'visible' => 1,
            'ScheduleUsing' => 1,
            'CreatorID' => 2969,
        ]);
    }

    /**
     * Insert one role, an activity on one event that `Eligible` may take, and return its ID.
     * Everyone may take it, unless the row says otherwise.
     *
     * @param  array<string, mixed>  $row
     */
    public static function role(int $eventId, int $activityId, array $row = []): int
    {
        $name = LegacyFixture::table('specialActivities')->where('ID', $activityId)->value('Name') ?? 'ROLE';

        return LegacyFixture::insert('specialRoles', $row + [
            'EventID' => $eventId,
            'Name' => $name,
            'Eligible' => 1,
            'Required' => 2,
            'ActivityID' => $activityId,
        ]);
    }

    /**
     * Insert one `specialSchedule` seat row of a role and return its ID: free, unless the row
     * says otherwise. The event and activity come from the role.
     *
     * @param  array<string, mixed>  $row
     */
    public static function seat(int $roleId, string $date, string $start, ?string $end, array $row = []): int
    {
        $role = LegacyFixture::table('specialRoles')->where('ID', $roleId)->first();

        return LegacyFixture::insert('specialSchedule', $row + [
            'EventID' => $role?->EventID ?? 0,
            'ActivityID' => $role?->ActivityID,
            'shiftDate' => $date,
            'YYYYMM' => str_replace('-', '', substr($date, 0, 7)),
            'shiftStartTime' => $start,
            'shiftEndTime' => $end,
            'RoleID' => $roleId,
            'Count' => 1,
        ]);
    }
}
