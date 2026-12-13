<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A person's Position in a Group, in the Group's own words (#1004), for example the committee a
 * council member represents. Free text, shown on the Members tab beside roles. It grants nothing:
 * no authorization check reads it. Null when the Group records none.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('group_member', function (Blueprint $table) {
            $table->string('position', 100)->nullable()->after('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('group_member', function (Blueprint $table) {
            $table->dropColumn('position');
        });
    }
};
