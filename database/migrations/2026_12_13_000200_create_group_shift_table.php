<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Groups a `chosen` Shift is offered to (#1012, ADR-0021 §4). Stored on the Shift itself: a
 * saved group list is expanded into these rows at save time, so editing the list later never
 * changes who may sign up for a Shift already published.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('group_shift', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shift_id')->constrained()->cascadeOnDelete();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->unique(['shift_id', 'group_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_shift');
    }
};
