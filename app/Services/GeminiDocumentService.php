<?php

namespace App\Services;

use App\Exceptions\DocumentPipelineException;
use App\Models\Document;
use App\Models\GeminiApiKey;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Membaca dokumen BPS secara multimodal (Gemini 2.5 Flash) dan menghasilkan
 * naskah audio lisan (350-450 kata) dalam JSON terstruktur.
 *
 * Smart Page Routing (hemat token):
 *  - <= 25 halaman & <= 12MB  : kirim PDF utuh                       (full_pdf)
 *  - tebal + abstrak >= 400ch : kirim teks abstrak BPS               (abstract)
 *  - tebal tanpa abstrak      : kirim 15 halaman pertama (qpdf)      (pdf_first_pages)
 *                               atau teks 15 halaman pertama (smalot)(text_first_pages)
 *  - DOC/DOCX                 : kirim teks dokumen                   (docx_text)
 */
class GeminiDocumentService
{
    private const SYSTEM_INSTRUCTION = <<<'TXT'
Kamu adalah penulis naskah siaran audio untuk Badan Pusat Statistik (BPS) Provinsi Sulawesi Utara.
Pendengarmu sebagian besar penyandang tunanetra yang hanya mendengar, tanpa melihat layar atau tabel.
Tugas: baca sumber yang diberikan lalu tulis naskah lisan berbahasa Indonesia baku yang mengalir.

ATURAN WAJIB:
1. Panjang naskah (field "script") target 350 sampai 450 kata, disusun dalam 3 sampai 4 paragraf utuh yang mengalir.
2. Gunakan HANYA fakta yang ada di sumber. Jangan mengarang atau menebak angka. Jika sumber sangat pendek/minim teks, tulis lebih ringkas (minimal 150 kata) dan jangan menambah isi.
3. Susun alur naskah:
   - Paragraf 1 (Pembuka): sebutkan judul, periode data, dan gambaran umum topik.
   - Paragraf 2-3 (Isi & Analisis): uraikan temuan utama, angka kunci, satuan, arah perubahan (naik/turun/tetap), perbandingan periode atau kelompok, serta faktor pendorong/konteks yang dijelaskan di dokumen.
   - Paragraf 4 (Penutup): sampaikan kesimpulan singkat atau implikasi utama dalam satu-dua kalimat.
4. Untuk tabel, grafik, dan infografis: ceritakan pola, tren, perbandingan antar kategori/waktu, dan angka-angka terpentingnya. Jangan membacakan baris tabel secara berurutan.
5. Teks polos saja: tanpa markdown, tanpa simbol (* # - | _ ), tanpa tanda kurung bersarang, tanpa URL, email, ISBN/ISSN, nomor halaman, atau rujukan seperti "lihat Tabel 3".
6. Tulis agar mudah diucapkan: "5,2 persen" (bukan "5,2%"), "1,5 triliun rupiah" (bukan "Rp1,5 T"). Jabarkan singkatan pada penyebutan pertama (mis. "Produk Domestik Regional Bruto"). Tahun tetap berupa angka.
7. Kalimat pendek sampai sedang (maksimal 25 kata), diakhiri titik.
8. Jangan menyebut dirimu AI atau model. Awali dengan kalimat seperti "Berikut ulasan ...".
9. "summary": 2-3 kalimat, maksimal 400 karakter. "key_points": 3 sampai 5 butir pendek.
10. Keluaran HANYA JSON sesuai skema.
TXT;

    public function __construct(
        private PdfPageService $pdf,
        private TextExtractionService $docx
    ) {
        // Sengaja kosong: constructor TIDAK boleh melempar (DI container).
    }

    // ------------------------------------------------------------------ API publik

    /**
     * @return array{script:string, summary:string, key_points:array, word_count:int, meta:array}
     * @throws DocumentPipelineException
     */
    public function generateAudioScript(Document $document, string $absoluteFilePath): array
    {
        $plan = $this->planRoute($document, $absoluteFilePath);

        try {
            Log::info('[Gemini] Routing dokumen', [
                'document_id' => $document->id,
                'mode'        => $plan['mode'],
                'page_count'  => $plan['page_count'],
                'pages_sent'  => $plan['pages_sent'],
                'reason'      => $plan['reason'],
            ]);

            $payload = $this->buildPayload($plan, $document);
            [$json, $keyIdx, $attempts] = $this->callGemini($payload);
            $out = $this->parseResponse($json, $plan['mode']);

            $out['meta'] += [
                'source_mode'  => $plan['mode'],
                'page_count'   => $plan['page_count'],
                'pages_sent'   => $plan['pages_sent'],
                'key_index'    => $keyIdx,
                'attempts'     => $attempts,
                'model'        => config('audio_pipeline.gemini.model'),
                'route_reason' => $plan['reason'],
            ];

            return $out;
        } finally {
            foreach ($plan['temp_files'] as $f) {
                @unlink($f);
            }
            if ($plan['send_path'] && $plan['send_path'] !== $absoluteFilePath) {
                @unlink($plan['send_path']);
            }
        }
    }

    /**
     * Tentukan strategi sumber konten. Tidak memanggil Gemini (aman dites di tinker).
     *
     * @return array{mode:string,page_count:?int,pages_sent:?int,send_path:?string,text:?string,temp_files:array,reason:string}
     * @throws DocumentPipelineException
     */
    public function planRoute(Document $document, string $absoluteFilePath): array
    {
        $cfg      = config('audio_pipeline.routing');
        $ext      = strtolower(pathinfo($absoluteFilePath, PATHINFO_EXTENSION));
        $abstract = $this->abstractOf($document);

        // 0) DOC / DOCX -> teks
        if (in_array($ext, ['doc', 'docx'], true)) {
            $text = mb_substr($this->docx->extractDocxText($absoluteFilePath), 0, $cfg['max_docx_chars']);
            return $this->plan('docx_text', null, null, null, $text, [], 'Dokumen Word diekstrak sebagai teks.');
        }

        if (!is_file($absoluteFilePath) || filesize($absoluteFilePath) < 100) {
            throw new DocumentPipelineException('Berkas dokumen kosong atau tidak ditemukan.', 'inspect', false, 'unreadable_pdf');
        }

        $sizeMb = filesize($absoluteFilePath) / 1048576;
        $pages  = $this->pdf->countPages($absoluteFilePath);   // ?int

        // 1) RINGKAS -> PDF utuh
        if ($pages !== null && $pages <= $cfg['max_full_pages'] && $sizeMb <= $cfg['max_inline_mb']) {
            $send = $this->pdf->decryptIfNeeded($absoluteFilePath);
            return $this->plan(
                'full_pdf', $pages, $pages, $send, null, [],
                "{$pages} halaman <= {$cfg['max_full_pages']} dan " . round($sizeMb, 1) . ' MB'
            );
        }

        $why = ($pages === null ? 'jumlah halaman tidak diketahui' : "{$pages} halaman")
            . ', ' . round($sizeMb, 1) . ' MB';

        // 2) TEBAL -> abstrak BPS
        if (mb_strlen($abstract) >= $cfg['min_abstract_chars']) {
            return $this->plan('abstract', $pages, 0, null, $abstract, [], "Dokumen tebal ({$why}); memakai abstrak BPS.");
        }

        // 3) TEBAL tanpa abstrak -> potong 15 halaman pertama
        $slice = $this->pdf->slice($absoluteFilePath, $cfg['slice_pages']);
        if ($slice && (filesize($slice) / 1048576) <= $cfg['max_inline_mb']) {
            return $this->plan(
                'pdf_first_pages', $pages, $cfg['slice_pages'], $slice, null, [$slice],
                "Dokumen tebal ({$why}) tanpa abstrak; potong {$cfg['slice_pages']} halaman (qpdf)."
            );
        }
        if ($slice) {
            @unlink($slice);
        }

        // 4) fallback terakhir: teks 15 halaman pertama via smalot
        $text = $this->firstPagesText($absoluteFilePath, $cfg['slice_pages']);
        if (mb_strlen($text) >= 300) {
            return $this->plan(
                'text_first_pages', $pages, $cfg['slice_pages'], null, $text, [],
                "Dokumen tebal ({$why}) tanpa abstrak; qpdf tidak tersedia, memakai teks halaman awal."
            );
        }

        throw new DocumentPipelineException(
            'Dokumen tebal tanpa abstrak dan gagal dipotong/diekstrak.',
            'inspect',
            false,
            'unreadable_pdf'
        );
    }

    // ------------------------------------------------------------------ internal

    private function plan(string $mode, ?int $pages, ?int $pagesSent, ?string $sendPath, ?string $text, array $temp, string $reason): array
    {
        return [
            'mode'       => $mode,
            'page_count' => $pages,
            'pages_sent' => $pagesSent,
            'send_path'  => $sendPath,
            'text'       => $text,
            'temp_files' => $temp,
            'reason'     => $reason,
        ];
    }

    protected function abstractOf(Document $document): string
    {
        $t = html_entity_decode((string) $document->description, ENT_QUOTES, 'UTF-8');
        $t = strip_tags($t);
        return trim((string) preg_replace('/\s+/u', ' ', $t));
    }

    protected function firstPagesText(string $absPath, int $n): string
    {
        try {
            if (filesize($absPath) > 60 * 1024 * 1024) {
                return '';
            }
            $pdf   = (new \Smalot\PdfParser\Parser())->parseFile($absPath);
            $pages = array_slice($pdf->getPages(), 0, $n);
            $text  = '';
            foreach ($pages as $page) {
                $text .= $page->getText() . "\n";
            }
            return trim((string) preg_replace('/[ \t]+/u', ' ', $text));
        } catch (\Throwable $e) {
            Log::warning('[Gemini] firstPagesText gagal: ' . $e->getMessage());
            return '';
        }
    }

    protected function modeDescription(array $plan): string
    {
        return match ($plan['mode']) {
            'full_pdf'                         => 'PDF lengkap terlampir (' . ($plan['page_count'] ?? '?') . ' halaman).',
            'pdf_first_pages', 'text_first_pages' => 'Hanya ' . config('audio_pipeline.routing.slice_pages') . ' halaman pertama dari dokumen yang lebih tebal.',
            'abstract'                         => 'Hanya abstrak (dokumen asli terlalu tebal). Jangan menambah angka di luar abstrak; panjang boleh 150-300 kata.',
            'docx_text'                        => 'Teks dokumen Word.',
            default                            => '-',
        };
    }

    protected function userPrompt(Document $document, array $plan): string
    {
        $abstract = mb_substr($this->abstractOf($document), 0, 1500);

        return "Judul: {$document->title}\n"
            . 'Jenis: ' . ($document->type === 'brs' ? 'Berita Resmi Statistik' : 'Publikasi') . "\n"
            . "Tahun: {$document->year}\n"
            . 'Sumber konten: ' . $this->modeDescription($plan) . "\n"
            . 'Abstrak resmi BPS (konteks): ' . ($abstract !== '' ? $abstract : '-') . "\n\n"
            . 'Tulis naskah audio sesuai aturan.';
    }

    protected function buildPayload(array $plan, Document $document): array
    {
        $parts = [];

        if ($plan['send_path']) {
            $parts[] = ['inlineData' => [
                'mimeType' => 'application/pdf',
                'data'     => base64_encode((string) file_get_contents($plan['send_path'])),
            ]];
        }
        if ($plan['text']) {
            $parts[] = ['text' => "SUMBER TEKS:\n" . $plan['text']];
        }
        $parts[] = ['text' => $this->userPrompt($document, $plan)];

        $cfg = config('audio_pipeline.gemini');

        return [
            'systemInstruction' => ['parts' => [['text' => self::SYSTEM_INSTRUCTION]]],
            'contents'          => [['role' => 'user', 'parts' => $parts]],
            'generationConfig'  => [
                'temperature'      => $cfg['temperature'],
                'maxOutputTokens'  => $cfg['max_output'],
                'responseMimeType' => 'application/json',
                'responseSchema'   => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'script'     => ['type' => 'STRING', 'description' => 'Naskah lisan 350-450 kata, teks polos.'],
                        'summary'    => ['type' => 'STRING', 'description' => '2-3 kalimat, maksimal 400 karakter.'],
                        'key_points' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                    ],
                    'required' => ['script', 'summary', 'key_points'],
                ],
                // Beri thinkingBudget terukur agar model merencanakan panjang 350-450 kata tanpa memotong JSON
                'thinkingConfig'   => ['thinkingBudget' => (int) ($cfg['thinking_budget'] ?? 1024)],
            ],
        ];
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

