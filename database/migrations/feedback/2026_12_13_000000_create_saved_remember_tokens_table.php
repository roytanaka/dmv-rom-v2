<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each Member's remember_token, saved by email across a staging reseed (#1022). The staging
 * deploy fills it just before `migrate:fresh --seed` and writes the tokens back right after,
 * so a "Remember me" cookie survives the deploy. It lives on the feedback connection because
 * deploys never reset that database. The email is stored trimmed and lowercased.
 */
return new class extends Migration
{
    protected $connection = 'feedback';

    public function up(): void
    {
        Schema::create('saved_remember_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('email', 254)->unique();
            $table->string('remember_token', 100);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_remember_tokens');
    }
};
