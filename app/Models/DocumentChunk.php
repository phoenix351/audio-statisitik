<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentChunk extends Model
{
    protected $fillable = [
        'document_id',
        'chunk_index',
        'page_start',
        'page_end',
        'section_title',
        'content',
        'keywords',
        'structured_data',
    ];

    protected function casts(): array
    {
        return [
            'chunk_index' => 'integer',
            'page_start' => 'integer',
            'page_end' => 'integer',
            'structured_data' => 'array',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
