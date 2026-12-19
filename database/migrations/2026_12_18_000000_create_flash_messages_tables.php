<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Flash Messages (#1161, spec #1158, ADR-0043 §3–§5): a notice that pops up on the first page of
 * a visit until its end date, End now, or the reader hides it. Additive only (ADR-0042): the
 * Communications flag hides the screens, not these tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flash_messages', function (Blueprint $table) {
            $table->id();
            // Null only for an imported Legacy message whose author did not map (#1136).
            $table->foreignId('author_id')->nullable()->constrained('members')->nullOnDelete();
            // `all_members` or `group` (App\Enums\PostAudience), as a Post's. `group_id` is set
            // only for a Group message.
            $table->string('audience', 20);
            $table->foreignId('group_id')->nullable()->constrained('groups')->cascadeOnDelete();
            // As-authored rich text, sanitised like a Post body; images stripped.
            $table->text('body');
            // The last day it shows, on the org clock.
            $table->date('ends_on');
            // End now.
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            // The live scope filters on these; Communications sorts by the end date and the
            // pop-up filters by Audience and sorts by when a message was written.
            $table->index(['ended_at', 'ends_on']);
            $table->index('ends_on');
            $table->index('audience');
            $table->index('created_at');
        });

        // A row means the Member chose Don't show again. No read counts are kept.
        Schema::create('flash_message_hidden', function (Blueprint $table) {
            $table->id();
            $table->foreignId('flash_message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['flash_message_id', 'member_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flash_message_hidden');
        Schema::dropIfExists('flash_messages');
    }
};
