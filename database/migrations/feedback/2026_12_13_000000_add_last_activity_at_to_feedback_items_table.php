<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Feedback items gain a last activity time (#1033, ADR-0041): set on create, on every new
 * comment and on every status change, so `list_feedback` can ask "what changed since?".
 * Existing items are filled from their newest comment, or their creation time when they
 * have none (no status-change time was ever kept).
 */
return new class extends Migration
{
    protected $connection = 'feedback';

    public function up(): void
    {
        Schema::table('feedback_items', function (Blueprint $table) {
            $table->timestamp('last_activity_at')->nullable()->after('app_version')->index();
        });

        DB::connection('feedback')->table('feedback_items')->update([
            'last_activity_at' => DB::raw('COALESCE((SELECT MAX(feedback_comments.created_at) FROM feedback_comments WHERE feedback_comments.feedback_item_id = feedback_items.id), feedback_items.created_at)'),
        ]);
    }

    public function down(): void
    {
        Schema::table('feedback_items', function (Blueprint $table) {
            $table->dropIndex(['last_activity_at']);
            $table->dropColumn('last_activity_at');
        });
    }
};
