<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The Objects capability (#1059, ADR-0039 §1): the switch that gives a Group its Objects tab.
     * Objects no longer hang off `has_scheduling`. Gallery Interpreters turn it on.
     *
     * A Group that already owns an Object (in any status) gets the capability on, so a database
     * migrated rather than reseeded keeps its Objects tab and its Sign-up picker.
     */
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->boolean('has_objects')->default(false)->after('has_bookings');
        });

        DB::table('groups')
            ->whereIn('id', DB::table('objects')->select('group_id'))
            ->update(['has_objects' => true]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->dropColumn('has_objects');
        });
    }
};
