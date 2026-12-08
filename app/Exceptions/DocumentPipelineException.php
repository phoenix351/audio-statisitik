<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Exception terstruktur untuk pipeline dokumen -> audio.
 * - retryable=false  => dokumen langsung ditandai failed (tanpa retry).
 * - retryable=true   => dibiarkan naik agar queue Laravel melakukan retry/backoff.
 */
class DocumentPipelineException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $stage,              // download|inspect|gemini|tts|save|quota
        public readonly bool $retryable = true,
        public readonly ?string $errorType = null   // mis. quota, config, blocked, unreadable_pdf
    ) {
        parent::__construct($message);
    }
}
