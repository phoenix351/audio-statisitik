<?php

namespace Tests\Feature;

use App\Jobs\ProcessDocumentJob;
use App\Models\Document;
use App\Models\User;
use App\Services\BpsApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminDocumentEditTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.bps.base_url', 'https://webapi.bps.go.id/v1/api');
        Config::set('services.bps.domain', '7100');
        Config::set('services.bps.key', 'test-key');

        $this->admin = User::create([
            'name' => 'Admin Test',
            'email' => 'admin-edit@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'admin',
            'is_active' => true,
        ]);
    }

    private function createDoc(array $overrides = []): Document
    {
        return Document::create(array_merge([
            'uuid' => (string) Str::uuid(),
            'title' => 'Dokumen Awal',
            'slug' => 'brs-2025-128-' . Str::random(6),
            'type' => 'brs',
            'year' => 2025,
            'description' => 'Abstrak awal',
            'file_name' => 'download.pdf',
            'file_mime_type' => 'application/pdf',
            'file_path' => 'https://webapi.bps.go.id/download.php?f=expired-token',
            'cover_path' => 'https://webapi.bps.go.id/cover.php?f=expired-cover',
            'cover_mime_type' => 'image/jpeg',
            'status' => 'completed',
            'mp3_path' => '128/audio.mp3',
            'flac_path' => null,
            'summary' => 'Ringkasan audio eksisting',
            'extracted_text' => 'Naskah eksisting',
            'audio_duration' => 120,
            'play_count' => 15,
            'is_active' => true,
            'created_by' => $this->admin->id,
        ], $overrides));
    }

    public function test_edit_page_shows_non_reprocess_options_and_unchecked_reprocess_for_completed_document(): void
    {
        $doc = $this->createDoc();

        $response = $this->actingAs($this->admin)
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->get(route('admin.documents.edit', $doc));

        $response->assertStatus(200);
        $response->assertSee('Update Konten & Cover Saja', false);
        $response->assertSee('Update & Proses Ulang Audio', false);
        $response->assertDontSee('reprocessCb.checked = true');
        $response->assertDontSee('if (reprocessCb) reprocessCb.checked = true');
    }

    public function test_update_document_url_and_cover_url_without_reprocess_preserves_audio(): void
    {
        Queue::fake();

        $doc = $this->createDoc();

        $response = $this->actingAs($this->admin)
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->put(route('admin.documents.update', $doc), [
                'title' => 'Dokumen Diperbarui',
                'type' => 'brs',
                'year' => 2025,
                'description' => 'Abstrak baru',
                'extracted_text' => 'Naskah eksisting',
                'is_active' => '1',
                'file_path_url' => 'https://webapi.bps.go.id/download.php?f=fresh-token',
                'cover_path_url' => 'https://webapi.bps.go.id/cover.php?f=fresh-cover',
            ]);

        $response->assertRedirect(route('admin.documents.edit', $doc));

        $doc->refresh();
        $this->assertSame('Dokumen Diperbarui', $doc->title);
        $this->assertSame('https://webapi.bps.go.id/download.php?f=fresh-token', $doc->file_path);
        $this->assertSame('https://webapi.bps.go.id/cover.php?f=fresh-cover', $doc->cover_path);
        $this->assertSame('completed', $doc->status);
        $this->assertSame('128/audio.mp3', $doc->mp3_path);
        $this->assertSame('Ringkasan audio eksisting', $doc->summary);
        $this->assertSame(15, $doc->play_count);

        Queue::assertNothingPushed();
    }

    public function test_update_uploaded_pdf_and_cover_without_reprocess_preserves_audio(): void
    {
        Queue::fake();
        Storage::fake('documents');

        $doc = $this->createDoc();
        $pdfFile = UploadedFile::fake()->create('baru.pdf', 100, 'application/pdf');
        $coverFile = UploadedFile::fake()->image('cover.jpg', 300, 400);

        $response = $this->actingAs($this->admin)
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->put(route('admin.documents.update', $doc), [
                'title' => 'Dokumen Upload Manual',
                'type' => 'brs',
                'year' => 2025,
                'description' => 'Abstrak tetap',
                'extracted_text' => 'Naskah eksisting',
                'is_active' => '1',
                'document_file' => $pdfFile,
                'cover_image' => $coverFile,
            ]);

        $response->assertRedirect(route('admin.documents.edit', $doc));

        $doc->refresh();
        $this->assertSame("files/2025/{$doc->id}_document.pdf", $doc->file_path);
        $this->assertTrue(Storage::disk('documents')->exists($doc->file_path));
        $this->assertSame("covers/2025/{$doc->id}-cover.jpg", $doc->cover_path);
        $this->assertTrue(Storage::disk('documents')->exists($doc->cover_path));

        // Audio tidak dihapus dan tidak diproses ulang
        $this->assertSame('completed', $doc->status);
        $this->assertSame('128/audio.mp3', $doc->mp3_path);
        $this->assertSame('Ringkasan audio eksisting', $doc->summary);
        $this->assertSame(15, $doc->play_count);

        Queue::assertNothingPushed();
    }

    public function test_update_with_reprocess_now_checked_resets_audio_and_dispatches_job(): void
    {
        Queue::fake();

        $doc = $this->createDoc();

        $response = $this->actingAs($this->admin)
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->put(route('admin.documents.update', $doc), [
                'title' => 'Dokumen Reprocess',
                'type' => 'brs',
                'year' => 2025,
                'description' => 'Abstrak',
                'extracted_text' => 'Naskah',
                'is_active' => '1',
                'file_path_url' => 'https://webapi.bps.go.id/download.php?f=fresh-token',
                'reprocess_now' => '1',
            ]);

        $response->assertRedirect(route('admin.documents.edit', $doc));

        $doc->refresh();
        $this->assertSame('pending', $doc->status);
        $this->assertNull($doc->mp3_path);
        $this->assertNull($doc->summary);
        $this->assertSame(0, $doc->play_count);

        Queue::assertPushed(ProcessDocumentJob::class, 1);
    }

    public function test_fetch_bps_without_reprocess_refreshes_expired_urls_and_preserves_audio(): void
    {
        Queue::fake();
        Http::fake([
            'https://webapi.bps.go.id/v1/api/view/model/pressrelease/*' => Http::response([
                'status' => 'OK',
                'data-availability' => 'available',
                'data' => [
                    'title' => 'Judul Terbaru API',
                    'abstract' => '<p>Abstrak terbaru API.</p>',
                    'pdf' => 'https://webapi.bps.go.id/download.php?f=fresh-pdf',
                    'thumbnail' => 'https://webapi.bps.go.id/cover.php?f=fresh-cover',
                    'rl_date' => '2026-06-01',
                ],
            ], 200),
        ]);

        $doc = $this->createDoc([
            'slug' => 'brs-2025-128-judul-lama',
        ]);

        $response = $this->actingAs($this->admin)
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->post(route('admin.documents.fetch-bps', $doc), [
                'bps_id' => '128',
                'bps_model' => 'pressrelease',
                'reprocess' => '0',
            ]);

        $response->assertRedirect(route('admin.documents.edit', $doc));

        $doc->refresh();
        $this->assertSame('Judul Terbaru API', $doc->title);
        $this->assertSame('Abstrak terbaru API.', $doc->description);
        $this->assertSame('https://webapi.bps.go.id/download.php?f=fresh-pdf', $doc->file_path);
        $this->assertSame('https://webapi.bps.go.id/cover.php?f=fresh-cover', $doc->cover_path);
        $this->assertSame('completed', $doc->status);
        $this->assertSame('128/audio.mp3', $doc->mp3_path);
        $this->assertSame('Ringkasan audio eksisting', $doc->summary);
        $this->assertSame(15, $doc->play_count);

        Queue::assertNothingPushed();
    }

    public function test_fetch_bps_with_reprocess_resets_audio_and_dispatches_job(): void
    {
        Queue::fake();
        Http::fake([
            'https://webapi.bps.go.id/v1/api/view/model/pressrelease/*' => Http::response([
                'status' => 'OK',
                'data-availability' => 'available',
                'data' => [
                    'title' => 'Judul Terbaru API',
                    'abstract' => '<p>Abstrak terbaru API.</p>',
                    'pdf' => 'https://webapi.bps.go.id/download.php?f=fresh-pdf',
                    'thumbnail' => 'https://webapi.bps.go.id/cover.php?f=fresh-cover',
                    'rl_date' => '2026-06-01',
                ],
            ], 200),
        ]);

        $doc = $this->createDoc([
            'slug' => 'brs-2025-128-judul-lama',
        ]);

        $response = $this->actingAs($this->admin)
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->post(route('admin.documents.fetch-bps', $doc), [
                'bps_id' => '128',
                'bps_model' => 'pressrelease',
                'reprocess' => '1',
            ]);

        $response->assertRedirect(route('admin.documents.edit', $doc));

        $doc->refresh();
        $this->assertSame('pending', $doc->status);
        $this->assertNull($doc->mp3_path);
        $this->assertNull($doc->summary);
        $this->assertSame(0, $doc->play_count);

        Queue::assertPushed(ProcessDocumentJob::class, 1);
    }

    public function test_get_bps_id_supports_hex_publication_ids_without_false_positive(): void
    {
        $svc = app(BpsApiService::class);

        $pubDoc = $this->createDoc([
            'type' => 'publication',
            'slug' => 'publication-2025-a2be2c0d5b204bb2be732752-statistik-e-commerce',
        ]);
        $manualPubDoc = $this->createDoc([
            'type' => 'publication',
            'slug' => 'publication-2025-statistik-daerah-sulawesi-utara',
        ]);

        $this->assertSame('a2be2c0d5b204bb2be732752', $svc->getBpsId($pubDoc));
        $this->assertNull($svc->getBpsId($manualPubDoc));
    }

    public function test_fetch_bps_resolves_moved_id_on_http_404_and_preserves_audio(): void
    {
        Queue::fake();
        Http::fake([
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
                            'title' => 'Nilai Tukar Petani (NTP) Sulawesi Utara September 2026',
                        ],
                    ],
                ],
            ], 200),
            'https://webapi.bps.go.id/v1/api/view/model/pressrelease/lang/ind/domain/7100/id/171119/*' => Http::response([
                'status' => 'OK',
                'data-availability' => 'available',
                'data' => [
                    'title' => 'Nilai Tukar Petani (NTP) Sulawesi Utara September 2026',
                    'abstract' => '<p>Abstrak NTP terbaru.</p>',
                    'pdf' => 'https://webapi.bps.go.id/download.php?f=fresh-ntp-pdf',
                    'thumbnail' => 'https://webapi.bps.go.id/cover.php?f=fresh-ntp-cover',
                    'rl_date' => '2026-10-01',
                ],
            ], 200),
        ]);

        $doc = $this->createDoc([
            'title' => 'Nilai Tukar Petani (NTP) Sulawesi Utara September 2026',
            'slug' => 'brs-2026-1628-nilai-tukar-petani-ntp-sulawesi-utara-september-2026',
            'year' => 2026,
        ]);

        $response = $this->actingAs($this->admin)
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->post(route('admin.documents.fetch-bps', $doc), [
                'bps_id' => '1628',
                'bps_model' => 'pressrelease',
                'reprocess' => '0',
            ]);

        $response->assertRedirect(route('admin.documents.edit', $doc));
        $response->assertSessionHas('success');

        $doc->refresh();
        $this->assertSame('171119', $doc->processing_metadata['bps_id']);
        $this->assertSame('https://webapi.bps.go.id/download.php?f=fresh-ntp-pdf', $doc->file_path);
        $this->assertSame('https://webapi.bps.go.id/cover.php?f=fresh-ntp-cover', $doc->cover_path);
        $this->assertSame('completed', $doc->status);
        $this->assertSame('128/audio.mp3', $doc->mp3_path);

        Queue::assertNothingPushed();
    }
}
