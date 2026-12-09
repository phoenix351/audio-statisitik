<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Ekspor laporan statistik ke Excel (.xlsx) dan CSV. */
class AnalyticsExporter
{
    /** Cegah formula injection di Excel: awali sel berbahaya dengan apostrof. */
    public static function safe($value)
    {
        if (!is_string($value)) {
            return $value;
        }

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
    }

    /** Memecah laporan menjadi beberapa tabel: [judul => [header[], baris[][]]]. */
    public function tables(array $r): array
    {
        $f = $r['filters'];
        $cur = $r['summary']['current'];
        $prev = $r['summary']['previous'];
        $chg = $r['summary']['change'];

        $fmtChg = fn ($k) => $chg[$k] === null ? '-' : ($chg[$k] >= 0 ? '+' : '') . $chg[$k] . '%';
        $kpiRows = [];
        foreach ([
            'hits' => 'Total Kunjungan (hit)',
            'unique' => 'Pengunjung Unik (per hari)',
            'views' => 'Dokumen Dibuka',
            'plays' => 'Audio Diputar',
            'downloads' => 'Dokumen/Audio Diunduh',
        ] as $k => $label) {
            $kpiRows[] = [$label, $cur[$k], $prev ? $prev[$k] : '-', $fmtChg($k)];
        }
        $kpiRows[] = ['Akses Crawler (mesin pencari)', $r['summary']['bots']['crawler'], '', ''];
        $kpiRows[] = ['Akses Mencurigakan', $r['summary']['bots']['suspicious'], '', ''];

        $trend = [];
        foreach ($r['trend']['labels'] as $i => $label) {
            $trend[] = [
                $label,
                $r['trend']['series']['hits'][$i],
                $r['trend']['series']['unique'][$i],
                $r['trend']['series']['plays'][$i],
                $r['trend']['series']['downloads'][$i],
            ];
        }

        $flagLabel = ['crawler' => 'Crawler / Mesin Pencari', 'suspicious' => 'Mencurigakan'];

        return [
            'Ringkasan' => [
                ['Indikator', 'Periode Ini', 'Periode Sebelumnya', 'Perubahan'],
                $kpiRows,
            ],
            'Tren' => [
                [$r['trend']['monthly'] ? 'Bulan' : 'Tanggal', 'Kunjungan', 'Pengunjung Unik', 'Diputar', 'Diunduh'],
                $trend,
            ],
            'Halaman Populer' => [
                ['Halaman', 'Kunjungan', 'Pengunjung', 'Persen'],
                $r['pages']->map(fn ($p) => [$p->label, (int) $p->hits, (int) $p->visitors, $p->percent . '%'])->all(),
            ],
            'Konten Terpopuler' => [
                ['Judul', 'Jenis', 'Tahun', 'Indikator', 'Dibuka (periode)', 'Diputar (periode)', 'Diunduh (periode)', 'Total Dibuka', 'Total Diputar', 'Total Diunduh'],
                $r['documents']->map(fn ($d) => [
                    $d->title, $d->type === 'brs' ? 'BRS' : 'Publikasi', $d->year, $d->indicator_name ?? '-',
                    (int) $d->views, (int) $d->plays, (int) $d->downloads,
                    (int) $d->total_views, (int) $d->total_plays, (int) $d->total_downloads,
                ])->all(),
            ],
            'Kata Kunci Pencarian' => [
                ['Kata Kunci', 'Jumlah'],
                $r['keywords']->map(fn ($k) => [$k->term, $k->count])->all(),
            ],
            'Bot & Mencurigakan' => [
                ['Alamat IP', 'Kategori', 'Jumlah Akses', 'Terakhir Terlihat', 'Alasan', 'Contoh Halaman', 'Kanal'],
                $r['bots']->map(fn ($b) => [
                    $b->ip_address, $flagLabel[$b->traffic_flag] ?? $b->traffic_flag, (int) $b->hits,
                    (string) $b->last_seen, $b->reason, $b->sample_page, $b->channel === 'mobile_api' ? 'Aplikasi Mobile' : 'Website',
                ])->all(),
            ],
        ];
    }

    private function filterLines(array $f): array
    {
        return [
            'Laporan Statistik Pengunjung - Audio Statistik BPS Sulawesi Utara',
            'Periode: ' . $f['start']->format('d/m/Y') . ' s.d. ' . $f['end']->format('d/m/Y') . ' (' . VisitorAnalyticsService::PERIODS[$f['period']] . ')',
            'Kanal: ' . VisitorAnalyticsService::CHANNELS[$f['channel']],
            'Jenis trafik: ' . VisitorAnalyticsService::TRAFFIC[$f['traffic']],
            'Jenis dokumen: ' . VisitorAnalyticsService::DOC_TYPES[$f['doc_type']],
            'Dibuat: ' . now()->format('d/m/Y H:i'),
        ];
    }

    public function xlsx(array $report): string
    {
        $book = new Spreadsheet();
        $book->removeSheetByIndex(0);
        $first = true;

        foreach ($this->tables($report) as $title => [$header, $rows]) {
            $sheet = $book->createSheet();
            $sheet->setTitle(mb_substr($title, 0, 31));

            $row = 1;
            if ($first) {
                foreach ($this->filterLines($report['filters']) as $i => $line) {
                    $sheet->setCellValueExplicit('A' . $row, self::safe($line), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    if ($i === 0) {
                        $sheet->getStyle('A' . $row)->getFont()->setBold(true)->setSize(13);
                    }
                    $row++;
                }
                $row++;
            }

            $headerRow = $row;
            foreach ($header as $c => $text) {
                $sheet->setCellValueExplicit([$c + 1, $row], $text, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
            $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($header));
            $sheet->getStyle("A{$headerRow}:{$lastCol}{$headerRow}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2563EB']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ]);
            $row++;

            foreach ($rows as $data) {
                foreach (array_values($data) as $c => $value) {
                    if (is_int($value) || is_float($value)) {
                        $sheet->setCellValue([$c + 1, $row], $value);
                    } else {
                        $sheet->setCellValueExplicit([$c + 1, $row], (string) self::safe($value), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    }
                }
                $row++;
            }

            if (!$rows) {
                $sheet->setCellValue("A{$row}", 'Tidak ada data pada periode ini.');
            }

            for ($c = 1; $c <= count($header); $c++) {
                $sheet->getColumnDimensionByColumn($c)->setAutoSize(true);
            }
            $sheet->freezePane('A' . ($headerRow + 1));
            $first = false;
        }

        $book->setActiveSheetIndex(0);

        $tmp = tempnam(sys_get_temp_dir(), 'stat');
        (new Xlsx($book))->save($tmp);
        $content = file_get_contents($tmp);
        @unlink($tmp);

        return $content;
    }

    public function csv(array $report): string
    {
        $h = fopen('php://temp', 'r+');
        fwrite($h, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8

        foreach ($this->filterLines($report['filters']) as $line) {
            fputcsv($h, [self::safe($line)], ';');
        }

        foreach ($this->tables($report) as $title => [$header, $rows]) {
            fputcsv($h, [], ';');
            fputcsv($h, [strtoupper($title)], ';');
            fputcsv($h, $header, ';');
            foreach ($rows as $row) {
                fputcsv($h, array_map([self::class, 'safe'], array_values($row)), ';');
            }
        }

        rewind($h);
        $out = stream_get_contents($h);
        fclose($h);

        return $out;
    }
}