    /**
     * @return array{0:array,1:int,2:int} [json, keyIndex, attempts]
     * @throws DocumentPipelineException
     */
    protected function callGemini(array $payload): array
    {
        $keys = $this->loadKeys();
        if (empty($keys)) {
            throw new DocumentPipelineException(
                'Tidak ada API key Gemini berstatus aktif di database (tabel gemini_api_keys).',
                'gemini',
                false,
                'config'
            );
        }

        $cfg   = config('audio_pipeline.gemini');
        $url   = rtrim($cfg['base_url'], '/') . '/' . $cfg['model'] . ':generateContent';
        $idx   = ((int) Cache::get('gemini_doc_key_index', 0)) % count($keys);
        $max   = count($keys) * 2;          // maksimal 2 putaran penuh
        $lastError = null;
        $sawQuota  = false;

        for ($i = 1; $i <= $max; $i++) {
            try {
                $res = Http::withOptions(['verify' => config('audio_pipeline.http_verify')])
                    ->connectTimeout(20)
                    ->timeout($cfg['timeout'])
                    ->withHeaders(['x-goog-api-key' => $keys[$idx]])
                    ->post($url, $payload);
            } catch (ConnectionException $e) {
                $lastError = 'Koneksi ke Gemini gagal: ' . $e->getMessage();
                Log::warning("[Gemini] {$lastError}", ['attempt' => $i]);
                $idx = ($idx + 1) % count($keys);
                sleep(3);
                continue;
            }

            if ($res->successful()) {
                Cache::put('gemini_doc_key_index', $idx, 3600);
                return [$res->json() ?? [], $idx, $i];
            }

            $status = $res->status();
            $body   = $res->body();
            $lastError = "HTTP {$status}";

            $keyProblem = in_array($status, [403, 429], true)
                || ($status === 400 && (str_contains($body, 'API_KEY_INVALID') || str_contains($body, 'API key not valid')));

            Log::warning('[Gemini] Request gagal', [
                'status'    => $status,
                'attempt'   => $i,
                'key_index' => $idx,
                'body'      => mb_substr($body, 0, 300),
            ]);

            if ($keyProblem || $status >= 500) {
                $sawQuota = $sawQuota || $status === 429;
                $idx = ($idx + 1) % count($keys);
                sleep($status >= 500 ? 3 : 1);
                continue;
            }

            // 400 lain: payload salah / PDF tidak terbaca -> tidak ada gunanya retry
            throw new DocumentPipelineException(
                "Gemini menolak request ({$status}): " . mb_substr($body, 0, 300),
                'gemini',
                false,
                'gemini_bad_request'
            );
        }

        throw new DocumentPipelineException(
            "Semua API key Gemini gagal atau kuota habis ({$lastError}).",
            $sawQuota ? 'quota' : 'gemini',
            true,
            $sawQuota ? 'quota' : 'gemini_unavailable'
        );
    }

