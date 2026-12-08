<?php

namespace App\Services;

use App\Exceptions\DocumentPipelineException;
use App\Models\GeminiApiKey;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

/**
 * Text-to-Speech single-shot (Gemini TTS, free tier).
 *
 *  naskah utuh --(1 request)--> PCM s16le 24kHz --(1x ffmpeg encode)--> {id}/audio.mp3
 *
 * - Tanpa chunking, tanpa penggabungan segmen, tanpa FLAC, tanpa ffprobe.
 * - Durasi dihitung dari byte PCM: bytes / (sampleRate * 2).
 */
class TextToSpeechService
{
    public function __construct()
    {
        // Sengaja kosong: constructor TIDAK boleh melempar (DI container).
    }

    /**
     * @return array{path:string, bytes:int, duration:int, mime:string, voice:string, attempts:int}
     * @throws DocumentPipelineException stage 'tts'
     */
    public function generateSingleAudio(string $script, string $relativePath, string $disk = 'documents'): array
    {
        $t0   = microtime(true);
        $text = $this->prepareText($script);

        [$pcm, $rate, $attempts, $voice] = $this->requestGeminiPcm($text);

        $duration = max(1, (int) round(strlen($pcm) / ($rate * 2)));

        $bytes = $this->encodePcmToMp3($pcm, $rate, $relativePath, $disk);

        Log::info('[TTS] Audio single-shot selesai', [
            'text_chars'   => mb_strlen($text),
            'voice'        => $voice,
            'attempts'     => $attempts,
            'pcm_bytes'    => strlen($pcm),
            'mp3_bytes'    => $bytes,
            'duration'     => $duration,
            'seconds_took' => round(microtime(true) - $t0, 1),
        ]);

        return [
            'path'     => $relativePath,
            'bytes'    => $bytes,
            'duration' => $duration,
            'mime'     => 'audio/mpeg',
            'voice'    => $voice,
            'attempts' => $attempts,
        ];
    }

    // ------------------------------------------------------------------ teks

