<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Takes donors (#1206, ADR-0038 §16): marks a Friends Group, which gets Add donor and
     * Donations. Off for every Group; the legacy import turns it on for the seven Friends Groups.
     */
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->boolean('takes_donors')->default(false)->after('has_objects');
        });
    }

    public function down(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->dropColumn('takes_donors');
        });
    }
};
