<?php

namespace App\Services\Dataset;

use RuntimeException;

/**
 * Error yang aman ditampilkan ke pengguna (file rusak, format tidak didukung, dll).
 */
class DatasetReadException extends RuntimeException
{
}
