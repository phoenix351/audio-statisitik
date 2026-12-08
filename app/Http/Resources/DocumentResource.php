<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DocumentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'title' => $this->title,
            'slug' => $this->slug,
            'type' => $this->type,
            'year' => (int) $this->year,
            'description' => $this->description,
            'file_name' => $this->file_name,
            'file_mime_type' => $this->file_mime_type,
            'file_size' => (int) $this->file_size,
            'file_size_formatted' => $this->getFileSizeFormatted(),
            'file_url' => $this->file_url,
            'cover_url' => $this->cover_url,
            'mp3_url' => $this->mp3_url,
            'audio_duration' => (int) $this->audio_duration,
            'audio_duration_formatted' => $this->getAudioDurationFormatted(),
            'status' => $this->status,
            'download_count' => (int) $this->download_count,
            'play_count' => (int) $this->play_count,
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'indicator' => new IndicatorResource($this->whenLoaded('indicator')),
        ];
    }
}
