<?php

namespace App\Services;

use App\Models\GeminiApiKey;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

class TextExtractionService
{
    protected array $aiApiKeys;
    protected string $aiApiUrl;
    protected int $currentKeyIndex = 0;

    public function __construct()
    {
        // ✅ ambil API key dari DB (yang aktif saja) + cache
        $this->aiApiKeys = Cache::remember('ai_text_api_keys', 3600, function () {
            return GeminiApiKey::query()
                ->where('status', 'active')
                ->orderBy('id')
                ->pluck('api_key')
                ->filter(fn($k) => is_string($k) && trim($k) !== '')
                ->map(fn($k) => trim($k))
                ->values()
                ->all();
        });

        if (empty($this->aiApiKeys)) {
            throw new \Exception("❌ Tidak ada AI_API_KEY terdeteksi di .env");
        }

        $this->aiApiUrl = rtrim(
            config('services.ai.api_url', 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent'),
            '/'
        );
    }

    private function getCurrentApiKey(): string
    {
        return $this->aiApiKeys[$this->currentKeyIndex];
    }

    private function switchApiKey(): void
    {
        $old = $this->currentKeyIndex;

        $this->currentKeyIndex = ($this->currentKeyIndex + 1) % count($this->aiApiKeys);

        // ✅ persist ke cache
        Cache::put('ai_text_current_key_index', $this->currentKeyIndex, 3600);

        Log::warning("🔄 Switching AI API Key {$old} → {$this->currentKeyIndex}");
    }
    private function validateExtractedText(string $text): void
    {
        // Condition 1: Less than 15 characters
        if (strlen(trim($text)) < 15) {

            throw new \Exception("Extracted text is too short to be valid.");
        }

        // Condition 2: Fewer than 5 words (weak sentence)
        $wordCount = str_word_count($text);
        if ($wordCount < 5) {
            throw new \Exception("Extracted text does not contain enough words to form a meaningful sentence.");
        }
    }


    private function writeTempPdf(string $bytes): string
    {
        $dir = storage_path('app/tmp-pdf');
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $path = $dir . '/' . uniqid('pdf_', true) . '.pdf';
        file_put_contents($path, $bytes);
        return $path;
    }
    private function isEncryptedPdf(string $pdfPath): bool
    {
        $p = new Process(['pdfinfo', $pdfPath]);
        $p->setTimeout(30);
        $p->run();

        if (!$p->isSuccessful()) return false;

        return stripos($p->getOutput(), 'Encrypted:') !== false
            && stripos($p->getOutput(), 'Encrypted: yes') !== false;
    }



    private function tryDecryptWithEmptyPassword(string $pdfPath): ?string
    {
        $outPath = $pdfPath . '.decrypted.pdf';
        $qpdf    = $this->bin('qpdf');

        Log::info("🔐 Trying to decrypt PDF with empty password", [
            'qpdf'   => $qpdf,
            'input'  => $pdfPath,
            'output' => $outPath,
            'exists_input' => file_exists($pdfPath),
            'size_input'   => file_exists($pdfPath) ? filesize($pdfPath) : null,
        ]);

        // quick sanity checks
        if (!file_exists($pdfPath) || filesize($pdfPath) === 0) {
            Log::error("❌ Input PDF missing/empty", ['input' => $pdfPath]);
            return null;
        }
        if (!file_exists($qpdf)) {
            Log::error("❌ qpdf binary not found", ['qpdf' => $qpdf]);
            return null;
        }
        if (!is_executable($qpdf)) {
            Log::error("❌ qpdf is not executable (chmod +x?)", ['qpdf' => $qpdf]);
            return null;
        }

        $cmd = [$qpdf, '--password=', '--decrypt', $pdfPath, $outPath];
        $p = new Process($cmd);
        $p->setTimeout(60);              // adjust if needed
        $p->setIdleTimeout(60);          // optional
        // $p->setWorkingDirectory(base_path()); // optional

        try {
            $p->run();
        } catch (\Throwable $e) {
            // This catches low-level process spawn issues
            Log::error("❌ qpdf process crashed / couldn't start", [
                'exception' => $e->getMessage(),
                'qpdf' => $qpdf,
            ]);

            if (file_exists($outPath)) @unlink($outPath);
            return null;
        }

        $exitCode = $p->getExitCode();
        $stdout   = trim($p->getOutput());
        $stderr   = trim($p->getErrorOutput());

        // Log raw results (truncate to keep logs sane)
        Log::info("📦 qpdf result", [
            'exit_code' => $exitCode,
            'successful' => $p->isSuccessful(),
            'stdout'    => mb_substr($stdout, 0, 1000),
            'stderr'    => mb_substr($stderr, 0, 2000),
            'exists_output' => file_exists($outPath),
            'size_output'   => file_exists($outPath) ? filesize($outPath) : null,
        ]);

        // Success path
        if ($p->isSuccessful() && file_exists($outPath) && filesize($outPath) > 0) {
            return $outPath;
        }

        // Helpful hints for common failure causes
        $hint = null;
        $combined = strtolower($stderr . "\n" . $stdout);

        if (str_contains($combined, 'permission denied')) {
            $hint = "Permission denied: pastikan binary qpdf chmod +x dan folder output writable.";
        } elseif (str_contains($combined, 'no such file') || str_contains($combined, 'not found')) {
            $hint = "Binary/dependency not found: cek path qpdf dan 'ldd bin/linux/qpdf' (shared libs missing).";
        } elseif (str_contains($combined, 'error while loading shared libraries')) {
            $hint = "Missing shared library: jalankan 'ldd bin/linux/qpdf' untuk lihat library yang 'not found'.";
        } elseif (str_contains($combined, 'bad decrypt') || str_contains($combined, 'invalid password')) {
            $hint = "PDF butuh password (bukan empty). Kalau yakin no-password, kemungkinan memakai owner encryption tertentu.";
        } elseif (str_contains($combined, 'not a pdf') || str_contains($combined, 'damaged') || str_contains($combined, 'invalid')) {
            $hint = "Input bukan PDF valid / corrupt. Coba pdfinfo atau buka manual.";
        } elseif (str_contains($combined, 'unsupported encryption')) {
            $hint = "Enkripsi tidak didukung oleh qpdf build kamu. Coba upgrade qpdf binary.";
        }

        if ($hint) {
            Log::warning("💡 Decrypt hint", ['hint' => $hint]);
        }

        // Cleanup
        if (file_exists($outPath)) @unlink($outPath);

        return null;
    }

    public function extract(string $fileContent, string $mimeType): string
    {
        try {
            // Check if PDF is password protected before processing
            if ($mimeType === 'application/pdf') {
                $protectionInfo = $this->checkPdfProtection($fileContent);
                if ($protectionInfo['is_protected']) {
                    Log::warning("🔒 Protected PDF detected", $protectionInfo);

                    // Try to handle protected PDF
                    // $rawText = $this->extractRawText($fileContent, $mimeType);
                    $rawText = $this->handleProtectedPdf($fileContent, $protectionInfo);
                } else {
                    $rawText = $this->extractRawText($fileContent, $mimeType);
                }
            } else {
                $rawText = $this->extractRawText($fileContent, $mimeType);
            }

            $this->validateExtractedText($rawText);

            $cleanText = $this->sanitizeText($rawText);
            Log::info('✅ Text extracted successfully', [
                'original_length' => strlen($rawText),
                'cleaned_length' => strlen($cleanText)
            ]);

            return $this->filterImportantText($cleanText);
        } catch (\Exception $e) {
            Log::error('❌ Text extraction failed: ' . $e->getMessage());
            throw $e;
        }
    }
    public function extractFromPath(string $absolutePath, string $mimeType): string
    {
        // If your low-level extractors can read paths directly, use them.
        // If they require content, read in chunks or to temp.
        $content = file_get_contents($absolutePath); // OK for moderate files
        // For really huge files, switch to streams (see extractFromStream)
        return $this->extract($content, $mimeType);
    }

    /**
     * Most memory-friendly: accept a stream resource.
     * @param resource $stream
     */
    public function extractFromStream($stream, string $mimeType): string
    {
        if (!is_resource($stream)) {
            throw new \InvalidArgumentException('Stream is not a valid resource');
        }

        // If your libs need a file path, write stream to a temp file safely:
        $tmp = tmpfile();
        $meta = stream_get_meta_data($tmp);
        $tmpPath = $meta['uri'];

        // Copy stream → temp file in chunks
        stream_copy_to_stream($stream, $tmp);

        // Now reuse the path-based flow
        try {
            return $this->extractFromPath($tmpPath, $mimeType);
        } finally {
            // tmpfile(ex) auto-deletes on fclose
            fclose($tmp);
        }
    }

    private function checkPdfProtection(string $fileContent): array
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'pdf_check_');
        file_put_contents($tempFile, $fileContent);

