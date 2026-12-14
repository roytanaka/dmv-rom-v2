<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each Member's remember_token and password hash, saved by email across a staging reseed
 * (#1022). The staging deploy fills it just before `migrate:fresh --seed` and writes both back
 * right after, so a "Remember me" cookie survives the deploy: Laravel accepts the cookie only
 * when the token matches and the cookie's hash of the password hash matches too, and the seeders
 * hash the demo password afresh on every run. Staging demo accounts only: the commands refuse
 * in production. It lives on the feedback connection because deploys never reset that database.
 * The email is stored trimmed and lowercased.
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
            $table->string('password');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_remember_tokens');
    }
};
