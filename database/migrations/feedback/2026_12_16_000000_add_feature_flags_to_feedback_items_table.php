<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Feedback items gain the names of the Feature flags that were on for the submitting Member
 * (#1089, ADR-0042 §15, ADR-0029 §11 amendment). Additive and nullable: older items have none.
 */
return new class extends Migration
{
    protected $connection = 'feedback';

    public function up(): void
    {
        Schema::table('feedback_items', function (Blueprint $table) {
            $table->json('feature_flags')->nullable()->after('app_version');
        });
    }

    public function down(): void
    {
        Schema::table('feedback_items', function (Blueprint $table) {
            $table->dropColumn('feature_flags');
        });
    }
};