        try {
            // Method 1: Try with PdfParser to detect protection
            try {
                $parser = new \Smalot\PdfParser\Parser();
                $pdf = $parser->parseFile($tempFile);
                $text = $pdf->getText();

                // If we get here without exception, PDF is not protected
                unlink($tempFile);
                return [
                    'is_protected' => false,
                    'protection_type' => 'none',
                    'can_extract_text' => true
                ];
            } catch (\Exception $e) {
                $errorMessage = strtolower($e->getMessage());

                if (
                    strpos($errorMessage, 'secured') !== false ||
                    strpos($errorMessage, 'password') !== false ||
                    strpos($errorMessage, 'encrypted') !== false ||
                    strpos($errorMessage, 'protected') !== false
                ) {

                    // Try to determine protection level
                    $protectionLevel = $this->analyzePdfProtectionLevel($fileContent);

                    unlink($tempFile);
                    return [
                        'is_protected' => true,
                        'protection_type' => $protectionLevel,
                        'can_extract_text' => false,
                        'error_message' => $e->getMessage()
                    ];
                }

                // Other parsing errors
                throw $e;
            }
        } catch (\Exception $e) {
            unlink($tempFile);
            throw $e;
        }
    }

    private function analyzePdfProtectionLevel(string $fileContent): string
    {
        // Check for common PDF security markers in the raw content
        $content = substr($fileContent, 0, 10000); // Check first 10KB

        if (strpos($content, '/Encrypt') !== false) {
            if (strpos($content, '/V 1') !== false) {
                return 'rc4_40bit';
            } elseif (strpos($content, '/V 2') !== false) {
                return 'rc4_128bit';
            } elseif (strpos($content, '/V 4') !== false) {
                return 'aes_128bit';
            } elseif (strpos($content, '/V 5') !== false) {
                return 'aes_256bit';
            }
            return 'encrypted_unknown';
        }

        return 'permission_restricted';
    }

    private function handleProtectedPdf(string $fileContent, array $protectionInfo): string
    {
        Log::info("🔓 Attempting to handle protected PDF", $protectionInfo);

        $tempPdfPath = $this->writeTempPdf($fileContent);

        try {
            $decryptedPdfPath = $this->tryDecryptWithEmptyPassword($tempPdfPath);

            if ($decryptedPdfPath !== null) {
                Log::info("🔑 PDF decrypted with empty password");

                // ✅ Extract TEXT from decrypted PDF (bukan return bytes)
                $decryptedBytes = file_get_contents($decryptedPdfPath);
                @unlink($decryptedPdfPath);

                return $this->extractFromPdf($decryptedBytes);
            }

            Log::info("❌ PDF could not be decrypted with empty password, try poppler directly");
            return $this->extractWithPoppler($fileContent);
        } finally {
            @unlink($tempPdfPath);
        }
    }


    private function extractTextWithOcr(string $fileContent): string
    {
        // This would require Tesseract OCR and ImageMagick
        // For now, throw exception with suggestion
        throw new \Exception("OCR extraction not implemented yet");
    }

    private function extractWithAlternativeLibraries(string $fileContent): string
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'pdf_alt_');
        file_put_contents($tempFile, $fileContent);

        try {
            // Try with TCPDF Parser (if available)
            if (class_exists('\TCPDF_PARSER')) {
                $parser = new \TCPDF_PARSER($tempFile);
                $text = $parser->getText();
                unlink($tempFile);
                return $text;
            }

            // Try with other methods...
            throw new \Exception("No alternative PDF libraries available");
        } catch (\Exception $e) {
            unlink($tempFile);
            throw $e;
        }
    }

    private function extractWithExternalTools(string $fileContent): string
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'pdf_ext_');
        file_put_contents($tempFile, $fileContent);

        try {
            // Try with pdftotext (if available)
            $output = shell_exec("pdftotext \"$tempFile\" - 2>&1");

            if ($output && !empty(trim($output)) && strpos($output, 'Error') === false) {
                unlink($tempFile);
                return $output;
            }

            // Try with other command-line tools
            $output = shell_exec("pdftk \"$tempFile\" output - uncompress 2>&1");

            if ($output && !empty(trim($output)) && strpos($output, 'Error') === false) {
                unlink($tempFile);
                // Would need additional processing here
                return $this->extractTextFromUncompressedPdf($output);
            }

            throw new \Exception("External tools failed or not available");
        } catch (\Exception $e) {
            unlink($tempFile);
            throw $e;
        }
    }

    private function extractTextFromUncompressedPdf(string $content): string
    {
        // Basic text extraction from uncompressed PDF content
        // This is a simplified approach
        $text = '';

        // Extract text between BT and ET markers
        preg_match_all('/BT\s+(.*?)\s+ET/s', $content, $matches);

        foreach ($matches[1] as $textBlock) {
            // Extract strings in parentheses
            preg_match_all('/\((.*?)\)/', $textBlock, $stringMatches);
            foreach ($stringMatches[1] as $string) {
                $text .= $string . ' ';
            }
        }

        return trim($text);
    }

    private function generateUserFriendlyError(array $protectionInfo): string
    {
        $baseMessage = "Dokumen PDF yang Anda upload memiliki proteksi keamanan dan tidak dapat diproses secara otomatis.";

        $suggestions = [
            "📝 **Solusi yang disarankan:**",
            "1. **Hapus proteksi PDF** menggunakan software seperti:",
            "   • Adobe Acrobat (Remove Security)",
            "   • PDFtk (command line tool)",
            "   • SmallPDF.com (online tool)",
            "   • ILovePDF.com (online tool)",
            "",
            "2. **Atau konversi ke format lain:**",
            "   • Export sebagai Word (.docx) lalu upload",
            "   • Print to PDF tanpa security",
            "   • Scan ulang sebagai PDF biasa",
            "",
            "3. **Atau hubungi admin** untuk bantuan manual processing"
        ];

        if ($protectionInfo['protection_type'] === 'permission_restricted') {
            $suggestions[] = "";
            $suggestions[] = "ℹ️ **Info:** PDF ini memiliki pembatasan permission tetapi mungkin bisa dibuka. Coba cara di atas.";
        } elseif (strpos($protectionInfo['protection_type'], 'encrypted') !== false) {
            $suggestions[] = "";
            $suggestions[] = "🔐 **Info:** PDF ini terenkripsi dengan password. Pastikan untuk menghapus password terlebih dahulu.";
        }

        return $baseMessage . "\n\n" . implode("\n", $suggestions);
    }

    private function extractRawText(string $fileContent, string $mimeType): string
    {
        switch ($mimeType) {
            case 'application/pdf':
                return $this->extractFromPdf($fileContent);
            case 'application/msword':
            case 'application/vnd.openxmlformats-officedocument.wordprocessingml.document':
                return $this->extractFromDoc($fileContent);
            default:
                throw new \Exception('Unsupported file format: ' . $mimeType);
        }
    }

    private function extractWithPoppler(string $fileContent): string
    {
        $tempPdf = tempnam(sys_get_temp_dir(), 'pdf_');
        file_put_contents($tempPdf, $fileContent);

        $p = new Process(['pdftotext', '-enc', 'UTF-8', '-layout', $tempPdf, '-']);
        $p->setTimeout(60);
        $p->run();

        @unlink($tempPdf);

        if (!$p->isSuccessful()) {
            throw new \Exception("pdftotext gagal: " . $p->getErrorOutput());
        }

        return $this->sanitizeText($p->getOutput());
    }
    private function bin(string $name): string
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return base_path("bin/win/bin/{$name}.exe");
        }
        return base_path("bin/linux/{$name}");
    }

    private function extractFromPdf(string $fileContent): string
    {
        // Validasi PDF
        if (substr($fileContent, 0, 4) !== '%PDF') {
            throw new \Exception("File bukan PDF yang valid");
        }

        $tempFile = tempnam(sys_get_temp_dir(), 'pdf_');
        file_put_contents($tempFile, $fileContent);

        try {
            // 1) DETECT ENCRYPTION ------------------------------------------
            $header = file_get_contents($tempFile, false, null, 0, 4096);
            if (strpos($header, '/Encrypt') !== false) {
                // langsung gunakan fallback karena Smalot tidak bisa
                unlink($tempFile);
                return $this->extractWithPoppler($fileContent);
            }

            // 2) TRY NORMAL SMALOT PARSER ----------------------------------
            $parser = new \Smalot\PdfParser\Parser();
            $pdf = $parser->parseFile($tempFile);
            $text = trim($pdf->getText());

            unlink($tempFile);

            // Smalot returns "" for encrypted PDFs => fallback
            if ($text === '') {
                return $this->extractWithPoppler($fileContent);
            }

            return $this->sanitizeText($text);
        } catch (\Exception $e) {
            unlink($tempFile);

            // Fallback for any failure
            Log::warning("⚠️ Smalot PDF parsing failed: " . $e->getMessage());
            return $this->extractWithPoppler($fileContent);
        }
    }


    private function tryAlternativePdfExtraction(string $fileContent): string
    {
        // Metode cadangan menggunakan command line tools
        $tempFile = tempnam(sys_get_temp_dir(), 'pdf_alt_');
        file_put_contents($tempFile, $fileContent);

        try {
            // Coba pdftotext jika tersedia
            $output = shell_exec("pdftotext '$tempFile' - 2>/dev/null");
            if (!empty($output)) {
                unlink($tempFile);
                return $this->sanitizeText($output);
            }

            unlink($tempFile);
            throw new \Exception("Alternatif PDF extraction juga gagal");
        } catch (\Exception $e) {
            unlink($tempFile);
            throw $e;
        }
    }

    private function extractFromDoc(string $fileContent): string
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'doc_extract_');
        file_put_contents($tempFile, $fileContent);

        try {
            $phpWord = \PhpOffice\PhpWord\IOFactory::load($tempFile);
            $text = '';

            foreach ($phpWord->getSections() as $section) {
                foreach ($section->getElements() as $element) {
                    if (method_exists($element, 'getText')) {
                        $text .= $element->getText() . "\n";
                    } elseif (method_exists($element, 'getElements')) {
                        foreach ($element->getElements() as $childElement) {
                            if (method_exists($childElement, 'getText')) {
                                $text .= $childElement->getText() . "\n";
                            }
                        }
                    }
                }
            }

            unlink($tempFile);

            if (empty(trim($text))) {
                throw new \Exception("Document appears to be empty");
            }

            return $text;
        } catch (\Exception $e) {
            unlink($tempFile);
            throw new \Exception('Failed to extract text from DOC: ' . $e->getMessage());
        }
    }

    private function sanitizeText(string $text): string
    {
        Log::info('🧹 Starting text sanitization', ['original_length' => strlen($text)]);

        // Detect encoding and convert to UTF-8
        $encoding = mb_detect_encoding($text, ['UTF-8', 'Windows-1252', 'ISO-8859-1'], true);

        if ($encoding && $encoding !== 'UTF-8') {
            $text = mb_convert_encoding($text, 'UTF-8', $encoding);
        }

        // Force ke UTF-8
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        $text = iconv('UTF-8', 'UTF-8//IGNORE', $text);
        // Hapus byte invalid yang nyasar (misalnya \xE2 sendirian)
        $text = preg_replace('/[\xC0-\xDF](?![\x80-\xBF])/', '', $text); // potongan 2-byte invalid
        $text = preg_replace('/[\xE0-\xEF](?!([\x80-\xBF]{2}))/', '', $text); // potongan 3-byte invalid
        $text = preg_replace('/[\xF0-\xF7](?!([\x80-\xBF]{3}))/', '', $text); // potongan 4-byte invalid

        // Remove invalid UTF-8 replacement chars (�) and control characters (except \n, \t)
        $text = preg_replace('/\xEF\xBF\xBD/u', '', $text); // hapus � (U+FFFD)
        $text = preg_replace('/[\x00-\x08\x0B-\x0C\x0E-\x1F\x7F]/', '', $text);
        $text = preg_replace('/[\x00-\x1F\x7F]/u', '', $text);

        // Normalize whitespace
        $text = preg_replace('/\r\n?/', "\n", $text);     // CRLF → LF
        $text = preg_replace('/[ \t]+/', ' ', $text);     // tab/space berlebih → 1 spasi
        $text = preg_replace('/\n{3,}/', "\n\n", $text);  // lebih dari 2 newline → 2 newline

        $isValidUtf8 = mb_check_encoding($text, 'UTF-8');
        Log::info('✅ Text sanitization completed', [
            'cleaned_length' => strlen($text),
            'is_valid_utf8' => $isValidUtf8
        ]);

        return trim($text);
    }

    private function filterImportantText(string $rawText): string
    {
        if (!empty($this->aiApiKeys)) {
            try {
                return $this->aiFilterText($rawText);
            } catch (\Exception $e) {
                Log::warning('⚠️ AI text filtering failed, using basic cleaning: ' . $e->getMessage());
            }
        }
        return $this->basicTextCleaning($rawText);
    }

    private function aiFilterText(string $rawText): string
    {
        $chunks = $this->splitTextIntoChunks($rawText, 3000);
        $filteredChunks = [];

        Log::info('🤖 Starting AI text filtering', [
            'raw_length' => strlen($rawText),
            'chunks_count' => count($chunks)
        ]);

        foreach ($chunks as $i => $chunk) {
            $attempts = 0;
            $maxAttempts = count($this->aiApiKeys);

            while ($attempts < $maxAttempts) {
                $apiKey = $this->getCurrentApiKey();
                Log::debug("📤 Sending chunk {$i} to Gemini (API Key {$this->currentKeyIndex})");

                $prompt = "Saya akan memberikan teks mentah dari dokumen statistik BPS yang mungkin berisi header, footer, nomor halaman, daftar isi, daftar tabel, daftar lampiran, gambar, infografis, dan tabel data numerik.
                
                Tugas Anda: Ekstrak SELURUH teks PARAGRAF UTAMA dengan mempertahankan struktur dan isi kalimat PERSIS seperti aslinya.
                ➤ Pertahankan urutan paragraf sesuai aslinya. Jangan melakukan parafrasa, ringkasan, atau perubahan susunan kalimat.

                INSTRUKSI:
                1. Abaikan header, footer, nomor halaman, dan metadata dokumen
                2. Abaikan daftar isi, daftar tabel, daftar lampiran, dan daftar gambar
                3. Abaikan tabel-tabel yang hanya berisi angka/statistik tanpa penjelasan
                4. Abaikan keterangan atau footer pada tabel
                5. Hapus semua elemen visual: gambar, infografis, diagram, dan ilustrasi.
                6. Pastikan hasil cocok untuk konversi text-to-speech (mudah dibaca). Namun jangan mengubah struktur kalimat asli
                7. Hapus karakter khusus yang tidak perlu.";

                try {
                    $response = Http::timeout(10)
                        ->retry(2, 1000)
                        ->withHeaders([
                            'Content-Type'   => 'application/json',
                            'x-goog-api-key' => $apiKey,
                        ])
                        ->post($this->aiApiUrl, [
                            'contents' => [
                                [
                                    'parts' => [
                                        ['text' => $prompt], // instruksi
                                        ['text' => $chunk],  // teks hasil ekstraksi
                                    ],
                                ],
                            ],
                            'generationConfig' => [
                                'temperature'     => 0.1,
                                'maxOutputTokens' => 2048,
                            ],
                        ]);

                    if ($response->successful()) {
                        $data  = $response->json();
                        $parts = $data['candidates'][0]['content']['parts'] ?? [];

                        $texts = [];
                        foreach ($parts as $p) {
                            if (isset($p['text'])) {
                                $texts[] = $p['text'];
                            }
                        }

                        $filteredText = trim(implode("\n", $texts));
                        $filteredChunks[] = $filteredText !== ''
                            ? $filteredText
                            : $this->basicTextCleaning($chunk);

                        break;
                    }

                    // ❌ response tapi status error
                    Log::warning('⚠️ Gemini response failed', [
                        'chunk_index' => $i,
                        'status'      => $response->status(),
                        'body'        => substr($response->body(), 0, 500),
                    ]);

                    if (in_array($response->status(), [400, 403, 429])) {
                        $this->switchApiKey();
                        $attempts++;
                        continue;
                    }

                    $filteredChunks[] = $this->basicTextCleaning($chunk);
                    break;
                } catch (\Throwable $e) {
                    Log::warning("⚠️ AI filtering error for chunk {$i}", [
                        'error' => $e->getMessage(),
                    ]);

                    $this->switchApiKey(); // optional tapi sangat disarankan
                    $filteredChunks[] = $this->basicTextCleaning($chunk);
                    break;
                }


                $attempts++;
            }

            usleep(500000); // 0.5 second delay between chunks
        }

        $finalText = implode("\n\n", $filteredChunks);
        Log::info('✅ AI text filtering completed', [
            'final_length' => strlen($finalText),
            'chunks_processed' => count($filteredChunks)
        ]);

        return $finalText;
    }

    private function splitTextIntoChunks(string $text, int $maxLength): array
    {
        $sentences = preg_split('/(?<=[\.!?])\s+/', $text, -1, PREG_SPLIT_NO_EMPTY);
        $chunks = [];
        $current = '';

        foreach ($sentences as $s) {
            if (strlen($current . $s) <= $maxLength) {
                $current .= $s . ' ';
            } else {
                if ($current !== '') $chunks[] = trim($current);
                $current = $s . ' ';
            }
        }
        if ($current !== '') $chunks[] = trim($current);

        return $chunks ?: [$text];
    }

    private function basicTextCleaning(string $text): string
    {
        // Remove page numbers and headers
        $text = preg_replace('/\s+/', ' ', $text);
        $text = preg_replace('/\bHalaman \d+\b/i', '', $text);
        $text = preg_replace('/\b\d+\s*$/m', '', $text);

        // Remove long numeric sequences (likely tables)
        $text = preg_replace('/(\d+[\s,\.]+){4,}/', '', $text);

        // Remove BPS headers/footers
        $text = preg_replace('/\b(BPS|Badan Pusat Statistik|Sulawesi Utara|SULUT)\s+(Provinsi|Province)?\s*\d*/i', '', $text);

        // Remove ISBN/ISSN
        $text = preg_replace('/\b(ISBN|ISSN)\s*:?\s*[\d\-X]+/i', '', $text);

        // Remove email and URLs
        $text = preg_replace('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', '', $text);
        $text = preg_replace('/https?:\/\/[^\s]+/', '', $text);

        // Remove repeated words
        $text = preg_replace('/\b(\w+)\s+\1\b/i', '$1', $text);

        // Clean up excessive dots and spaces
        $text = preg_replace('/\.{3,}/', '...', $text);
        $text = preg_replace('/\s+/', ' ', $text);

        return trim($text);
    }
}
