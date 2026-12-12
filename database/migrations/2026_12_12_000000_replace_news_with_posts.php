<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * News Posts follow email Audiences (ADR-0040, spec #980). The org-wide `news` table, the
     * `announcements` Group capability and the News-editor role are retired; a Post goes to All
     * Members or one Group's Whole Group. No data is carried over: News held only demo seed rows.
     *
     * `title` / `body` are as-authored content, never translated (ADR-0004); the body is HTML
     * sanitised the same way a Broadcast body is.
     */
    public function up(): void
    {
        Schema::dropIfExists('news');

        DB::table('group_member_role')->where('role', 'news_editor')->delete();

        Schema::table('groups', function (Blueprint $table) {
            $table->dropColumn('has_announcements');
        });

        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('author_id')->constrained('members')->cascadeOnDelete();
            // `all_members` or `group` (App\Enums\PostAudience). `group_id` is set only for a
            // Group Post.
            $table->string('audience', 20);
            $table->foreignId('group_id')->nullable()->constrained('groups')->cascadeOnDelete();
            $table->string('title');
            $table->text('body');
            // Stored now; the Pinned Post rules land in a later ticket (#985).
            $table->boolean('pinned')->default(false);
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();

            $table->index(['audience', 'group_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations. The Posts are dropped; the old feed comes back empty.
     */
    public function down(): void
    {
        Schema::dropIfExists('posts');

        Schema::table('groups', function (Blueprint $table) {
            $table->boolean('has_announcements')->default(false)->after('has_vetting');
        });

        Schema::create('news', function (Blueprint $table) {
            $table->id();
            $table->foreignId('posting_group_id')->constrained('groups')->cascadeOnDelete();
            $table->string('title');
            $table->text('body');
            $table->timestamps();
        });
    }
};
