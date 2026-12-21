<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where each of a Member's Positions stands on the Group's Leadership card (#1238): a list with
 * one place per ";"-separated Position, in the same order, counted from 0 in Legacy's
 * `<symbol>Exec` list. The legacy import sets it. Null for a Position given or edited in v2,
 * which the card lists after the ordered ones.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('group_member', function (Blueprint $table) {
            $table->json('position_orders')->nullable()->after('position');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('group_member', function (Blueprint $table) {
            $table->dropColumn('position_orders');
        });
    }
};
