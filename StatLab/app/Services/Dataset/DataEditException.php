<?php

namespace App\Services\Dataset;

use RuntimeException;

/** Perubahan data ditolak. $errors berisi pesan per sel/baris, kuncinya dipakai oleh editor untuk menandai sel. */
final class DataEditException extends RuntimeException
{
    /** @param  array<string, string>  $errors */
    public function __construct(string $message, public readonly array $errors = [], public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}