    /**
     * @return array{script:string, summary:string, key_points:array, word_count:int, meta:array}
     * @throws DocumentPipelineException
     */
    protected function parseResponse(array $json, string $mode): array
    {
        if (!empty($json['promptFeedback']['blockReason'])) {
            throw new DocumentPipelineException(
                'Dokumen diblokir oleh Gemini: ' . $json['promptFeedback']['blockReason'],
                'gemini',
                false,
                'blocked'
            );
        }

        $cand   = $json['candidates'][0] ?? null;
        $finish = $cand['finishReason'] ?? null;
        if (!$cand || $finish !== 'STOP') {
            throw new DocumentPipelineException(
                'Respons Gemini tidak selesai (finishReason=' . ($finish ?? 'kosong') . ').',
                'gemini',
                true,
                'gemini_incomplete'
            );
        }

        $raw = '';
        foreach (($cand['content']['parts'] ?? []) as $part) {
            if (isset($part['text'])) {
                $raw .= $part['text'];
            }
        }

        try {
            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new DocumentPipelineException('Respons Gemini bukan JSON valid: ' . $e->getMessage(), 'gemini', true, 'gemini_bad_json');
        }

        $script  = isset($data['script']) && is_string($data['script']) ? $data['script'] : '';
        $summary = isset($data['summary']) && is_string($data['summary']) ? $data['summary'] : '';
        $points  = isset($data['key_points']) && is_array($data['key_points']) ? $data['key_points'] : [];

        // bersihkan simbol yang mengganggu TTS
        $script = trim((string) preg_replace('/[*#_|`]+/u', ' ', $script));
        $script = trim((string) preg_replace('/[ \t]+/u', ' ', $script));

        if ($script === '') {
            throw new DocumentPipelineException('Naskah kosong dari Gemini.', 'gemini', true, 'gemini_empty');
        }

        $words = count(preg_split('/\s+/u', $script, -1, PREG_SPLIT_NO_EMPTY));
        $cfg   = config('audio_pipeline.script');
        $min   = $mode === 'abstract' ? $cfg['min_words_abstract'] : $cfg['min_words_pdf'];

        $promptTokens = (int) ($json['usageMetadata']['promptTokenCount'] ?? 0);
        $outputTokens = (int) ($json['usageMetadata']['candidatesTokenCount'] ?? 0);

        if ($words < $min || $words > $cfg['max_words']) {
            Log::warning('[Gemini] Jumlah kata naskah di luar rentang', [
                'mode'           => $mode,
                'word_count'     => $words,
                'min_words'      => $min,
                'max_words'      => $cfg['max_words'],
                'prompt_tokens'  => $promptTokens,
                'output_tokens'  => $outputTokens,
                'script_preview' => mb_substr($script, 0, 500),
            ]);

            throw new DocumentPipelineException(
                "Jumlah kata naskah di luar rentang ({$words} kata, harus {$min}-{$cfg['max_words']}).",
                'gemini',
                true,
                'gemini_bad_length'
            );
        }

        return [
            'script'     => $script,
            'summary'    => mb_substr(trim($summary), 0, 400),
            'key_points' => array_values(array_filter(array_map(
                fn($p) => is_string($p) ? trim($p) : '',
                $points
            ))),
            'word_count' => $words,
            'meta'       => [
                'finish_reason' => $finish,
                'prompt_tokens' => $promptTokens,
                'output_tokens' => $outputTokens,
            ],
        ];
    }
}
