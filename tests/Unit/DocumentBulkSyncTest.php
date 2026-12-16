<?php

namespace Tests\Unit;

use App\Http\Controllers\Admin\DocumentManagementController;
use App\Jobs\ProcessDocumentJob;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class DocumentBulkSyncTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.bps.base_url', 'https://webapi.bps.go.id/v1/api');
        Config::set('services.bps.domain', '7100');
        Config::set('services.bps.key', 'test-key');

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);
    }

    private function createDoc(array $overrides = []): Document
    {
        return Document::create(array_merge([
            'uuid' => (string) Str::uuid(),
            'title' => 'Judul Awal',
            'slug' => 'brs-2025-1234-' . Str::random(6),
            'type' => 'brs',
            'year' => 2025,
            'description' => 'Deskripsi awal',
            'file_name' => 'doc.pdf',
            'file_mime_type' => 'application/pdf',
            'file_path' => 'files/2025/doc.pdf',
            'status' => 'completed',
            'mp3_path' => '1/audio.mp3',
            'summary' => 'Ringkasan lama',
            'extracted_text' => 'Naskah lama',
            'audio_duration' => 95,
            'is_active' => true,
            'created_by' => $this->admin->id,
        ], $overrides));
    }

    public function test_bulk_sync_api_updates_content_and_cover_without_resetting_audio_or_local_file(): void
    {
        Storage::fake('documents');
        Storage::disk('documents')->put('files/2025/local.pdf', '%PDF-1.4 fake');

        Http::fake([
            'https://webapi.bps.go.id/v1/api/view/model/pressrelease/*' => Http::response([
                'status' => 'OK',
                'data-availability' => 'available',
                'data' => [
                    'title' => 'Judul Terupdate API',
                    'abstract' => '<p>Abstrak baru dari API.</p>',
                    'pdf' => 'https://webapi.bps.go.id/file/baru.pdf',
                    'thumbnail' => 'https://webapi.bps.go.id/file/cover-baru.jpg',
                    'rl_date' => '2026-04-10',
                ],
            ], 200),
        ]);

        $doc = $this->createDoc([
            'slug' => 'brs-2025-1234-judul-awal',
            'file_path' => 'files/2025/local.pdf',
            'cover_path' => null,
        ]);

        $response = $this->actingAs($this->admin)->postJson(route('admin.documents.bulk-sync-api'), [
            'document_ids' => [$doc->id],
            'only_broken_covers' => false,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('summary.updated', 1)
            ->assertJsonPath('summary.failed', 0);

        $doc->refresh();
        $this->assertSame('Judul Terupdate API', $doc->title);
        $this->assertSame('Abstrak baru dari API.', $doc->description);
        $this->assertSame('https://webapi.bps.go.id/file/cover-baru.jpg', $doc->cover_path);
        // Audio & local PDF tetap terjaga
        $this->assertSame('completed', $doc->status);
        $this->assertSame('1/audio.mp3', $doc->mp3_path);
        $this->assertSame('Ringkasan lama', $doc->summary);
        $this->assertSame('Naskah lama', $doc->extracted_text);
        $this->assertSame('files/2025/local.pdf', $doc->file_path);
    }

    public function test_bulk_sync_api_with_only_broken_covers_skips_healthy_covers(): void
    {
        Storage::fake('documents');
        Storage::disk('documents')->put('covers/2025/healthy.jpg', 'img-bytes');

        Http::fake([
            'https://webapi.bps.go.id/file/broken-cover.jpg' => Http::response('Not Found', 404),
            'https://webapi.bps.go.id/v1/api/view/*' => Http::response([
                'status' => 'OK',
                'data-availability' => 'available',
                'data' => [
                    'title' => 'Judul Cover Diperbaiki',
                    'abstract' => 'Abstrak baru',
                    'pdf' => 'https://webapi.bps.go.id/file/doc.pdf',
                    'thumbnail' => 'https://webapi.bps.go.id/file/fixed-cover.jpg',
                    'rl_date' => '2026-01-15',
                ],
            ], 200),
        ]);

        $healthyDoc = $this->createDoc([
            'slug' => 'brs-2025-1111-healthy',
            'cover_path' => 'covers/2025/healthy.jpg',
        ]);
        $brokenDoc = $this->createDoc([
            'slug' => 'brs-2025-2222-broken',
            'cover_path' => 'https://webapi.bps.go.id/file/broken-cover.jpg',
        ]);
        $manualDoc = $this->createDoc([
            'slug' => 'upload-manual-tanpa-bps',
            'cover_path' => null,
        ]);

        $response = $this->actingAs($this->admin)->postJson(route('admin.documents.bulk-sync-api'), [
            'document_ids' => [$healthyDoc->id, $brokenDoc->id, $manualDoc->id],
            'only_broken_covers' => true,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('summary.updated', 1)
            ->assertJsonPath('summary.skipped', 2);

        $healthyDoc->refresh();
        $brokenDoc->refresh();
        $this->assertSame('covers/2025/healthy.jpg', $healthyDoc->cover_path);
        $this->assertSame('https://webapi.bps.go.id/file/fixed-cover.jpg', $brokenDoc->cover_path);
    }

    public function test_bulk_reprocess_rejects_non_manual_and_more_than_10_documents(): void
    {
        $docs = [];
        for ($i = 0; $i < 11; $i++) {
            $docs[] = $this->createDoc(['slug' => 'brs-2025-' . (3000 + $i) . '-doc'])->id;
        }

        // Ditolak jika selection_mode bukan manual
        $resMode = $this->actingAs($this->admin)->postJson(route('admin.documents.bulk-reprocess'), [
            'selection_mode' => 'select_all',
            'document_ids' => [$docs[0]],
        ]);
        $resMode->assertStatus(422);

        // Ditolak jika lebih dari 10 dokumen
        $resMax = $this->actingAs($this->admin)->postJson(route('admin.documents.bulk-reprocess'), [
            'selection_mode' => 'manual',
            'document_ids' => $docs,
        ]);
        $resMax->assertStatus(422);
    }

    public function test_bulk_reprocess_manual_queues_selected_and_skips_active_processing(): void
    {
        Queue::fake();
        Http::fake([
            'https://webapi.bps.go.id/v1/api/view/*' => Http::response([
                'status' => 'OK',
                'data-availability' => 'available',
                'data' => [
                    'title' => 'Judul Reprocess Baru',
                    'abstract' => 'Abstrak',
                    'pdf' => 'https://webapi.bps.go.id/file/reprocess.pdf',
                    'thumbnail' => 'https://webapi.bps.go.id/file/reprocess.jpg',
                    'rl_date' => '2026-03-01',
                ],
            ], 200),
        ]);

        $readyDoc = $this->createDoc([
            'slug' => 'brs-2025-4001-ready',
            'status' => 'completed',
        ]);
        $busyDoc = $this->createDoc([
            'slug' => 'brs-2025-4002-busy',
            'status' => 'processing',
            'processing_started_at' => now()->subMinutes(2),
        ]);

        $response = $this->actingAs($this->admin)->postJson(route('admin.documents.bulk-reprocess'), [
            'selection_mode' => 'manual',
            'document_ids' => [$readyDoc->id, $busyDoc->id],
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('summary.queued', 1)
            ->assertJsonPath('summary.skipped', 1);

        $readyDoc->refresh();
        $this->assertSame('pending', $readyDoc->status);
        $this->assertNull($readyDoc->mp3_path);
        $this->assertNull($readyDoc->summary);
        Queue::assertPushed(ProcessDocumentJob::class, 1);
    }

    public function test_save_final_results_cleans_up_bps_pdf_when_enabled(): void
    {
        Storage::fake('documents');
        Config::set('audio_pipeline.cleanup_bps_pdf_after_audio', true);

        Storage::disk('documents')->put('files/2025/temp.pdf', '%PDF-1.4 temp');

        $doc = $this->createDoc([
            'slug' => 'brs-2025-5001-cleanup',
            'file_path' => 'files/2025/temp.pdf',
            'processing_metadata' => [
                'bps_id' => '5001',
                'source_pdf_url' => 'https://webapi.bps.go.id/file/source.pdf',
            ],
        ]);

        $job = new ProcessDocumentJob($doc);
        $method = new \ReflectionMethod(ProcessDocumentJob::class, 'saveFinalResults');
        $method->setAccessible(true);
        $method->invoke($job, $doc, [
            'word_count' => 250,
            'key_points' => ['Poin 1'],
            'meta' => ['source_mode' => 'pdf_full'],
        ], [
            'path' => "{$doc->id}/audio.mp3",
            'duration' => 60,
            'bytes' => 1024,
            'voice' => 'Kore',
        ], microtime(true));

        $doc->refresh();
        $this->assertFalse(Storage::disk('documents')->exists('files/2025/temp.pdf'));
        $this->assertSame('https://webapi.bps.go.id/file/source.pdf', $doc->file_path);
        $this->assertSame('completed', $doc->status);
    }

    public function test_ensure_local_file_refreshes_expired_bps_url_on_http_400(): void
    {
        Storage::fake('documents');

        Http::fake([
            'https://webapi.bps.go.id/download.php?f=old-token' => Http::response('Bad Request', 400),
            'https://webapi.bps.go.id/v1/api/view/model/pressrelease/*' => Http::response([
                'status' => 'OK',
                'data-availability' => 'available',
                'data' => [
                    'title' => 'Judul Fresh',
                    'pdf' => 'https://webapi.bps.go.id/download.php?f=fresh-token',
                ],
            ], 200),
            'https://webapi.bps.go.id/download.php?f=fresh-token' => Http::response('%PDF-1.4 valid content', 200),
        ]);

        $doc = $this->createDoc([
            'slug' => 'brs-2026-169180-uji-refresh',
            'file_path' => 'https://webapi.bps.go.id/download.php?f=old-token',
            'status' => 'pending',
            'mp3_path' => null,
        ]);

        $job = new ProcessDocumentJob($doc);
        $method = new \ReflectionMethod(ProcessDocumentJob::class, 'ensureLocalFile');
        $method->setAccessible(true);
        $absPath = $method->invoke($job, $doc);

        $this->assertFileExists($absPath);
        $doc->refresh();
        $this->assertSame('files/2025/' . $doc->id . '_document.pdf', $doc->file_path);
        $this->assertSame('https://webapi.bps.go.id/download.php?f=fresh-token', $doc->processing_metadata['bps_pdf_url']);
    }

    public function test_reprocess_removes_unreserved_duplicate_jobs_for_same_document(): void
    {
        Queue::fake();
        Config::set('queue.default', 'database');
        Http::fake([
            'https://webapi.bps.go.id/v1/api/view/*' => Http::response([
                'status' => 'OK',
                'data-availability' => 'available',
                'data' => [
                    'title' => 'Judul Reprocess',
                    'pdf' => 'https://webapi.bps.go.id/file/fresh.pdf',
                ],
            ], 200),
        ]);

        $doc = $this->createDoc(['slug' => 'brs-2026-7777-dup', 'status' => 'pending']);
        $otherDoc = $this->createDoc(['slug' => 'brs-2026-8888-other', 'status' => 'pending']);

        \Illuminate\Support\Facades\DB::table('jobs')->insert([
            [
                'queue' => 'default',
                'payload' => json_encode(['data' => ['commandName' => ProcessDocumentJob::class, 'command' => 'O:27:"App\\Jobs\\ProcessDocumentJob":1:{s:13:"' . "\0*\0" . 'documentId";i:' . $doc->id . ';}']]),
                'attempts' => 1,
                'reserved_at' => null,
                'available_at' => time(),
                'created_at' => time(),
            ],
            [
                'queue' => 'default',
                'payload' => json_encode(['data' => ['commandName' => ProcessDocumentJob::class, 'command' => 'O:27:"App\\Jobs\\ProcessDocumentJob":1:{s:13:"' . "\0*\0" . 'documentId";i:' . $otherDoc->id . ';}']]),
                'attempts' => 1,
                'reserved_at' => null,
                'available_at' => time(),
                'created_at' => time(),
            ],
        ]);

        $this->actingAs($this->admin)->post(route('admin.documents.reprocess', $doc));

        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('jobs')->count());
        $remaining = \Illuminate\Support\Facades\DB::table('jobs')->first();
        $this->assertStringContainsString('documentId\";i:' . $otherDoc->id . ';', $remaining->payload);
        Queue::assertPushed(ProcessDocumentJob::class, 1);
    }

    public function test_bulk_sync_api_resolves_moved_bps_id_on_404_for_broken_cover(): void
    {
        Http::fake([
            'https://webapi.bps.go.id/cover/expired.jpg' => Http::response('Bad Request', 400),
            'https://webapi.bps.go.id/v1/api/view/model/pressrelease/lang/ind/domain/7100/id/1628/*' => Http::response([
                'status' => 'error',
                'data-availability' => 'unavailable',
                'data' => null,
            ], 404),
            'https://webapi.bps.go.id/v1/api/list/model/pressrelease/*' => Http::response([
                'status' => 'OK',
                'data-availability' => 'available',
                'data' => [
                    ['page' => 1, 'pages' => 1, 'count' => 1, 'total' => 1],
                    [
                        [
                            'brs_id' => 171119,
                            'title' => 'Nilai Tukar Petani Sulawesi Utara',
                        ],
                    ],
                ],
            ], 200),
            'https://webapi.bps.go.id/v1/api/view/model/pressrelease/lang/ind/domain/7100/id/171119/*' => Http::response([
                'status' => 'OK',
                'data-availability' => 'available',
                'data' => [
                    'title' => 'Nilai Tukar Petani Sulawesi Utara',
                    'abstract' => '<p>Abstrak NTP baru.</p>',
                    'pdf' => 'https://webapi.bps.go.id/file/fresh-ntp.pdf',
                    'thumbnail' => 'https://webapi.bps.go.id/cover/fresh-ntp.jpg',
                    'rl_date' => '2026-10-01',
                ],
            ], 200),
        ]);

        $doc = $this->createDoc([
            'title' => 'Nilai Tukar Petani Sulawesi Utara',
            'slug' => 'brs-2026-1628-nilai-tukar-petani-sulawesi-utara',
            'year' => 2026,
            'cover_path' => 'https://webapi.bps.go.id/cover/expired.jpg',
        ]);

        $response = $this->actingAs($this->admin)->postJson(route('admin.documents.bulk-sync-api'), [
            'document_ids' => [$doc->id],
            'only_broken_covers' => true,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('summary.updated', 1)
            ->assertJsonPath('summary.failed', 0);

        $doc->refresh();
        $this->assertSame('171119', $doc->processing_metadata['bps_id']);
        $this->assertSame('https://webapi.bps.go.id/cover/fresh-ntp.jpg', $doc->cover_path);
        $this->assertSame('1/audio.mp3', $doc->mp3_path);
        $this->assertSame('completed', $doc->status);
    }

    public function test_bulk_sync_api_falls_back_to_single_word_or_year_index_when_full_keyword_returns_empty(): void
    {
        Http::fake([
            'https://webapi.bps.go.id/cover/expired-1630.jpg' => Http::response('Bad Request', 400),
            'https://webapi.bps.go.id/v1/api/view/model/pressrelease/lang/ind/domain/7100/id/1630/*' => Http::response([
                'status' => 'error',
                'data-availability' => 'unavailable',
                'data' => null,
            ], 404),
            'https://webapi.bps.go.id/v1/api/list/model/pressrelease/lang/ind/domain/7100/year/2026/keyword/Ekspor%20Agustus*' => Http::response([
                'status' => 'OK',
                'data-availability' => 'available',
                'data' => [
                    ['page' => 1, 'pages' => 0, 'count' => 0, 'total' => 0],
                    [],
                ],
            ], 200),
            'https://webapi.bps.go.id/v1/api/list/model/pressrelease/lang/ind/domain/7100/year/2026/keyword/Ekspor/*' => Http::response([
                'status' => 'OK',
                'data-availability' => 'available',
                'data' => [
                    ['page' => 1, 'pages' => 1, 'count' => 2, 'total' => 2],
                    [
                        [
                            'brs_id' => 174302,
                            'title' => 'Ekspor September 2026 mencapai US$ 119,91 juta sementara Impor September 2026 mencapai US$ 35,84 juta.',
                        ],
                        [
                            'brs_id' => 174268,
                            'title' => 'Ekspor Agustus 2026 mencapai US$ 110,69 juta, sementara Impor Agustus 2026 mencapai US$ 14,19 juta.',
                        ],
                    ],
                ],
            ], 200),
            'https://webapi.bps.go.id/v1/api/view/model/pressrelease/lang/ind/domain/7100/id/174268/*' => Http::response([
                'status' => 'OK',
                'data-availability' => 'available',
                'data' => [
                    'title' => 'Ekspor Agustus 2026 mencapai US$ 110,69 juta, sementara Impor Agustus 2026 mencapai US$ 14,19 juta.',
                    'abstract' => '<p>Abstrak Ekspor Agustus 2026.</p>',
                    'pdf' => 'https://webapi.bps.go.id/file/fresh-174268.pdf',
                    'thumbnail' => 'https://webapi.bps.go.id/cover/fresh-174268.jpg',
                    'rl_date' => '2026-10-01',
                ],
            ], 200),
        ]);

        $doc = $this->createDoc([
            'title' => 'Ekspor Agustus 2026 mencapai US$ 110,69 juta, sementara Impor Agustus 2026 mencapai US$ 14,19 juta.',
            'slug' => 'brs-2026-1630-ekspor-agustus-2026',
            'year' => 2026,
            'cover_path' => 'https://webapi.bps.go.id/cover/expired-1630.jpg',
        ]);

        $response = $this->actingAs($this->admin)->postJson(route('admin.documents.bulk-sync-api'), [
            'document_ids' => [$doc->id],
            'only_broken_covers' => true,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('summary.updated', 1)
            ->assertJsonPath('summary.failed', 0);

        $doc->refresh();
        $this->assertSame('174268', $doc->processing_metadata['bps_id']);
        $this->assertSame('https://webapi.bps.go.id/cover/fresh-174268.jpg', $doc->cover_path);
        $this->assertSame('1/audio.mp3', $doc->mp3_path);
    }
}
