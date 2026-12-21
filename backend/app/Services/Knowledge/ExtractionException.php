<?php

namespace App\Services\Knowledge;

use RuntimeException;

/** Pesannya berbahasa Indonesia dan aman ditampilkan sebagai alasan "gagal diindeks". */
class ExtractionException extends RuntimeException
{
}