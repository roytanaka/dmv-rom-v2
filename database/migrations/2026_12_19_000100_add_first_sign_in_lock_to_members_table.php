<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The First sign-in lock (#1180, ADR-0035 §7): a count of wrong First sign-in tries and the time
 * the 10th locked it. v2-only fields (ADR-0038 §13), never written by the Legacy import. Only adds
 * (ADR-0042).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->unsignedSmallInteger('first_sign_in_failures')->default(0)->after('password');
            $table->timestamp('first_sign_in_locked_at')->nullable()->after('first_sign_in_failures');
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->dropColumn(['first_sign_in_failures', 'first_sign_in_locked_at']);
        });
    }
};
