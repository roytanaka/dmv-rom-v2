<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Object status and comment (#1058, ADR-0039 §3a). The `active` flag becomes a three-way
     * `status`: an active Object is Available, a retired one Archived (nothing retired reappears).
     * The optional `comment` is officer-authored content, as-authored (ADR-0004). Objects are
     * always listed A to Z now, so the authored `sort_order` goes.
     */
    public function up(): void
    {
        Schema::table('objects', function (Blueprint $table) {
            $table->string('status')->default('available')->after('name');
            $table->string('comment')->nullable()->after('status');
        });

        DB::table('objects')->where('active', false)->update(['status' => 'archived']);

        Schema::table('objects', function (Blueprint $table) {
            $table->dropColumn(['active', 'sort_order']);
        });
    }

    /**
     * Restore the flag and the order column: Available and Unavailable are active, Archived is not.
     */
    public function down(): void
    {
        Schema::table('objects', function (Blueprint $table) {
            $table->boolean('active')->default(true)->after('name');
            $table->unsignedInteger('sort_order')->default(0)->after('active');
        });

        DB::table('objects')->where('status', 'archived')->update(['active' => false]);

        Schema::table('objects', function (Blueprint $table) {
            $table->dropColumn(['status', 'comment']);
        });
    }
};