    protected function prepareText(string $script): string
    {
        $text = (string) preg_replace('/[^\p{L}\p{N}\p{P}\p{Z}\n]/u', ' ', $script);
        $text = (string) preg_replace('/[*_#|`]+/u', ' ', $text);
        $text = (string) preg_replace('/\s+/u', ' ', $text);
        $text = (string) preg_replace('/([.!?])\s*(?=[.!?])/u', '$1 ', $text);
        $text = trim($text);

        if ($text === '') {
            throw new DocumentPipelineException('Naskah audio kosong.', 'tts', false, 'empty_script');
        }

        $max = (int) config('audio_pipeline.tts.max_chars');
        if (mb_strlen($text) > $max) {
            // potong di batas kalimat terakhir yang muat
            $sentences = preg_split('/(?<=[.!?])\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [$text];
            $acc = '';
            foreach ($sentences as $s) {
                if (mb_strlen($acc . ' ' . $s) > $max) {
                    break;
                }
                $acc = trim($acc . ' ' . $s);
            }
            $text = $acc !== '' ? $acc : mb_substr($text, 0, $max);
            Log::warning('[TTS] Naskah dipotong agar muat satu request', ['chars' => mb_strlen($text)]);
        }

        return $text;
    }

    // ------------------------------------------------------------------ Gemini TTS

    /**
     * @return array{0:string,1:int,2:int,3:string} [pcmBytes, sampleRate, attempts, voice]
     */
    protected function requestGeminiPcm(string $text): array
    {
        $keys = $this->loadKeys();
        if (empty($keys)) {
            throw new DocumentPipelineException(
                'Tidak ada API key Gemini berstatus aktif di database (tabel gemini_api_keys).',
                'tts',
                false,
                'config'
            );
        }

        $cfg   = config('audio_pipeline.tts');
        $voice = $cfg['voice'];
        $idx   = ((int) Cache::get('gemini_tts_key_index', 0)) % count($keys);
        $max   = min(count($keys) * 2, 8);
        $lastError = null;

        $payload = [
            'contents' => [[
                'role'  => 'user',
                'parts' => [['text' => "Bacakan naskah berikut dalam Bahasa Indonesia dengan suara tenang, jelas, dan natural:\n\n" . $text]],
            ]],
            'generationConfig' => [
                'responseModalities' => ['AUDIO'],
                'speechConfig'       => [
                    'voiceConfig' => ['prebuiltVoiceConfig' => ['voiceName' => $voice]],
                ],
            ],
        ];

        for ($i = 1; $i <= $max; $i++) {
            try {
                $res = Http::withOptions(['verify' => config('audio_pipeline.http_verify')])
                    ->connectTimeout(30)
                    ->timeout($cfg['timeout'])
                    ->withHeaders(['x-goog-api-key' => $keys[$idx]])
                    ->post($cfg['url'], $payload);
            } catch (ConnectionException $e) {
                $lastError = 'Koneksi ke Gemini TTS gagal: ' . $e->getMessage();
                Log::warning("[TTS] {$lastError}", ['attempt' => $i]);
                $idx = ($idx + 1) % count($keys);
                sleep(min($i * 2, 8));
                continue;
            }

            if ($res->successful()) {
                $part = $res->json('candidates.0.content.parts.0.inlineData');
                $b64  = $part['data'] ?? null;
                $pcm  = $b64 ? base64_decode($b64, true) : false;

                if ($pcm !== false && strlen($pcm) > 24000) {   // > ~0,5 detik
                    $mime = (string) ($part['mimeType'] ?? '');
                    $rate = preg_match('/rate=(\d+)/i', $mime, $m) ? (int) $m[1] : (int) $cfg['pcm_rate'];
                    Cache::put('gemini_tts_key_index', $idx, 3600);
                    return [$pcm, $rate, $i, $voice];
                }

                // Kadang model mengembalikan teks / kosong -> coba lagi
                $lastError = 'Respons TTS tanpa audio (finishReason=' . ($res->json('candidates.0.finishReason') ?? 'kosong') . ')';
                Log::warning("[TTS] {$lastError}", ['attempt' => $i]);
                sleep(2);
                continue;
            }

            $status = $res->status();
            $body   = $res->body();
            $lastError = "HTTP {$status}";
            Log::warning('[TTS] Request gagal', [
                'status' => $status, 'attempt' => $i, 'key_index' => $idx, 'body' => mb_substr($body, 0, 300),
            ]);

            $keyProblem = in_array($status, [403, 429], true)
                || ($status === 400 && (str_contains($body, 'API_KEY_INVALID') || str_contains($body, 'API key not valid')));

            if ($keyProblem || $status >= 500) {
                $idx = ($idx + 1) % count($keys);
                sleep($status >= 500 ? 4 : 1);
                continue;
            }

            throw new DocumentPipelineException(
                "Gemini TTS menolak request ({$status}): " . mb_substr($body, 0, 300),
                'tts',
                false,
                'tts_bad_request'
            );
        }

        throw new DocumentPipelineException(
            "Gemini TTS gagal setelah {$max} percobaan ({$lastError}).",
            'tts',
            true,
            str_contains((string) $lastError, '429') ? 'quota' : 'tts_failed'
        );
    }

    /** @return string[] */
    protected function loadKeys(): array
    {
        return GeminiApiKey::query()
            ->where('status', 'active')
            ->orderBy('id')
            ->pluck('api_key')
            ->filter(fn($k) => is_string($k) && trim($k) !== '')
            ->map(fn($k) => trim($k))
            ->values()
            ->all();
    }

    // ------------------------------------------------------------------ encode MP3 (1x ffmpeg)

    /**
     * Encode PCM s16le mono -> MP3, tulis ke $relativePath di disk (via file .part lalu rename).
     * @return int ukuran MP3 (bytes)
     */
    protected function encodePcmToMp3(string $pcm, int $rate, string $relativePath, string $disk): int
    {
        $ffmpeg = $this->resolveFfmpegBin();
        if (!$ffmpeg) {
            throw new DocumentPipelineException(
                'ffmpeg tidak ditemukan. Set AUDIO_FFMPEG_BIN di .env atau letakkan binary di bin/ffmpeg.exe (Windows) / bin/linux/ffmpeg.',
                'tts',
                false,
                'config'
            );
        }

        $fs = Storage::disk($disk);
        $fs->makeDirectory(dirname($relativePath));
        $finalAbs = $fs->path($relativePath);
        $partAbs  = $finalAbs . '.part';

        $tmpDir = storage_path('app/temp_audio');
        if (!is_dir($tmpDir)) {
            @mkdir($tmpDir, 0775, true);
        }
        $rawPath = $tmpDir . DIRECTORY_SEPARATOR . uniqid('pcm_', true) . '.raw';
        file_put_contents($rawPath, $pcm);

        try {
            $p = new Process([
                $ffmpeg, '-hide_banner', '-loglevel', 'error', '-y',
                '-f', 's16le', '-ar', (string) $rate, '-ac', '1', '-i', $rawPath,
                '-codec:a', 'libmp3lame', '-b:a', (string) config('audio_pipeline.tts.bitrate'),
                '-f', 'mp3', $partAbs,
            ]);
            $p->setTimeout(120);
            $p->run();

            if (!$p->isSuccessful() || !is_file($partAbs) || filesize($partAbs) < 1000) {
                throw new DocumentPipelineException(
                    'Encode MP3 gagal: ' . mb_substr(trim($p->getErrorOutput() ?: $p->getOutput()), 0, 300),
                    'tts',
                    true,
                    'encode_failed'
                );
            }

            // rename atomik: pemutar tidak pernah melihat file setengah jadi
            if (is_file($finalAbs)) {
                @unlink($finalAbs);
            }
            if (!@rename($partAbs, $finalAbs)) {
                throw new DocumentPipelineException('Gagal memindahkan MP3 ke lokasi akhir.', 'save', true, 'save_failed');
            }

            return (int) filesize($finalAbs);
        } finally {
            @unlink($rawPath);
            if (is_file($partAbs)) {
                @unlink($partAbs);
            }
        }
    }

    protected function resolveFfmpegBin(): ?string
    {
        $candidates = (array) config('audio_pipeline.ffmpeg_candidates', []);
        $candidates[] = PHP_OS_FAMILY === 'Windows' ? base_path('bin/ffmpeg.exe') : base_path('bin/linux/ffmpeg');
        $candidates[] = base_path('bin/ffmpeg');

        foreach ($candidates as $path) {
            if ($path && is_file($path) && (PHP_OS_FAMILY === 'Windows' || is_executable($path))) {
                return $path;
            }
        }

        try {
            $p = new Process(['ffmpeg', '-version']);
            $p->setTimeout(10);
            $p->run();
            if ($p->isSuccessful()) {
                return 'ffmpeg';
            }
        } catch (\Throwable $e) {
            // abaikan
        }

        return null;
    }
}
