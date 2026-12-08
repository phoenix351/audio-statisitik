<?php

namespace App\Services;

use App\Exceptions\DocumentPipelineException;

/**
 * Ekstraksi teks DOC/DOCX saja.
 *
 * Catatan: untuk PDF, pembacaan isi dokumen kini dilakukan secara multimodal
 * oleh GeminiDocumentService (tidak ada parser/qpdf/pdftotext/filter AI per-chunk lagi).
 * Versi lama class ini tersedia di riwayat git.
 */
class TextExtractionService
{
    /**
     * @throws DocumentPipelineException jika dokumen kosong / tidak terbaca
     */
    public function extractDocxText(string $absPath): string
    {
        try {
            $phpWord = \PhpOffice\PhpWord\IOFactory::load($absPath);
        } catch (\Throwable $e) {
            throw new DocumentPipelineException(
                'Gagal membaca dokumen Word: ' . $e->getMessage(),
                'inspect',
                false,
                'unreadable_doc'
            );
        }

        $text = '';
        foreach ($phpWord->getSections() as $section) {
            foreach ($section->getElements() as $element) {
                if (method_exists($element, 'getText')) {
                    $text .= $element->getText() . "\n";
                } elseif (method_exists($element, 'getElements')) {
                    foreach ($element->getElements() as $child) {
                        if (method_exists($child, 'getText')) {
                            $text .= $child->getText() . "\n";
                        }
                    }
                }
            }
        }

        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        if ($text === '') {
            throw new DocumentPipelineException('Dokumen Word kosong.', 'inspect', false, 'empty_doc');
        }

        return $text;
    }
}
