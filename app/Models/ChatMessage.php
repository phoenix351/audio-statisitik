<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatMessage extends Model
{
    use HasUuids;

    protected $fillable = [
        'uuid',
        'chat_session_id',
        'role',
        'input_mode',
        'message_text',
        'spoken_text',
        'intent',
        'audio_path',
        'audio_duration',
        'cited_documents',
        'chart_series',
        'follow_up_suggestions',
        'tool_calls',
    ];

    protected function casts(): array
    {
        return [
            'audio_duration' => 'integer',
            'cited_documents' => 'array',
            'chart_series' => 'array',
            'follow_up_suggestions' => 'array',
            'tool_calls' => 'array',
        ];
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(ChatSession::class, 'chat_session_id');
    }
}
