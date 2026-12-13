<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Feedback token audit log (#1034, ADR-0041 §11), on the feedback connection so it
 * survives staging reseeds. One row per comment or status change made through a token:
 * a comment row carries the comment id, a status row the old and new status.
 *
 * No foreign keys: the token and its owner live in the main database, so their id and names
 * are plain values (ADR-0029 §2), and the item number and comment id stay put when the item
 * or comment is deleted. Rows are written once, never updated. It shows on no page.
 */
return new class extends Migration
{
    protected $connection = 'feedback';

    public function up(): void
    {
        Schema::create('feedback_audit_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('token_id');
            $table->string('token_name');
            $table->string('owner_name');
            $table->unsignedBigInteger('feedback_item_number');
            $table->unsignedBigInteger('feedback_comment_id')->nullable();
            $table->string('old_status', 32)->nullable();
            $table->string('new_status', 32)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index('feedback_item_number');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback_audit_entries');
    }
};
