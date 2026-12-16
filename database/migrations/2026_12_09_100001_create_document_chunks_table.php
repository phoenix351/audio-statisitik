<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
            $table->unsignedInteger('chunk_index')->default(0);
            $table->unsignedInteger('page_start')->nullable();
            $table->unsignedInteger('page_end')->nullable();
            $table->string('section_title')->nullable();
            $table->longText('content');
            $table->text('keywords')->nullable();
            $table->json('structured_data')->nullable();
            $table->timestamps();

            $table->index(['document_id', 'chunk_index']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE document_chunks ADD FULLTEXT idx_doc_chunks_search (section_title, content, keywords)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('document_chunks');
    }
};
