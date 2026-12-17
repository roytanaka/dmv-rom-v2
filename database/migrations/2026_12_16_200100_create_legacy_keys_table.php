<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Legacy import's key map (spec #1114, ADR-0035 §4): which v2 row each Legacy row became.
 * A re-run finds the row here and updates it; a v2 row whose key the run did not see is deleted.
 * One mapping table instead of a legacy-id column on every v2 table, so v2's own schema carries
 * no Legacy columns after Cutover.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_keys', function (Blueprint $table) {
            $table->id();
            // The Legacy table, without its `dmv_` prefix (`Committee`), or a name the importer
            // gives rows it builds itself (`section`).
            $table->string('source', 64);
            // The Legacy AUTO_INCREMENT id. Where v2 folds several Legacy rows into one, the
            // columns that define the v2 row.
            $table->string('source_key', 191);
            // The v2 model's morph class and id. No foreign key: the model is any table.
            $table->string('model_type', 100);
            $table->unsignedBigInteger('model_id');
            $table->foreignId('last_seen_run_id')->constrained('legacy_import_runs')->restrictOnDelete();

            $table->unique(['source', 'source_key', 'model_type']);
            $table->index(['model_type', 'model_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_keys');
    }
};
