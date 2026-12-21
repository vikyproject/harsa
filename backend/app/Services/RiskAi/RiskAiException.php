<?php

namespace App\Services\RiskAi;

use RuntimeException;

/** Galat yang aman ditampilkan ke pengguna, dengan kode HTTP yang sesuai. */
class RiskAiException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422, public readonly ?int $retryAfter = null)
    {
        parent::__construct($message);
    }
}