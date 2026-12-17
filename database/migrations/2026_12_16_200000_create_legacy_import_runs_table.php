<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Legacy import's run report (spec #1114, ADR-0035 §4): one row per `legacy:import` run.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_import_runs', function (Blueprint $table) {
            $table->id();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            // App\Enums\LegacyImportStatus: running, clean, warnings, errors or failed.
            $table->string('status')->index();
            // The Cutover run (`--final`): every warning was recorded as an error.
            $table->boolean('final')->default(false);
            // Per v2 table: inserted, updated, deleted, unchanged. Empty for a failed run,
            // which rolled back.
            $table->json('counts')->nullable();
            // A list of {level, area, message}.
            $table->json('problems')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_import_runs');
    }
};
