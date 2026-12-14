<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Staging's sessions, on the feedback connection (#1022). Every staging deploy runs
 * `migrate:fresh --seed`, which drops the default `sessions` table and signs everyone out.
 * Deploys never reset the feedback database, so with `SESSION_CONNECTION=feedback` in the
 * staging `.env` a session survives the deploy. Same columns as the default `sessions` table.
 * Production keeps its sessions on the default connection and never reads this table.
 */
return new class extends Migration
{
    protected $connection = 'feedback';

    public function up(): void
    {
        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            // The framework's session-store column, hard-named `user_id`: a Member id on the
            // other database, so no foreign key.
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
    }
};
