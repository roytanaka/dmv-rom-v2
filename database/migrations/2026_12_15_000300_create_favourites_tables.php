<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Favourites (#1062, ADR-0039 §8): one Member's "why I like it" note on one Object, ported from
     * legacy GI's `giFavourite`, and its likes from `giFavouriteLikes`. Group-scoped through the
     * Object. One Favourite per Member per Object, one like per Member per Favourite. Objects are
     * never deleted, so the cascades only fire when a Member is removed.
     */
    public function up(): void
    {
        Schema::create('favourites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('object_id')->constrained('objects')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->string('why', 255);
            $table->timestamps();

            $table->unique(['member_id', 'object_id']);
        });

        Schema::create('favourite_likes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('favourite_id')->constrained('favourites')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['member_id', 'favourite_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('favourite_likes');
        Schema::dropIfExists('favourites');
    }
};
