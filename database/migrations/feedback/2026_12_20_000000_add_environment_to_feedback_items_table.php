<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Feedback items gain the environment that sent them (#1186, ADR-0035 §8). Beta and staging
 * share the feedback database, so each app lists only its own side: Beta items show real
 * Member data and never appear on staging. Additive: every item sent before this column
 * came from staging or local, so the default marks them `staging`.
 */
return new class extends Migration
{
    protected $connection = 'feedback';

    public function up(): void
    {
        Schema::table('feedback_items', function (Blueprint $table) {
            $table->string('environment', 20)->default('staging')->after('id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('feedback_items', function (Blueprint $table) {
            $table->dropIndex(['environment']);
            $table->dropColumn('environment');
        });
    }
};
