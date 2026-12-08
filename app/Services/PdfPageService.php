<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

/**
 * Utilitas PDF ringan: hitung halaman, potong N halaman pertama, dekripsi (owner-password).
 * Semua metode eksternal (pdfinfo/qpdf) OPSIONAL dan gagal dengan aman -> fallback.
 */
class PdfPageService
{
    private ?string $qpdf = null;
    private bool $qpdfResolved = false;

    /** Jumlah halaman, atau null jika semua metode gagal (pemanggil menganggap "tebal"). */
    public function countPages(string $absPath): ?int
    {
        if (!is_file($absPath)) {
            return null;
        }

        foreach (['viaPdfinfo', 'viaQpdf', 'viaSmalot', 'viaRegex'] as $method) {
            try {
                $n = $this->{$method}($absPath);
                if (is_int($n) && $n > 0) {
                    Log::debug("[PdfPage] {$method} => {$n} halaman");
                    return $n;
                }
            } catch (\Throwable $e) {
                Log::debug("[PdfPage] {$method} gagal: " . $e->getMessage());
            }
        }

        return null;
    }

    /** Path PDF sementara berisi $firstN halaman pertama, atau null jika gagal. */
    public function slice(string $absPath, int $firstN): ?string
    {
        $qpdf = $this->qpdfBinary();
        if (!$qpdf) {
            return null;
        }

        $dir = storage_path('app/tmp-pdf');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $out = $dir . DIRECTORY_SEPARATOR . uniqid('slice_', true) . '.pdf';

        try {
            $p = new Process([$qpdf, '--decrypt', '--empty', '--pages', $absPath, "1-{$firstN}", '--', $out]);
            $p->setTimeout(90);
            $p->run();

            // exit 0 = ok, 3 = ok dengan warning
            $ok = in_array($p->getExitCode(), [0, 3], true) && is_file($out) && filesize($out) > 1024;
            if (!$ok) {
                Log::warning('[PdfPage] qpdf slice gagal', [
                    'exit'   => $p->getExitCode(),
                    'stderr' => mb_substr($p->getErrorOutput(), 0, 300),
                ]);
                @unlink($out);
                return null;
            }

            return $out;
        } catch (\Throwable $e) {
            Log::warning('[PdfPage] qpdf slice exception: ' . $e->getMessage());
            @unlink($out);
            return null;
        }
    }

    /**
     * Path PDF yang aman dikirim ke Gemini.
     * Jika PDF terenkripsi (owner-password) dan qpdf ada -> hasil dekripsi (file sementara).
     * Pemanggil wajib @unlink jika hasil !== $absPath.
     */
    public function decryptIfNeeded(string $absPath): string
    {
        try {
            $size = filesize($absPath);
            if ($size === false || $size < 100) {
                return $absPath;
            }

            $fh = fopen($absPath, 'rb');
            fseek($fh, max(0, $size - 8192));
            $tail = (string) fread($fh, 8192);
            fclose($fh);

            if (!str_contains($tail, '/Encrypt')) {
                return $absPath;
            }

            $qpdf = $this->qpdfBinary();
            if (!$qpdf) {
                return $absPath;
            }

            $dir = storage_path('app/tmp-pdf');
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $out = $dir . DIRECTORY_SEPARATOR . uniqid('dec_', true) . '.pdf';

            $p = new Process([$qpdf, '--decrypt', $absPath, $out]);
            $p->setTimeout(90);
            $p->run();

            if (in_array($p->getExitCode(), [0, 3], true) && is_file($out) && filesize($out) > 1024) {
                return $out;
            }
            @unlink($out);
        } catch (\Throwable $e) {
            Log::debug('[PdfPage] decryptIfNeeded gagal: ' . $e->getMessage());
        }

        return $absPath;
    }

    /** Path binary qpdf yang bisa dipakai, atau null. */
    public function qpdfBinary(): ?string
    {
        if ($this->qpdfResolved) {
            return $this->qpdf;
        }
        $this->qpdfResolved = true;

        $candidates = array_filter([
            config('audio_pipeline.qpdf_bin'),
            PHP_OS_FAMILY === 'Windows' ? base_path('bin/win/bin/qpdf.exe') : base_path('bin/linux/qpdf'),
        ]);

        foreach ($candidates as $path) {
            if (is_file($path) && (PHP_OS_FAMILY === 'Windows' || is_executable($path))) {
                return $this->qpdf = $path;
            }
        }

        // qpdf di PATH?
        try {
            $p = new Process(['qpdf', '--version']);
            $p->setTimeout(10);
            $p->run();
            if ($p->isSuccessful()) {
                return $this->qpdf = 'qpdf';
            }
        } catch (\Throwable $e) {
            // abaikan
        }

        return $this->qpdf = null;
    }

    // ---------------------------------------------------------------- metode hitung halaman

    private function viaPdfinfo(string $path): ?int
    {
        $p = new Process(['pdfinfo', $path]);
        $p->setTimeout(20);
        $p->run();
        if (!$p->isSuccessful()) {
            return null;
        }
        return preg_match('/^Pages:\s+(\d+)/mi', $p->getOutput(), $m) ? (int) $m[1] : null;
    }

    private function viaQpdf(string $path): ?int
    {
        $qpdf = $this->qpdfBinary();
        if (!$qpdf) {
            return null;
        }
        $p = new Process([$qpdf, '--show-npages', $path]);
        $p->setTimeout(30);
        $p->run();
        if (!in_array($p->getExitCode(), [0, 3], true)) {
            return null;
        }
        $n = (int) trim($p->getOutput());
        return $n > 0 ? $n : null;
    }

    private function viaSmalot(string $path): ?int
    {
        if (filesize($path) > 60 * 1024 * 1024) {
            return null;
        }
        $pdf = (new \Smalot\PdfParser\Parser())->parseFile($path);
        $details = $pdf->getDetails();
        $n = $details['Pages'] ?? null;
        return is_numeric($n) ? (int) $n : count($pdf->getPages());
    }

    private function viaRegex(string $path): ?int
    {
        if (filesize($path) > 80 * 1024 * 1024) {
            return null;
        }
        $raw = (string) file_get_contents($path);
        $counts = [];

        if (preg_match_all('#/Type\s*/Pages\b[^>]*?/Count\s+(\d+)#s', $raw, $m1)) {
            $counts = array_merge($counts, array_map('intval', $m1[1]));
        }
        if (preg_match_all('#/Count\s+(\d+)[^>]*?/Type\s*/Pages\b#s', $raw, $m2)) {
            $counts = array_merge($counts, array_map('intval', $m2[1]));
        }

        return $counts ? max($counts) : null;
    }
}
