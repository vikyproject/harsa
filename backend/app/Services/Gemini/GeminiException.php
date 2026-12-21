<?php

namespace App\Services\Gemini;

use RuntimeException;
use Throwable;

class GeminiException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $status = null,
        /** Layak dicoba lagi nanti (batas laju, gangguan sementara, koneksi). */
        public readonly bool $retryable = false,
        /** Pesan asli dari Google, untuk catatan teknis. Jangan ditampilkan ke pengguna biasa. */
        public readonly ?string $detail = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}