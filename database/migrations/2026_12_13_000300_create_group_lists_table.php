<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Saved group lists (#1012, ADR-0021 §4): a named set of Groups the super-tier keeps in DMV
 * Settings, such as "MIS". A Shift form uses one to fill its chosen Groups in one step; the Shift
 * keeps the Groups, not the list. The name is content, single-column (ADR-0004).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('group_lists', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('group_group_list', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_list_id')->constrained()->cascadeOnDelete();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->unique(['group_list_id', 'group_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_group_list');
        Schema::dropIfExists('group_lists');
    }
};
