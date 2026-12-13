<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The "Choose who can sign up" switch (#1012, ADR-0021 §4). While on, the Group's Shift forms
 * offer a third audience, `chosen`, beside `group` and `open`. Off by default (ADR-0015: opt-in).
 * Turning it off leaves existing Chosen Shifts as saved.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->boolean('chosen_audiences')->default(false)->after('self_serve_unit_minutes');
        });
    }

    public function down(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->dropColumn('chosen_audiences');
        });
    }
};
