<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('visitor_hash', 64)->index();
            $table->string('channel', 16)->default('web');
            $table->foreignId('active_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->string('last_topic', 64)->nullable();
            $table->unsignedSmallInteger('last_year')->nullable();
            $table->unsignedSmallInteger('turn_count')->default(0);
            $table->timestamp('last_activity_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('chat_session_id')->constrained('chat_sessions')->cascadeOnDelete();
            $table->string('role', 16); // user | assistant
            $table->string('input_mode', 16)->default('text'); // text | voice
            $table->text('message_text');
            $table->text('spoken_text')->nullable();
            $table->string('intent', 32)->nullable();
            $table->string('audio_path', 255)->nullable();
            $table->unsignedInteger('audio_duration')->nullable();
            $table->json('cited_documents')->nullable();
            $table->json('chart_series')->nullable();
            $table->json('follow_up_suggestions')->nullable();
            $table->json('tool_calls')->nullable();
            $table->timestamps();

            $table->index(['chat_session_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_sessions');
    }
};
