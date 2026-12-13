<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The flag (#1036, ADR-0041): Feedback items gain a status-changed time, and comments a
 * "posted by a Support-operator" mark. An item is flagged when it is closed and its newest
 * comment after the last status change has no mark ({@see FeedbackItem::scopeWithFlag()}).
 *
 * No status-change time was ever kept, so an existing item that has left New gets its
 * `updated_at`, the last time anything but a comment touched it. Existing comments start
 * unmarked: who wrote them is unknown, so a closed item's later comments flag it.
 */
return new class extends Migration
{
    protected $connection = 'feedback';

    public function up(): void
    {
        Schema::table('feedback_items', function (Blueprint $table) {
            $table->timestamp('status_changed_at')->nullable()->after('last_activity_at');
        });

        Schema::table('feedback_comments', function (Blueprint $table) {
            $table->boolean('by_support_operator')->default(false)->after('body');
        });

        DB::connection('feedback')->table('feedback_items')
            ->where('status', '!=', 'new')
            ->update(['status_changed_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('feedback_comments', function (Blueprint $table) {
            $table->dropColumn('by_support_operator');
        });

        Schema::table('feedback_items', function (Blueprint $table) {
            $table->dropColumn('status_changed_at');
        });
    }
};
