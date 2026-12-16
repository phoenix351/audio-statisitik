<?php

namespace App\Services;

use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\StatisticalSeries;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Mengekstrak teks penuh per bagian (document_chunks) dan metrik deret waktu
 * (statistical_series) dari dokumen BPS untuk mendukung tanya jawab detail
 * dan analisis tren bulan ke bulan.
 */
class DocumentKnowledgeService
{
    private const MAX_CHUNK_CHARS = 1600;
    private const OVERLAP_CHARS = 200;

    private const MONTH_MAP = [
        'januari' => 1, 'jan' => 1,
        'februari' => 2, 'pebruari' => 2, 'feb' => 2,
        'maret' => 3, 'mar' => 3,
        'april' => 4, 'apr' => 4,
        'mei' => 5,
        'juni' => 6, 'jun' => 6,
        'juli' => 7, 'jul' => 7,
        'agustus' => 8, 'agu' => 8, 'ags' => 8,
        'september' => 9, 'sep' => 9,
        'oktober' => 10, 'okt' => 10,
        'november' => 11, 'nopember' => 11, 'nov' => 11,
        'desember' => 12, 'des' => 12,
    ];

    public function __construct(
        private TextExtractionService $docx
    ) {}

    /**
     * Bangun ulang indeks chunk & series untuk satu dokumen.
     * Aman dipanggil dari ProcessDocumentJob maupun Artisan command.
     *
     * @return array{chunks:int, series:int}
     */
    public function indexDocument(Document $document, ?string $absoluteFilePath = null): array
    {
        $pages = $this->extractPages($document, $absoluteFilePath);
        $chunks = $this->buildChunks($document, $pages);
        $series = $this->extractSeries($document, $pages);

        DB::transaction(function () use ($document, $chunks, $series) {
            DocumentChunk::where('document_id', $document->id)->delete();

            foreach ($chunks as $chunk) {
                DocumentChunk::create($chunk);
            }

            foreach ($series as $row) {
                StatisticalSeries::updateOrCreate(
                    [
                        'source_document_id' => $document->id,
                        'topic'              => $row['topic'],
                        'metric_name'        => $row['metric_name'],
                        'period_year'        => $row['period_year'],
                        'period_month'       => $row['period_month'],
                    ],
                    [
                        'indicator_id' => $document->indicator_id,
                        'period_label' => $row['period_label'],
                        'value'        => $row['value'],
                        'unit'         => $row['unit'],
                        'drivers'      => $row['drivers'],
                        'notes'        => $row['notes'],
                    ]
                );
            }
        });

        return [
            'chunks' => count($chunks),
            'series' => count($series),
        ];
    }

