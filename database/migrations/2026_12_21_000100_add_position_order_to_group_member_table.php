<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where a Member's Position stands in the Group's Leadership card (#1238): the place of their
 * first position in Legacy's `<symbol>Exec` list, from 0. The legacy import sets it. Null for a
 * Position given in v2, which the card lists after the ordered ones.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('group_member', function (Blueprint $table) {
            $table->unsignedSmallInteger('position_order')->nullable()->after('position');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('group_member', function (Blueprint $table) {
            $table->dropColumn('position_order');
        });
    }
};
