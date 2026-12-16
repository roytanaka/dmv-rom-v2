<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The flag-switch log (ADR-0042 §11): one row per Feature flag switch, from the command or
 * the MCP tool.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flag_switches', function (Blueprint $table) {
            $table->id();
            $table->string('flag');
            // `everyone` or `members`; `emails` lists the Members for the latter.
            $table->string('scope');
            $table->json('emails')->nullable();
            $table->boolean('on');
            $table->json('before');
            $table->json('after');
            $table->string('actor');
            $table->string('channel');
            $table->timestamp('created_at')->nullable();

            $table->index(['flag', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flag_switches');
    }
};
