<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The opening message (#1233, ADR-0038 §9): an optional text for Active and for Sustaining that the
 * daily pass sends on the send date, before the two reminders. Blank sends nothing. v2-only
 * (ADR-0038 §13): the Legacy app has no such text, so the import leaves these alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('renewal_settings', function (Blueprint $table) {
            $table->text('active_opening_message')->nullable()->after('sustaining_send_date');
            $table->text('sustaining_opening_message')->nullable()->after('active_message_2');
        });
    }

    public function down(): void
    {
        Schema::table('renewal_settings', function (Blueprint $table) {
            $table->dropColumn(['active_opening_message', 'sustaining_opening_message']);
        });
    }
};
