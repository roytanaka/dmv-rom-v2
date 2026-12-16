<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When `updated_by` was last stamped (spec #1071): the Group Settings and DMV Settings
     * last-changed lines read this, not `updated_at`, which also moves on About text and banner
     * edits. Groups already stamped take their `updated_at` as the best guess.
     */
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->timestamp('settings_updated_at')->nullable()->after('updated_by');
        });

        DB::table('groups')
            ->whereNotNull('updated_by')
            ->update(['settings_updated_at' => DB::raw('updated_at')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->dropColumn('settings_updated_at');
        });
    }
};
