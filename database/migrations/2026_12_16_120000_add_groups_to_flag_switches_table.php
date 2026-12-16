<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A flag switch can name Groups (#1087, ADR-0042 §10): `groups` lists their names when the
 * switch's scope is `groups`, a snapshot like `emails`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('flag_switches', function (Blueprint $table) {
            $table->json('groups')->nullable()->after('emails');
        });
    }

    public function down(): void
    {
        Schema::table('flag_switches', function (Blueprint $table) {
            $table->dropColumn('groups');
        });
    }
};
