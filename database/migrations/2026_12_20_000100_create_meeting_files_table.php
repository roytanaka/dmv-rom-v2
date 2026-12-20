<?php

use App\Support\DocumentStorage;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A meeting's files (#1195, ADR-0044 §4): its agenda, its minutes and any number of named
     * reports. At most one agenda and one minutes per meeting, held in the write path. An upload
     * keeps the columns {@see DocumentStorage::store()} returns; `url` is set only
     * for a report the Legacy import found as a web address. Deleted with the meeting (the
     * stored files are deleted by the app).
     */
    public function up(): void
    {
        Schema::create('meeting_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->string('kind', 16);
            $table->string('name')->nullable();
            $table->string('url', 2048)->nullable();
            $table->string('original_filename', 200)->nullable();
            $table->string('storage_path')->nullable();
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->foreignId('uploaded_by_id')->nullable()->constrained('members')->nullOnDelete();
            $table->timestamps();

            $table->index(['meeting_id', 'kind']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('meeting_files');
    }
};
