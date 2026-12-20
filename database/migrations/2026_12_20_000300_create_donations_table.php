<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Donations (#1212, ADR-0038 §16): gifts recorded on a membership in a Group that takes
     * donors. A date and an optional amount in dollars and cents, with authorship. No member or
     * group column of its own: the membership carries both, and deleting it deletes its Donations.
     */
    public function up(): void
    {
        Schema::create('donations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_member_id')->constrained('group_member')->cascadeOnDelete();
            $table->date('date');
            $table->decimal('amount', 10, 2)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('members')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('members')->nullOnDelete();
            $table->timestamps();

            $table->index(['group_member_id', 'date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('donations');
    }
};
