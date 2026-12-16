<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('statistical_series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('indicator_id')->nullable()->constrained('indicators')->nullOnDelete();
            $table->foreignId('source_document_id')->nullable()->constrained('documents')->cascadeOnDelete();
            $table->string('topic', 64)->index();
            $table->string('metric_name', 100);
            $table->unsignedSmallInteger('period_year')->index();
            $table->unsignedTinyInteger('period_month')->nullable();
            $table->string('period_label', 64);
            $table->decimal('value', 14, 4);
            $table->string('unit', 32)->default('%');
            $table->text('drivers')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['topic', 'period_year', 'period_month'], 'idx_series_topic_period');
            $table->unique(
                ['source_document_id', 'topic', 'metric_name', 'period_year', 'period_month'],
                'uq_series_doc_metric_period'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('statistical_series');
    }
};
