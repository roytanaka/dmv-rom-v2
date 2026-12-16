<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The Objects capability (#1059, ADR-0039 §1): the switch that gives a Group its Objects tab.
     * Objects no longer hang off `has_scheduling`. Gallery Interpreters turn it on.
     */
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->boolean('has_objects')->default(false)->after('has_bookings');
        });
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
