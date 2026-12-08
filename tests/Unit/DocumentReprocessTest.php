<?php

namespace Tests\Unit;

use App\Http\Controllers\Admin\DocumentManagementController;
use App\Jobs\ProcessDocumentJob;
use App\Models\Document;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DocumentReprocessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.bps.base_url', 'https://webapi.bps.go.id/v1/api');
        Config::set('services.bps.domain', '7100');
        Config::set('services.bps.key', 'test-key');
    }

    private function makeDocument(array $attributes, bool $expectSave = true): Document
    {
        $doc = new class extends Document {
            public bool $savedCalled = false;
            public bool $allowSave = true;
            public function save(array $options = []): bool
            {
                if (!$this->allowSave) {
                    throw new \RuntimeException('save() should not be called');
                }
                $this->savedCalled = true;
                return true;
            }
        };
        $doc->allowSave = $expectSave;

        foreach ($attributes as $key => $value) {
            $doc->{$key} = $value;
        }

        return $doc;
    }

    public function test_reprocess_syncs_document_from_bps_api_and_dispatches_job(): void
    {
        Queue::fake();
        Http::fake([
            'https://webapi.bps.go.id/v1/api/view/model/pressrelease/*' => Http::response([
                'status' => 'OK',
                'data-availability' => 'available',
                'data' => [
                    'title' => 'Judul Baru Dari API',
                    'abstract' => '<p>Ringkasan baru dari API BPS.</p>',
                    'pdf' => 'https://webapi.bps.go.id/file/new-doc.pdf',
                    'thumbnail' => 'https://webapi.bps.go.id/file/new-cover.jpg',
                    'rl_date' => '2026-05-01',
                ],
            ], 200),
        ]);

        $document = $this->makeDocument([
            'id' => 42,
            'slug' => 'brs-2025-1234-judul-lama',
            'type' => 'brs',
            'title' => 'Judul Lama',
            'year' => 2025,
            'status' => 'failed',
            'mp3_path' => '42/audio.mp3',
            'summary' => 'Ringkasan lama',
            'extracted_text' => 'Teks lama',
            'processing_metadata' => ['error' => 'Old error'],
        ]);

        $controller = new DocumentManagementController();
        $response = $controller->reprocess($document);

        $this->assertTrue($document->savedCalled);
        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('Judul Baru Dari API', $document->title);
        $this->assertSame('Ringkasan baru dari API BPS.', $document->description);
        $this->assertSame(2026, $document->year);
        $this->assertSame('https://webapi.bps.go.id/file/new-doc.pdf', $document->file_path);
        $this->assertSame('https://webapi.bps.go.id/file/new-cover.jpg', $document->cover_path);
        $this->assertSame('pending', $document->status);
        $this->assertNull($document->mp3_path);
        $this->assertNull($document->summary);
        $this->assertNull($document->extracted_text);
        $this->assertSame('1234', $document->processing_metadata['bps_id']);
        $this->assertSame('pressrelease', $document->processing_metadata['bps_model']);
        $this->assertArrayNotHasKey('error', $document->processing_metadata);

        Queue::assertPushed(ProcessDocumentJob::class);
    }

    public function test_reprocess_without_bps_id_skips_api_and_dispatches_job(): void
    {
        Queue::fake();
        Http::fake();

        $document = $this->makeDocument([
            'id' => 99,
            'slug' => 'manual-upload-dokumen',
            'type' => 'publication',
            'title' => 'Dokumen Manual',
            'status' => 'failed',
            'mp3_path' => '99/audio.mp3',
            'processing_metadata' => ['error' => 'TTS failed'],
        ]);

        $controller = new DocumentManagementController();
        $response = $controller->reprocess($document);

        $this->assertTrue($document->savedCalled);
        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('pending', $document->status);
        $this->assertNull($document->mp3_path);
        $this->assertNull($document->processing_metadata);

        Http::assertNothingSent();
        Queue::assertPushed(ProcessDocumentJob::class);
    }

    public function test_reprocess_returns_error_when_bps_api_fails(): void
    {
        Queue::fake();
        Http::fake([
            'https://webapi.bps.go.id/v1/api/view/*' => Http::response(['status' => 'Error'], 500),
        ]);

        $document = $this->makeDocument([
            'id' => 77,
            'slug' => 'publication-2025-5678-judul',
            'type' => 'publication',
            'status' => 'failed',
        ], expectSave: false);

        $controller = new DocumentManagementController();
        $response = $controller->reprocess($document);

        $this->assertFalse($document->savedCalled);
        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertNotNull(session('error'));
        Queue::assertNothingPushed();
    }
}