    /**
     * @return array<int, array{page:int, text:string}>
     */
    private function extractPages(Document $document, ?string $absoluteFilePath): array
    {
        $pages = [];

        if ($absoluteFilePath && is_file($absoluteFilePath) && filesize($absoluteFilePath) > 100) {
            $ext = strtolower(pathinfo($absoluteFilePath, PATHINFO_EXTENSION));
            if (in_array($ext, ['doc', 'docx'], true)) {
                $text = $this->normalizeText($this->docx->extractDocxText($absoluteFilePath));
                if ($text !== '') {
                    $pages[] = ['page' => 1, 'text' => $text];
                }
            } elseif ($ext === 'pdf' && filesize($absoluteFilePath) <= 60 * 1024 * 1024) {
                try {
                    $pdf = (new \Smalot\PdfParser\Parser())->parseFile($absoluteFilePath);
                    foreach ($pdf->getPages() as $idx => $page) {
                        $txt = $this->normalizeText($page->getText());
                        if (mb_strlen($txt) >= 30) {
                            $pages[] = ['page' => $idx + 1, 'text' => $txt];
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning('[Knowledge] Gagal parse PDF untuk chunking', [
                        'document_id' => $document->id,
                        'error'       => $e->getMessage(),
                    ]);
                }
            }
        }

        // Fallback / pelengkap: abstrak resmi, naskah lisan, dan key_points
        $metaParts = [];
        $abstract = $this->normalizeText(strip_tags(html_entity_decode((string) $document->description, ENT_QUOTES, 'UTF-8')));
        if ($abstract !== '') {
            $metaParts[] = "Abstrak Resmi: {$abstract}";
        }
        $summary = $this->normalizeText((string) $document->summary);
        if ($summary !== '') {
            $metaParts[] = "Ringkasan: {$summary}";
        }
        $keyPoints = $document->processing_metadata['key_points'] ?? [];
        if (is_array($keyPoints) && !empty($keyPoints)) {
            $metaParts[] = 'Poin Utama: ' . implode('; ', array_map('strval', $keyPoints));
        }
        $script = $this->normalizeText((string) $document->extracted_text);
        if ($script !== '' && empty($pages)) {
            $metaParts[] = "Naskah Audio: {$script}";
        }

        if (!empty($metaParts)) {
            array_unshift($pages, [
                'page' => 0,
                'text' => implode("\n\n", $metaParts),
            ]);
        }

        return $pages;
    }

    /**
     * @param array<int, array{page:int, text:string}> $pages
     * @return array<int, array<string, mixed>>
     */
    private function buildChunks(Document $document, array $pages): array
    {
        $chunks = [];
        $chunkIndex = 0;

        foreach ($pages as $entry) {
            $pageNum = $entry['page'];
            $text = $entry['text'];
            $len = mb_strlen($text);

            if ($len === 0) {
                continue;
            }

            $offset = 0;
            while ($offset < $len) {
                $slice = mb_substr($text, $offset, self::MAX_CHUNK_CHARS);

                // Potong di batas kalimat/spasi agar tidak memutus kata atau angka
                if ($offset + self::MAX_CHUNK_CHARS < $len) {
                    $lastPeriod = mb_strrpos($slice, '. ');
                    if ($lastPeriod !== false && $lastPeriod > self::MAX_CHUNK_CHARS * 0.5) {
                        $slice = mb_substr($slice, 0, $lastPeriod + 1);
                    }
                }

                $slice = trim($slice);
                if ($slice !== '') {
                    $sectionTitle = $pageNum === 0
                        ? 'Ringkasan & Poin Utama'
                        : $this->detectSectionTitle($slice, $pageNum);

                    $chunks[] = [
                        'document_id'     => $document->id,
                        'chunk_index'     => $chunkIndex++,
                        'page_start'      => $pageNum > 0 ? $pageNum : null,
                        'page_end'        => $pageNum > 0 ? $pageNum : null,
                        'section_title'   => $sectionTitle,
                        'content'         => $slice,
                        'keywords'        => $this->extractKeywords($document, $slice),
                        'structured_data' => null,
                    ];
                }

                $advance = max(200, mb_strlen($slice) - self::OVERLAP_CHARS);
                $offset += $advance;
            }
        }

        return $chunks;
    }

    /**
     * Ekstrak metrik statistik bulanan/tahunan secara deterministik dari teks BRS/Publikasi.
     *
     * @param array<int, array{page:int, text:string}> $pages
     * @return array<int, array<string, mixed>>
     */
    private function extractSeries(Document $document, array $pages): array
    {
        $combined = mb_strtolower($document->title . "\n" . implode("\n", array_column($pages, 'text')));
        $topic = $this->detectTopic($document, $combined);
        if (!$topic) {
            return [];
        }

        $year = (int) ($document->year ?: now()->year);
        if (preg_match('/\b(20\d{2})\b/', $document->title, $ym)) {
            $year = (int) $ym[1];
        }

        $month = $this->detectMonthFromTitle((string) $document->title);
        $series = [];

        if ($topic === 'inflasi') {
            $mtm = $this->matchPercent($combined, '/(?:inflasi|deflasi)\s+(?:bulanan|month[\s-]*to[\s-]*month|m[\s-]*to[\s-]*m|mtm)[^0-9\-]{0,40}(-?\d+(?:[.,]\d+)?)\s*(?:%|persen)/iu');
            $yoy = $this->matchPercent($combined, '/(?:inflasi|deflasi)\s+(?:tahunan|year[\s-]*on[\s-]*year|y[\s-]*on[\s-]*y|yoy)[^0-9\-]{0,40}(-?\d+(?:[.,]\d+)?)\s*(?:%|persen)/iu');
            $ytd = $this->matchPercent($combined, '/(?:inflasi|deflasi)\s+(?:tahun\s+kalender|year[\s-]*to[\s-]*date|y[\s-]*to[\s-]*d|ytd)[^0-9\-]{0,40}(-?\d+(?:[.,]\d+)?)\s*(?:%|persen)/iu');

            // Fallback: "pada bulan Februari 2026 terjadi inflasi sebesar 0,45 persen"
            if ($mtm === null && $yoy === null) {
                $general = $this->matchPercent($combined, '/(?:terjadi\s+)?(inflasi|deflasi)\s+(?:sebesar|yaitu|mencapai)?\s*(-?\d+(?:[.,]\d+)?)\s*(?:%|persen)/iu', 2);
                if ($general !== null) {
                    if (str_contains($combined, 'deflasi') && $general > 0 && preg_match('/deflasi\s+(?:sebesar|yaitu|mencapai)?\s*' . preg_quote(str_replace('.', ',', (string) $general), '/') . '/iu', $combined)) {
                        $general = -$general;
                    }
                    $mtm = $general;
                }
            }

            $drivers = $this->extractDrivers($combined);
            $periodLabel = $month ? ($this->monthName($month) . ' ' . $year) : (string) $year;

            if ($mtm !== null) {
                $series[] = $this->makeSeriesRow($topic, 'inflasi_mtm', $year, $month, $periodLabel, $mtm, '%', $drivers, $document->title);
            }
            if ($yoy !== null) {
                $series[] = $this->makeSeriesRow($topic, 'inflasi_yoy', $year, $month, $periodLabel, $yoy, '%', $drivers, $document->title);
            }
            if ($ytd !== null) {
                $series[] = $this->makeSeriesRow($topic, 'inflasi_ytd', $year, $month, $periodLabel, $ytd, '%', $drivers, $document->title);
            }
        } elseif ($topic === 'pertumbuhan_ekonomi') {
            $yoy = $this->matchPercent($combined, '/ekonomi[^.]{0,80}(?:tumbuh|pertumbuhan)[^0-9\-]{0,40}(-?\d+(?:[.,]\d+)?)\s*(?:%|persen)/iu');
            if ($yoy !== null) {
                $series[] = $this->makeSeriesRow($topic, 'pertumbuhan_ekonomi_yoy', $year, $month, $month ? ($this->monthName($month) . ' ' . $year) : (string) $year, $yoy, '%', null, $document->title);
            }
        } elseif ($topic === 'kemiskinan') {
            $pct = $this->matchPercent($combined, '/(?:persentase\s+penduduk\s+miskin|tingkat\s+kemiskinan)[^0-9]{0,50}(\d+(?:[.,]\d+)?)\s*(?:%|persen)/iu');
            if ($pct !== null) {
                $series[] = $this->makeSeriesRow($topic, 'persentase_penduduk_miskin', $year, $month, $month ? ($this->monthName($month) . ' ' . $year) : (string) $year, $pct, '%', null, $document->title);
            }
        } elseif ($topic === 'ntp') {
            $ntp = $this->matchPercent($combined, '/nilai\s+tukar\s+petani[^0-9]{0,50}(\d+(?:[.,]\d+)?)/iu');
            if ($ntp !== null) {
                $series[] = $this->makeSeriesRow($topic, 'nilai_tukar_petani', $year, $month, $month ? ($this->monthName($month) . ' ' . $year) : (string) $year, $ntp, 'indeks', null, $document->title);
            }
        }

        return $series;
    }

    private function makeSeriesRow(
        string $topic,
        string $metric,
        int $year,
        ?int $month,
        string $label,
        float $value,
        string $unit,
        ?string $drivers,
        string $notes
    ): array {
        return [
            'topic'        => $topic,
            'metric_name'  => $metric,
            'period_year'  => $year,
            'period_month' => $month,
            'period_label' => $label,
            'value'        => $value,
            'unit'         => $unit,
            'drivers'      => $drivers,
            'notes'        => mb_substr($notes, 0, 200),
        ];
    }

    private function detectTopic(Document $document, string $text): ?string
    {
        $haystack = mb_strtolower($document->title . ' ' . ($document->indicator?->name ?? ''));
        if (str_contains($haystack, 'inflasi') || str_contains($haystack, 'ihk') || str_contains($haystack, 'indeks harga konsumen')) {
            return 'inflasi';
        }
        if (str_contains($haystack, 'pertumbuhan ekonomi') || str_contains($haystack, 'pdrb')) {
            return 'pertumbuhan_ekonomi';
        }
        if (str_contains($haystack, 'kemiskinan') || str_contains($haystack, 'penduduk miskin')) {
            return 'kemiskinan';
        }
        if (str_contains($haystack, 'nilai tukar petani') || preg_match('/\bntp\b/i', $haystack)) {
            return 'ntp';
        }
        if (str_contains($haystack, 'pengangguran') || str_contains($haystack, 'ketenagakerjaan')) {
            return 'ketenagakerjaan';
        }
        if (str_contains($text, 'inflasi') && str_contains($text, 'indeks harga konsumen')) {
            return 'inflasi';
        }

        return null;
    }

    private function detectMonthFromTitle(string $title): ?int
    {
        $lower = mb_strtolower($title);
        foreach (self::MONTH_MAP as $name => $num) {
            if (preg_match('/\b' . preg_quote($name, '/') . '\b/u', $lower)) {
                return $num;
            }
        }

        return null;
    }

    private function monthName(int $month): string
    {
        return [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ][$month] ?? (string) $month;
    }

    private function matchPercent(string $text, string $pattern, int $group = 1): ?float
    {
        if (preg_match($pattern, $text, $m) && isset($m[$group])) {
            $num = str_replace(',', '.', $m[$group]);
            return is_numeric($num) ? (float) $num : null;
        }

        return null;
    }

    private function extractDrivers(string $text): ?string
    {
        if (preg_match('/(?:disumbang|didorong|komoditas\s+(?:utama|penyumbang)[^:.]{0,30})[:\s]+([^.]{10,180})/iu', $text, $m)) {
            return trim(preg_replace('/\s+/', ' ', $m[1]));
        }

        return null;
    }

    private function detectSectionTitle(string $slice, int $pageNum): string
    {
        $firstLine = trim(strtok($slice, "\n") ?: '');
        if ($firstLine !== '' && mb_strlen($firstLine) <= 90) {
            return $firstLine;
        }

        return "Halaman {$pageNum}";
    }

    private function extractKeywords(Document $document, string $slice): string
    {
        $base = array_filter([
            $document->title,
            $document->indicator?->name,
            $document->year ? (string) $document->year : null,
        ]);

        // Ambil kata penting >= 4 huruf yang paling sering muncul di chunk
        preg_match_all('/\b[\p{L}]{4,}\b/u', mb_strtolower($slice), $m);
        $counts = array_count_values($m[0] ?? []);
        arsort($counts);
        $topWords = array_slice(array_keys($counts), 0, 12);

        return mb_substr(implode(', ', array_unique(array_merge($base, $topWords))), 0, 500);
    }

    private function normalizeText(string $text): string
    {
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\n{3,}/u', "\n\n", $text) ?? $text;

        return trim($text);
    }

    /**
     * Helper untuk mengambil path lokal jika berkas masih tersimpan di disk 'documents'.
     */
    public function resolveLocalPath(Document $document): ?string
    {
        $path = $document->file_path;
        if (!$path || filter_var($path, FILTER_VALIDATE_URL)) {
            return null;
        }

        $disk = Storage::disk('documents');

        return $disk->exists($path) ? $disk->path($path) : null;
    }
}
