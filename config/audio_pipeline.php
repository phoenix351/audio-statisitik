<?php

/*
|--------------------------------------------------------------------------
| Pipeline Dokumen BPS -> Audio
|--------------------------------------------------------------------------
| PDF -> Gemini 2.5 Flash (multimodal, JSON) -> naskah lisan
|     -> Gemini TTS (single-shot, PCM) -> 1x encode MP3 -> documents/{id}/audio.mp3
*/

return [
    'routing' => [
        'max_full_pages'     => (int) env('PIPE_MAX_FULL_PAGES', 25),   // <= ini: kirim PDF utuh
        'slice_pages'        => (int) env('PIPE_SLICE_PAGES', 15),      // dokumen tebal tanpa abstrak
        'min_abstract_chars' => (int) env('PIPE_MIN_ABSTRACT', 400),
        'max_inline_mb'      => (int) env('PIPE_MAX_INLINE_MB', 12),    // base64 (+33%) harus < 20MB
        'max_docx_chars'     => 40000,
    ],

    'gemini' => [
        'model'         => env('GEMINI_DOCUMENT_MODEL', 'gemini-2.5-flash'),
        'base_url'      => 'https://generativelanguage.googleapis.com/v1beta/models',
        'timeout'       => 180,
        'temperature'   => 0.4,
        'max_output'      => 8192,
        'thinking_budget' => (int) env('GEMINI_THINKING_BUDGET', 1024),
        'key_cache_ttl'   => 300,
    ],

    'script' => [
        'min_words_pdf'      => (int) env('PIPE_MIN_WORDS_PDF', 120),  // validasi (target prompt 350-450, aman untuk dokumen ringkas)
        'max_words'          => 550,
        'min_words_abstract' => 100,  // abstrak pendek -> naskah boleh lebih pendek
    ],

    'tts' => [
        'url'       => env('GEMINI_TTS_URL', 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash-preview-tts:generateContent'),
        'voice'     => env('GEMINI_TTS_VOICE', 'Kore'),
        'max_chars' => 4500,          // batas aman satu request
        'timeout'   => 180,
        'bitrate'   => '64k',
        'pcm_rate'  => 24000,         // Gemini TTS: PCM s16le mono 24 kHz
        'key_cache_ttl' => 300,
    ],

    // Kandidat path ffmpeg (opsional). Selain ini dicari di bin/ffmpeg.exe, bin/linux/ffmpeg, lalu PATH.
    'ffmpeg_candidates' => array_values(array_filter([
        env('AUDIO_FFMPEG_BIN'),
        env('FFMPEG_BIN'),
        env('FFMPEG_PATH'),
    ])),
    'qpdf_bin'    => env('QPDF_BIN'),
    'http_verify' => (bool) env('HTTP_VERIFY_SSL', true),
    'cleanup_bps_pdf_after_audio' => (bool) env('PIPE_CLEANUP_BPS_PDF', true),
];
