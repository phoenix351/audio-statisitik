<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChatSession extends Model
{
    use HasUuids;

    protected $fillable = [
        'uuid',
        'visitor_hash',
        'channel',
        'active_document_id',
        'last_topic',
        'last_year',
        'turn_count',
        'last_activity_at',
    ];

    protected function casts(): array
    {
        return [
            'last_year' => 'integer',
            'turn_count' => 'integer',
            'last_activity_at' => 'datetime',
        ];
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function activeDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'active_document_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class)->orderBy('id');
    }
}
