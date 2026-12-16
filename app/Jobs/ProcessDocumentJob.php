<?php

namespace App\Jobs;

use App\Exceptions\DocumentPipelineException;
use App\Models\Document;
use App\Services\BpsApiService;
use App\Services\GeminiDocumentService;
use App\Services\TextToSpeechService;
use App\Support\LogsDocumentConversion;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Pipeline baru (multimodal):
 *   file dokumen -> Gemini 2.5 Flash (naskah lisan JSON) -> Gemini TTS single-shot -> audio.mp3
 *
 * Aturan penting:
 *  - Guard idempotensi TIDAK melempar dan TIDAK mengubah status dokumen.
 *  - Exception TIDAK ditelan: retry/backoff Laravel harus jalan untuk error yang retryable.
 *  - $timeout (300) harus < queue.retry_after (400) agar job tidak dijalankan ganda.
 */
class ProcessDocumentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, LogsDocumentConversion;

    protected $documentId;
    protected $tags = [];
    public $timeout = 300;
    public $tries = 3;
    public $backoff = [60, 300, 900];

    public function __construct(Document $document)
    {
        // Simpan ID saja, bukan seluruh model
        $this->documentId = $document->id;
        $this->tags = ['document-processing', "document-{$document->id}"];
    }

    public function handle(GeminiDocumentService $gemini, TextToSpeechService $tts): void
    {
        $t0       = microtime(true);
        $document = Document::find($this->documentId);

        if (!$document) {
            $this->logConversion(
                status: 'error',
                stage: 'document_not_found',
                message: 'Dokumen tidak ditemukan di database, job dihentikan.',
                meta: ['document_id' => $this->documentId],
            );
            $this->cleanupAndDelete();
            return;
        }

        // Guard idempotensi: tidak melempar, tidak menyentuh status
        if ($reason = $this->shouldSkip($document)) {
            $this->logConversion(
                status: 'info',
                stage: 'skipped',
                message: $reason,
                meta: ['document_id' => $document->id],
            );
            return;
        }

        $progressKey = "document_progress_{$document->id}";

        try {
            // [0%] tandai processing
            $this->updateProgress($progressKey, 0, 'Memulai proses...', 'initializing');
            $bpsMetadata = array_intersect_key(
                $document->processing_metadata ?? [],
                array_flip(['bps_id', 'bps_model', 'last_api_sync_at'])
            );

            $document->update([
                'status'                  => 'processing',
                'processing_started_at'   => now(),
                'processing_completed_at' => null,
                'processing_metadata'     => array_merge($bpsMetadata, [
                    'started_at'   => now(),
                    'attempt'      => $this->attempts(),
                    'max_attempts' => $this->tries,
                    'process_id'   => getmypid(),
                    'queue_name'   => $this->queue ?? 'default',
                    'pipeline'     => 'gemini_multimodal_v1',
                ]),
            ]);

            // [10%] pastikan berkas ada di disk lokal
            $this->updateProgress($progressKey, 10, 'Menyiapkan berkas dokumen...', 'preparing_file');
            $absPath = $this->ensureLocalFile($document);

            // [25%] Gemini membaca dokumen -> naskah lisan
            $this->updateProgress($progressKey, 25, 'Membaca dokumen dengan Gemini...', 'gemini_reading');
            $result = $gemini->generateAudioScript($document, $absPath);

            // [60%] checkpoint teks: bila TTS gagal, naskah tidak hilang
            $document->update([
                'extracted_text' => $result['script'],
                'summary'        => $result['summary'],
            ]);
            $this->updateProgress($progressKey, 60, 'Naskah audio siap.', 'script_ready', 'info', [
                'source_mode' => $result['meta']['source_mode'] ?? null,
                'word_count'  => $result['word_count'],
            ]);

            // [65%] TTS single-shot
            $this->updateProgress($progressKey, 65, 'Mengonversi naskah menjadi suara...', 'tts_single');
            $audio = $tts->generateSingleAudio($result['script'], "{$document->id}/audio.mp3");

            // [90%] indeks pengetahuan & deret waktu sebelum PDF BPS sementara dibersihkan
            try {
                app(\App\Services\DocumentKnowledgeService::class)->indexDocument($document, $absPath);
            } catch (\Throwable $idxErr) {
                Log::warning('[Queue] Indexing pengetahuan dokumen gagal (non-fatal)', [
                    'document_id' => $document->id,
                    'error'       => $idxErr->getMessage(),
                ]);
            }

            // [95%] finalisasi
            $this->updateProgress($progressKey, 95, 'Menyimpan hasil akhir...', 'saving_data');
            $this->saveFinalResults($document, $result, $audio, $t0);

            $this->updateProgress($progressKey, 100, 'Proses selesai!', 'completed', 'success');
            Cache::put($progressKey . '_completed', true, 600);
        } catch (\Throwable $e) {
            $this->handlePipelineFailure($document, $e, $progressKey, $t0);
        }
    }

    // ------------------------------------------------------------------ guard

    private function shouldSkip(Document $document): ?string
    {
        if ($document->status === 'completed' && !empty($document->mp3_path)) {
            return 'Dokumen sudah completed (dilewati).';
        }

        if (
            $document->status === 'processing'
            && $document->processing_started_at
            && $document->processing_started_at->gt(now()->subMinutes(10))
        ) {
            return 'Sedang diproses job lain (< 10 menit).';
        }

        return null;
    }

    // ------------------------------------------------------------------ berkas

    /**
     * Pastikan berkas dokumen ada di disk 'documents' dan kembalikan path absolutnya.
     * URL remote (webapi BPS) diunduh ke files/{year}/{id}_document.{ext}.
     */
    private function ensureLocalFile(Document $document): string
    {
        $path = $document->file_path;
        $disk = Storage::disk('documents');

        if (empty($path)) {
            throw new DocumentPipelineException('Dokumen tidak memiliki file_path.', 'download', false, 'no_file');
        }

        // 1) URL remote -> unduh permanen
        if (filter_var($path, FILTER_VALIDATE_URL)) {
            $year = $document->year ?? now()->year;
            $dir  = "files/{$year}";
            $disk->makeDirectory($dir);

            $mime = (string) $document->file_mime_type;
            $ext  = 'pdf';
            if (stripos($mime, 'wordprocessingml') !== false) {
                $ext = 'docx';
            } elseif (stripos($mime, 'msword') !== false) {
                $ext = 'doc';
            }

            $relative = "{$dir}/{$document->id}_document.{$ext}";
            $abs      = $disk->path($relative);

            $bpsService  = app(BpsApiService::class);
            $downloadUrl = $path;
            $refreshed   = false;
            $status      = 0;

            for ($dlAttempt = 1; $dlAttempt <= 2; $dlAttempt++) {
                try {
                    $response = $bpsService->httpClient(
                        timeout: 180,
                        retries: 2,
                        verify: (bool) config('audio_pipeline.http_verify'),
                        accept: 'application/pdf,application/octet-stream;q=0.9,*/*;q=0.8'
                    )
                        ->sink($abs)
                        ->get($downloadUrl);
                } catch (\Throwable $e) {
                    @unlink($abs);
                    throw new DocumentPipelineException('Gagal mengunduh dokumen: ' . $e->getMessage(), 'download', true, 'download_failed');
                }

                $status = $response->status();
                Log::info('[Queue] Dokumen remote diunduh', [
                    'url' => $downloadUrl, 'http_status' => $status, 'stored_path' => $relative, 'refreshed' => $refreshed,
                ]);

                if ($status === 200) {
                    break;
                }

                @unlink($abs);

                // Token download.php?f=... BPS bisa kedaluwarsa (HTTP 400/403/410) -> coba refresh URL dari API BPS sekali
                if (!$refreshed && in_array($status, [400, 403, 410], true)) {
                    try {
                        $newUrl = $bpsService->refreshPdfUrl($document);
                        if ($newUrl && $newUrl !== $downloadUrl) {
                            Log::info('[Queue] Token URL BPS diperbarui otomatis setelah HTTP ' . $status, [
                                'document_id' => $document->id,
                            ]);
                            $downloadUrl = $newUrl;
                            $path        = $newUrl;
                            $refreshed   = true;
                            continue;
                        }
                    } catch (\Throwable $refreshErr) {
                        Log::warning('[Queue] Gagal refresh URL BPS otomatis: ' . $refreshErr->getMessage(), [
                            'document_id' => $document->id,
                        ]);
                    }
                }

                $permanent = in_array($status, [401, 403, 404, 410], true);
                throw new DocumentPipelineException("Gagal mengunduh dokumen (HTTP {$status}).", 'download', !$permanent, 'download_failed');
            }

            $size = @filesize($abs);
            if (!$size) {
                @unlink($abs);
                throw new DocumentPipelineException('Dokumen hasil unduhan kosong.', 'download', true, 'download_failed');
            }

            if ($ext === 'pdf') {
                $fh   = fopen($abs, 'rb');
                $head = (string) fread($fh, 5);
                fclose($fh);
                if (!str_starts_with($head, '%PDF')) {
                    @unlink($abs);
                    throw new DocumentPipelineException('Berkas unduhan bukan PDF yang valid.', 'download', true, 'not_pdf');
                }
            }

            $meta = is_array($document->processing_metadata) ? $document->processing_metadata : [];
            $meta['source_pdf_url'] = $path;
            $document->processing_metadata = $meta;
            $document->file_path = $relative;
            $document->file_size = $size;
            $document->save();

            return $abs;
        }

        // 2) berkas lokal
        if ($disk->exists($path)) {
            return $disk->path($path);
        }

        throw new DocumentPipelineException("Berkas tidak ditemukan di disk 'documents': {$path}", 'download', false, 'no_file');
    }

    // ------------------------------------------------------------------ hasil

    private function saveFinalResults(Document $document, array $result, array $audio, float $t0): void
    {
        $processingTime = round(microtime(true) - $t0, 2);

        $meta = $document->processing_metadata ?? [];
        $sourcePdfUrl = $meta['source_pdf_url'] ?? null;
        $hasBpsOrigin = !empty($meta['bps_id']) || (!empty($sourcePdfUrl) && filter_var($sourcePdfUrl, FILTER_VALIDATE_URL));
        $finalFilePath = $document->file_path;

        if (
            config('audio_pipeline.cleanup_bps_pdf_after_audio', true)
            && $hasBpsOrigin
            && !empty($sourcePdfUrl)
            && $finalFilePath
            && !filter_var($finalFilePath, FILTER_VALIDATE_URL)
        ) {
            $disk = Storage::disk('documents');
            if ($disk->exists($finalFilePath)) {
                $disk->delete($finalFilePath);
                Log::info('[Queue] Berkas PDF sementara BPS dihapus untuk hemat ruang', [
                    'document_id' => $document->id,
                    'deleted_path' => $finalFilePath,
                ]);
            }
            $finalFilePath = $sourcePdfUrl;
        }

        $document->update([
            'file_path'               => $finalFilePath,
            'mp3_path'                => $audio['path'],     // relatif terhadap disk 'documents'
            'flac_path'               => null,
            'audio_duration'          => $audio['duration'],
            'status'                  => 'completed',
            'processing_completed_at' => now(),
            'processing_metadata'     => array_merge($meta, [
                'processed_at'            => now(),
                'processed_via'           => 'queue',
                'completion_status'       => 'success',
                'processing_time_seconds' => $processingTime,
                'final_attempt'           => $this->attempts(),
                'storage_disk'            => 'documents',
                'audio_format'            => 'mp3',
                'mp3_size'                => $audio['bytes'],
                'audio_duration_seconds'  => $audio['duration'],
                'tts_voice'               => $audio['voice'],
                'script_words'            => $result['word_count'],
                'key_points'              => $result['key_points'],
                'gemini'                  => $result['meta'],
                'error'                   => null,
                'will_retry'              => false,
            ]),
        ]);

        Log::info('[Queue] Hasil akhir tersimpan', [
            'document_id'     => $document->id,
            'processing_time' => $processingTime,
            'audio_duration'  => $audio['duration'],
            'mp3_size'        => $audio['bytes'],
            'source_mode'     => $result['meta']['source_mode'] ?? null,
        ]);
    }

    // ------------------------------------------------------------------ error handling

    private function handlePipelineFailure(Document $document, \Throwable $e, string $progressKey, float $t0): void
    {
        $retryable = $e instanceof DocumentPipelineException ? $e->retryable : true;
        $attempt   = $this->attempts();                  // 1-based
        $isLast    = !$retryable || $attempt >= $this->tries;
        $stage     = $e instanceof DocumentPipelineException ? $e->stage : 'unexpected';
        $errorType = $e instanceof DocumentPipelineException ? $e->errorType : null;

        Log::error("[Queue] Document {$document->id} gagal", [
            'stage'     => $stage,
            'error'     => $e->getMessage(),
            'attempt'   => $attempt,
            'retryable' => $retryable,
        ]);

        $this->updateProgress(
            progressKey: $progressKey,
            percent: -1,
            message: 'Error: ' . $e->getMessage(),
            stage: $isLast ? 'failed_permanently' : 'failed_retrying',
            status: 'error',
            meta: [
                'document_id' => $document->id,
                'attempt'     => $attempt,
                'stage'       => $stage,
                'retryable'   => $retryable,
            ]
        );

        $meta = array_merge($document->processing_metadata ?? [], [
            'error'                   => $e->getMessage(),
            'error_stage'             => $stage,
            'error_type'              => $errorType,
            'failed_at'               => now(),
            'failed_attempt'          => $attempt,
            'processing_time_seconds' => round(microtime(true) - $t0, 2),
            'processed_via'           => 'queue',
        ]);

        // Kuota habis: jadwalkan ulang paling lama 3x (besok 02:00), tanpa melempar ulang
        if ($errorType === 'quota' && ($meta['quota_reschedules'] ?? 0) < 3) {
            $meta['quota_reschedules'] = ($meta['quota_reschedules'] ?? 0) + 1;
            $document->update([
                'status'                => 'pending',
                'processing_started_at' => null,
                'processing_metadata'   => $meta,
            ]);
            static::dispatch($document)->delay(now()->addDay()->setTime(2, 0));
            Log::warning("[Queue] Kuota API habis, dokumen {$document->id} dijadwalkan ulang besok 02:00");
            return;
        }

        if ($isLast) {
            $document->update([
                'status'                  => 'failed',
                'processing_completed_at' => now(),
                'processing_metadata'     => array_merge($meta, [
                    'final_status'           => 'failed',
                    'all_attempts_exhausted' => true,
                    'will_retry'             => false,
                ]),
            ]);

            if (!$retryable) {
                $this->fail($e);   // hentikan retry
                return;
            }

            throw $e;              // retryable tapi percobaan habis
        }

        $document->update([
            'status'                => 'pending',
            'processing_started_at' => null,
            'processing_metadata'   => array_merge($meta, [
                'will_retry'   => true,
                'next_attempt' => $attempt + 1,
            ]),
        ]);

        throw $e;                  // WAJIB dilempar agar backoff Laravel berjalan
    }

    private function cleanupAndDelete(): void
    {
        $progressKey = "document_progress_{$this->documentId}";
        Cache::forget($progressKey);
        Cache::forget($progressKey . '_completed');

        $this->delete();
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('[Queue] ProcessDocumentJob permanently failed', [
            'document_id'   => $this->documentId,
            'error'         => $exception->getMessage(),
            'final_attempt' => $this->attempts(),
        ]);

        try {
            $document = Document::find($this->documentId);
            // Jangan pernah menimpa dokumen yang sudah selesai
            if ($document && $document->status !== 'completed') {
                $document->update([
                    'status'              => 'failed',
                    'processing_metadata' => array_merge($document->processing_metadata ?? [], [
                        'permanently_failed_at' => now(),
                        'final_error'           => $exception->getMessage(),
                        'total_attempts'        => $this->attempts(),
                    ]),
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('[Queue] Gagal memperbarui status dokumen setelah kegagalan permanen', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function updateProgress(
        string $progressKey,
        int $percent,
        string $message,
        ?string $stage = null,
        string $status = 'info',
        array $meta = []
    ) {
        // 1. Progress ke cache (dibaca ProgressController)
        Cache::put($progressKey, [
            'percent' => $percent,
            'message' => $message,
            'stage'   => $stage,
            'time'    => now(),
        ], 1800);

        // 2. Log ke database (trait LogsDocumentConversion)
        $this->logConversion(
            status: $status,       // info|success|error
            stage: $stage ?? 'progress_update',
            message: $message,
            meta: array_merge($meta, [
                'percent'      => $percent,
                'progress_key' => $progressKey,
            ])
        );
    }

    public function retryUntil()
    {
        return now()->addHours(24);
    }

    public function tags(): array
    {
        return [
            'document-processing',
            "document-{$this->documentId}",
            "attempt-{$this->attempts()}",
        ];
    }
}
