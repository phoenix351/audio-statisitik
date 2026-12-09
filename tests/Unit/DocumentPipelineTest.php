<?php

namespace Tests\Unit;

use App\Exceptions\DocumentPipelineException;
use App\Models\Document;
use App\Services\GeminiDocumentService;
use App\Services\PdfPageService;
use App\Services\TextExtractionService;
use App\Services\TextToSpeechService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Tes pipeline dokumen -> audio TANPA database dan TANPA API sungguhan:
 * Http::fake() untuk Gemini, key disuntik lewat subclass.
 */
class DocumentPipelineTest extends TestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = storage_path('app/tmp-pdf/test_' . uniqid());
        @mkdir($this->tmp, 0775, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->tmp . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->tmp);
        parent::tearDown();
    }

    // ------------------------------------------------------------ helpers

    /** PDF minimal tanpa kompresi dengan $n halaman. */
    private function makePdf(int $n, string $name): string
    {
        $objs = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];
        $kids = [];
        $num  = 4;
        for ($i = 1; $i <= $n; $i++) {
            $page = $num;
            $cont = $num + 1;
            $num += 2;
            $kids[] = "{$page} 0 R";
            $stream = "BT /F1 12 Tf 50 750 Td (Ini adalah teks uji halaman nomor {$i} dari dokumen statistik Sulawesi Utara tahun 2025 yang cukup panjang untuk diekstrak) Tj ET";
            $objs[$page] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents {$cont} 0 R /Resources << /Font << /F1 3 0 R >> >> >>";
            $objs[$cont] = '<< /Length ' . strlen($stream) . " >>\nstream\n{$stream}\nendstream";
        }
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . "] /Count {$n} >>";
        ksort($objs);

        $pdf = "%PDF-1.4\n";
        $off = [];
        foreach ($objs as $no => $body) {
            $off[$no] = strlen($pdf);
            $pdf .= "{$no} 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($pdf);
        $max  = max(array_keys($objs));
        $pdf .= "xref\n0 " . ($max + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $max; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $off[$i]);
        }
        $pdf .= "trailer\n<< /Size " . ($max + 1) . " /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";

        $path = $this->tmp . '/' . $name;
        file_put_contents($path, $pdf);
        return $path;
    }

    private function doc(?string $description): Document
    {
        return new Document(['title' => 'Uji', 'type' => 'publication', 'year' => 2025, 'description' => $description]);
    }

    private function gemini(): GeminiDocumentService
    {
        return new class(new PdfPageService(), new TextExtractionService()) extends GeminiDocumentService {
            protected function loadKeys(): array
            {
                return ['fake-key-1', 'fake-key-2'];
            }

            public function parse(array $json, string $mode): array
            {
                return $this->parseResponse($json, $mode);
            }
        };
    }

    private function geminiJson(string $script, string $finish = 'STOP'): array
    {
        return [
            'candidates' => [[
                'finishReason' => $finish,
                'content'      => ['parts' => [['text' => json_encode([
                    'script' => $script, 'summary' => 'Ringkasan singkat.', 'key_points' => ['a', 'b', 'c'],
                ])]]],
            ]],
            'usageMetadata' => ['promptTokenCount' => 1234, 'candidatesTokenCount' => 700],
        ];
    }

    private function words(int $n): string
    {
        return trim(str_repeat('data statistik. ', (int) ceil($n / 2)));
    }

    // ------------------------------------------------------------ 1. routing

    public function test_page_count_and_smart_routing(): void
    {
        $p12 = $this->makePdf(12, 't12.pdf');
        $p40 = $this->makePdf(40, 't40.pdf');

        $this->assertSame(12, (new PdfPageService())->countPages($p12));
        $this->assertSame(40, (new PdfPageService())->countPages($p40));

        $g = $this->gemini();

        // ringkas -> PDF utuh
        $plan = $g->planRoute($this->doc(null), $p12);
        $this->assertSame('full_pdf', $plan['mode']);
        $this->assertSame(12, $plan['pages_sent']);

        // tebal + abstrak panjang -> abstrak
        $plan = $g->planRoute($this->doc(str_repeat('abstrak ', 80)), $p40);
        $this->assertSame('abstract', $plan['mode']);
        $this->assertSame(0, $plan['pages_sent']);

        // tebal tanpa abstrak -> 15 halaman pertama (qpdf atau teks smalot)
        $plan = $g->planRoute($this->doc('pendek'), $p40);
        $this->assertContains($plan['mode'], ['pdf_first_pages', 'text_first_pages']);
        $this->assertSame(15, $plan['pages_sent']);
        foreach ($plan['temp_files'] as $f) {
            @unlink($f);
        }
    }

    public function test_unreadable_thick_document_without_abstract_is_not_retryable(): void
    {
        $bad = $this->tmp . '/rusak.pdf';
        file_put_contents($bad, str_repeat('bukan pdf ', 50));

        try {
            $this->gemini()->planRoute($this->doc(null), $bad);
            $this->fail('Harus melempar DocumentPipelineException');
        } catch (DocumentPipelineException $e) {
            $this->assertFalse($e->retryable);
            $this->assertSame('inspect', $e->stage);
        }
    }

    // ------------------------------------------------------------ 2. JSON Gemini

    public function test_parse_response_valid(): void
    {
        $out = $this->gemini()->parse($this->geminiJson($this->words(400)), 'full_pdf');
        $this->assertSame(400, $out['word_count']);
        $this->assertSame(['a', 'b', 'c'], $out['key_points']);
        $this->assertSame(1234, $out['meta']['prompt_tokens']);
    }

    public function test_parse_response_rejects_bad_outputs(): void
    {
        $g = $this->gemini();

        $cases = [
            'max tokens'   => [$this->geminiJson($this->words(400), 'MAX_TOKENS'), 'full_pdf', true],
            'terlalu pendek' => [$this->geminiJson($this->words(50)), 'full_pdf', true],
            'terlalu panjang' => [$this->geminiJson($this->words(900)), 'full_pdf', true],
            'diblokir'     => [['promptFeedback' => ['blockReason' => 'SAFETY']], 'full_pdf', false],
        ];

        foreach ($cases as $name => [$json, $mode, $retryable]) {
            try {
                $g->parse($json, $mode);
                $this->fail("Kasus '{$name}' harus gagal");
            } catch (DocumentPipelineException $e) {
                $this->assertSame($retryable, $e->retryable, $name);
            }
        }

        // mode abstrak boleh lebih pendek (>= 120 kata)
        $this->assertSame(150, $g->parse($this->geminiJson($this->words(150)), 'abstract')['word_count']);
    }

    public function test_generate_audio_script_sends_pdf_and_json_schema(): void
    {
        Http::fake(['*gemini-2.5-flash:generateContent*' => Http::response($this->geminiJson($this->words(400)), 200)]);

        $p12 = $this->makePdf(12, 'a.pdf');
        $out = $this->gemini()->generateAudioScript($this->doc(null), $p12);

        $this->assertSame('full_pdf', $out['meta']['source_mode']);
        $this->assertSame(400, $out['word_count']);

        Http::assertSent(function ($request) {
            $b = $request->data();
            return $request->hasHeader('x-goog-api-key', 'fake-key-1')
                && ($b['generationConfig']['responseMimeType'] ?? null) === 'application/json'
                && ($b['generationConfig']['thinkingConfig']['thinkingBudget'] ?? null) === config('audio_pipeline.gemini.thinking_budget')
                && ($b['contents'][0]['parts'][0]['inlineData']['mimeType'] ?? null) === 'application/pdf'
                && !empty($b['systemInstruction']['parts'][0]['text']);
        });
    }

    public function test_gemini_rotates_key_on_429(): void
    {
        Http::fake(['*gemini-2.5-flash:generateContent*' => Http::sequence()
            ->push(['error' => ['message' => 'quota']], 429)
            ->push($this->geminiJson($this->words(400)), 200)]);

        $out = $this->gemini()->generateAudioScript($this->doc(str_repeat('abstrak ', 80)), $this->makePdf(40, 'b.pdf'));

        $this->assertSame(1, $out['meta']['key_index']);   // pindah ke key ke-2
        $this->assertSame(2, $out['meta']['attempts']);
    }

    // ------------------------------------------------------------ 3. TTS single-shot

    public function test_tts_single_shot_produces_mp3_and_exact_duration(): void
    {
        Storage::fake('documents');

        // 3 detik nada 440Hz, PCM s16le mono 24kHz
        $pcm = '';
        for ($i = 0; $i < 24000 * 3; $i++) {
            $pcm .= pack('v', (int) (sin(2 * M_PI * 440 * $i / 24000) * 12000) & 0xFFFF);
        }
        Http::fake(['*preview-tts*' => Http::response([
            'candidates' => [['content' => ['parts' => [['inlineData' => [
                'mimeType' => 'audio/L16;codec=pcm;rate=24000',
                'data'     => base64_encode($pcm),
            ]]]]]],
        ], 200)]);

        $tts = new class extends TextToSpeechService {
            protected function loadKeys(): array
            {
                return ['fake-key'];
            }
        };

        $res = $tts->generateSingleAudio('Berikut ringkasan data statistik. Angkanya naik.', '99/audio.mp3');

        $this->assertSame('99/audio.mp3', $res['path']);
        $this->assertSame(3, $res['duration']);
        $this->assertSame('audio/mpeg', $res['mime']);
        $this->assertSame(1, $res['attempts']);

        Storage::disk('documents')->assertExists('99/audio.mp3');
        Storage::disk('documents')->assertMissing('99/audio.mp3.part');

        $head = substr(Storage::disk('documents')->get('99/audio.mp3'), 0, 3);
        $this->assertTrue($head === 'ID3' || (ord($head[0]) === 0xFF && (ord($head[1]) & 0xE0) === 0xE0), 'Bukan MP3 valid');
        $this->assertGreaterThan(1000, $res['bytes']);

        // Hanya 1 panggilan API untuk 1 naskah
        Http::assertSentCount(1);
    }

    public function test_tts_fails_without_active_keys_as_non_retryable(): void
    {
        $tts = new class extends TextToSpeechService {
            protected function loadKeys(): array
            {
                return [];
            }
        };

        try {
            $tts->generateSingleAudio('Halo.', '1/audio.mp3');
            $this->fail('Harus gagal');
        } catch (DocumentPipelineException $e) {
            $this->assertFalse($e->retryable);
            $this->assertSame('config', $e->errorType);
        }
    }
}
