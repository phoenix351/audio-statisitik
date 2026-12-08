<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Indicator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Create initial dummy data for testing
        $this->indicator = Indicator::create([
            'name' => 'Inflasi',
            'slug' => 'inflasi',
            'description' => 'Data inflasi',
            'icon' => 'trending-up',
            'is_active' => true,
        ]);

        $user = User::factory()->create();

        $this->document = Document::create([
            'title' => 'Laporan Inflasi Juni 2026',
            'slug' => 'laporan-inflasi-juni-2026',
            'type' => 'publication',
            'year' => 2026,
            'indicator_id' => $this->indicator->id,
            'description' => 'Laporan lengkap inflasi',
            'file_name' => 'inflasi.pdf',
            'file_mime_type' => 'application/pdf',
            'file_path' => 'files/inflasi.pdf',
            'mp3_path' => 'audio/inflasi.mp3',
            'audio_duration' => 120,
            'status' => 'completed',
            'is_active' => true,
            'created_by' => $user->id,
        ]);
    }

    public function test_get_indicators(): void
    {
        $response = $this->getJson('/api/indicators');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'name',
                        'slug',
                        'description',
                        'icon',
                        'is_active',
                        'active_documents_count',
                        'created_at',
                        'updated_at',
                    ]
                ]
            ]);
    }

    public function test_get_documents(): void
    {
        $response = $this->getJson('/api/documents');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'uuid',
                        'title',
                        'slug',
                        'type',
                        'year',
                        'description',
                        'file_name',
                        'file_mime_type',
                        'file_size',
                        'file_size_formatted',
                        'file_url',
                        'cover_url',
                        'mp3_url',
                        'audio_duration',
                        'audio_duration_formatted',
                        'status',
                        'download_count',
                        'play_count',
                        'is_active',
                        'created_at',
                        'updated_at',
                    ]
                ],
                'links',
                'meta',
            ]);
    }

    public function test_get_document_detail(): void
    {
        $response = $this->getJson("/api/documents/{$this->document->uuid}");

        $response->assertStatus(200)
            ->assertJsonPath('data.uuid', $this->document->uuid)
            ->assertJsonPath('data.title', $this->document->title);
    }

    public function test_voice_search(): void
    {
        $response = $this->postJson('/api/search/voice', [
            'query' => 'cari dokumen inflasi tahun 2026',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'parsed' => [
                    'type',
                    'year',
                    'indicator_id',
                    'search_text',
                ],
                'documents' => [
                    'data',
                    'links',
                    'meta',
                ],
            ])
            ->assertJsonPath('success', true)
            ->assertJsonPath('parsed.year', '2026')
            ->assertJsonPath('parsed.indicator_id', $this->indicator->id);
    }

    public function test_increment_play(): void
    {
        $this->assertEquals(0, $this->document->play_count);

        $response = $this->postJson("/api/documents/{$this->document->uuid}/play");

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('play_count', 1);

        $this->document->refresh();
        $this->assertEquals(1, $this->document->play_count);
    }

    public function test_increment_download(): void
    {
        $this->assertEquals(0, $this->document->download_count);

        $response = $this->postJson("/api/documents/{$this->document->uuid}/download");

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('download_count', 1);

        $this->document->refresh();
        $this->assertEquals(1, $this->document->download_count);
    }
}
