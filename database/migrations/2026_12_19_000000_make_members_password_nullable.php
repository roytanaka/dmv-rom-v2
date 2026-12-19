<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A Member may have no password yet (#1177, ADR-0035 §7): null means they have never chosen a v2
 * password, so they sign in with the First sign-in until they save one. Only loosens (ADR-0042).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->string('password')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->string('password')->nullable(false)->change();
        });
    }
};
