<?php

namespace App\Services\Dataset;

use App\Models\Dataset;
use Illuminate\Support\Facades\Storage;

/** Membaca versi aktif dataset: hasil bersih bila ada, jika tidak file asli. */
final class DatasetLoader
{
    public function __construct(private readonly DatasetReader $reader) {}

    /**
     * @return array{headers: array<int, string>, rows: array<int, array<int, string|null>>}
     */
    public function load(Dataset $dataset, ?int $limit = null): array
    {
        $disk = Storage::disk('local');

        if ($dataset->cleaned_path && $disk->exists($dataset->cleaned_path)) {
            return $this->reader->read($disk->path($dataset->cleaned_path), 'csv', limit: $limit, encoding: 'UTF-8', delimiter: ',');
        }

        return $this->reader->read(
            $disk->path($dataset->stored_path),
            $dataset->file_format,
            sheet: $dataset->sheet_name,
            limit: $limit,
            encoding: $dataset->encoding,
            delimiter: $dataset->delimiter,
        );
    }
}
