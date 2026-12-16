<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An Object's information package (#1060, ADR-0039 §5): the Folder of the Group's Document
     * library that holds its notes. Optional, and cleared when the Folder is deleted.
     */
    public function up(): void
    {
        Schema::table('objects', function (Blueprint $table) {
            $table->foreignId('folder_id')->nullable()->after('comment')->constrained('document_folders')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('objects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('folder_id');
        });
    }
};
