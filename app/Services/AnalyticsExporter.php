<?php

namespace App\Services;

use XMLWriter;
use ZipArchive;

/** Ekspor laporan statistik ke Excel (.xlsx) dan CSV tanpa dependensi eksternal. */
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

    /** Bangun file Excel (.xlsx) valid menggunakan ZipArchive + XMLWriter bawaan PHP. */
    public function xlsx(array $report): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'statxlsx');
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal membuat arsip Excel (.xlsx).');
        }

        $tables = $this->tables($report);
        $sheetNames = [];
        $idx = 1;

        foreach ($tables as $title => [$header, $rows]) {
            $sheetName = mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', '', $title), 0, 31);
            $sheetNames[] = $sheetName;

            $sheetRows = [];
            $styles = []; // rowIndex (1-based) => styleId (1=judul, 2=header)
            if ($idx === 1) {
                foreach ($this->filterLines($report['filters']) as $i => $line) {
                    $sheetRows[] = [self::safe($line)];
                    if ($i === 0) {
                        $styles[count($sheetRows)] = 1;
                    }
                }
                $sheetRows[] = [];
            }

            $sheetRows[] = $header;
            $headerRowNum = count($sheetRows);
            $styles[$headerRowNum] = 2;

            foreach ($rows as $data) {
                $sheetRows[] = array_map(fn ($v) => is_int($v) || is_float($v) ? $v : self::safe((string) $v), array_values($data));
            }
            if (!$rows) {
                $sheetRows[] = ['Tidak ada data pada periode ini.'];
            }

            $zip->addFromString("xl/worksheets/sheet{$idx}.xml", $this->buildSheetXml($sheetRows, $styles, $headerRowNum, count($header)));
            $idx++;
        }

        $zip->addFromString('[Content_Types].xml', $this->buildContentTypesXml(count($sheetNames)));
        $zip->addFromString('_rels/.rels', $this->buildRootRelsXml());
        $zip->addFromString('xl/workbook.xml', $this->buildWorkbookXml($sheetNames));
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->buildWorkbookRelsXml(count($sheetNames)));
        $zip->addFromString('xl/styles.xml', $this->buildStylesXml());
        $zip->close();

        $content = file_get_contents($tmp);
        @unlink($tmp);

        return $content;
    }

    private function buildSheetXml(array $rows, array $styles, int $freezeRow, int $colCount): string
    {
        $widths = array_fill(0, max(1, $colCount), 12);
        foreach ($rows as $row) {
            foreach ($row as $c => $val) {
                $len = mb_strlen((string) $val) + 4;
                if (!isset($widths[$c]) || $len > $widths[$c]) {
                    $widths[$c] = min(60, $len);
                }
            }
        }

        $xw = new XMLWriter();
        $xw->openMemory();
        $xw->startDocument('1.0', 'UTF-8');
        $xw->startElement('worksheet');
        $xw->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

        $xw->startElement('sheetViews');
        $xw->startElement('sheetView');
        $xw->writeAttribute('workbookViewId', '0');
        $xw->startElement('pane');
        $xw->writeAttribute('ySplit', (string) $freezeRow);
        $xw->writeAttribute('topLeftCell', 'A' . ($freezeRow + 1));
        $xw->writeAttribute('activePane', 'bottomLeft');
        $xw->writeAttribute('state', 'frozen');
        $xw->endElement();
        $xw->endElement();
        $xw->endElement();

        $xw->startElement('cols');
        foreach ($widths as $c => $w) {
            $xw->startElement('col');
            $xw->writeAttribute('min', (string) ($c + 1));
            $xw->writeAttribute('max', (string) ($c + 1));
            $xw->writeAttribute('width', (string) $w);
            $xw->writeAttribute('customWidth', '1');
            $xw->endElement();
        }
        $xw->endElement();

        $xw->startElement('sheetData');
        foreach ($rows as $rIdx => $row) {
            $rNum = $rIdx + 1;
            $rowStyle = $styles[$rNum] ?? 0;
            $xw->startElement('row');
            $xw->writeAttribute('r', (string) $rNum);

            foreach ($row as $cIdx => $val) {
                $ref = $this->colLetter($cIdx) . $rNum;
                $xw->startElement('c');
                $xw->writeAttribute('r', $ref);
                if ($rowStyle > 0) {
                    $xw->writeAttribute('s', (string) $rowStyle);
                }

                if (is_int($val) || is_float($val)) {
                    $xw->writeAttribute('t', 'n');
                    $xw->writeElement('v', (string) $val);
                } else {
                    $xw->writeAttribute('t', 'inlineStr');
                    $xw->startElement('is');
                    $xw->writeElement('t', $this->xmlClean((string) $val));
                    $xw->endElement();
                }
                $xw->endElement();
            }

            $xw->endElement();
        }
        $xw->endElement();

        $xw->endElement();

        return $xw->outputMemory();
    }

    private function colLetter(int $index): string
    {
        $letter = '';
        $n = $index + 1;
        while ($n > 0) {
            $mod = ($n - 1) % 26;
            $letter = chr(65 + $mod) . $letter;
            $n = intdiv($n - 1, 26);
        }

        return $letter;
    }

    /** Hapus karakter kontrol XML ilegal agar file .xlsx tidak korup. */
    private function xmlClean(string $text): string
    {
        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text) ?? '';
    }

    private function buildContentTypesXml(int $sheetCount): string
    {
        $sheets = '';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $sheets .= "<Override PartName=\"/xl/worksheets/sheet{$i}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
        }

        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . $sheets
            . '</Types>';
    }

    private function buildRootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private function buildWorkbookXml(array $sheetNames): string
    {
        $xw = new XMLWriter();
        $xw->openMemory();
        $xw->startDocument('1.0', 'UTF-8');
        $xw->startElement('workbook');
        $xw->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $xw->writeAttribute('xmlns:r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $xw->startElement('sheets');
        foreach ($sheetNames as $i => $name) {
            $xw->startElement('sheet');
            $xw->writeAttribute('name', $name);
            $xw->writeAttribute('sheetId', (string) ($i + 1));
            $xw->writeAttribute('r:id', 'rId' . ($i + 1));
            $xw->endElement();
        }
        $xw->endElement();
        $xw->endElement();

        return $xw->outputMemory();
    }

    private function buildWorkbookRelsXml(int $sheetCount): string
    {
        $rels = '';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $rels .= "<Relationship Id=\"rId{$i}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet{$i}.xml\"/>";
        }
        $styleId = $sheetCount + 1;
        $rels .= "<Relationship Id=\"rId{$styleId}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles\" Target=\"styles.xml\"/>";

        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $rels
            . '</Relationships>';
    }

    private function buildStylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="3">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="13"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF2563EB"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="3">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="0" fontId="2" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center"/></xf>'
            . '</cellXfs>'
            . '</styleSheet>';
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
