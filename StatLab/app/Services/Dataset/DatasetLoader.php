<?php

namespace App\Services\Dataset;

use App\Models\Dataset;
use Illuminate\Support\Facades\Storage;

/**
 * Membaca versi aktif dataset. Urutan prioritas (yang paling atas dipakai):
 *   1. hasil pembersihan  (cleaned_path)
 *   2. salinan hasil edit (edited_path)
 *   3. file asli          (stored_path)
 */
final class DatasetLoader
{
    public const LAYER_CLEANED = 'cleaned';

    public const LAYER_EDITED = 'edited';

    public const LAYER_SOURCE = 'source';

    public function __construct(private readonly DatasetReader $reader) {}

    /** Lapisan data yang sedang aktif. */
    public function layer(Dataset $dataset): string
    {
        $disk = Storage::disk('local');

        if ($dataset->cleaned_path && $disk->exists($dataset->cleaned_path)) {
            return self::LAYER_CLEANED;
        }

        if ($dataset->edited_path && $disk->exists($dataset->edited_path)) {
            return self::LAYER_EDITED;
        }

        return self::LAYER_SOURCE;
    }

    /**
     * Header dan baris disusun mengikuti daftar variabel saat ini (nama, urutan, yang dihapus/ditambah),
     * sehingga indeks kolom di baris selalu sama dengan DatasetColumn::position - 1.
     *
     * @return array{headers: array<int, string>, rows: array<int, array<int, string|null>>}
     */
    public function load(Dataset $dataset, ?int $limit = null): array
    {
        $disk = Storage::disk('local');
        $columns = $dataset->relationLoaded('columns') ? $dataset->columns : $dataset->columns()->get();

        $layer = $this->layer($dataset);

        if ($layer === self::LAYER_CLEANED || $layer === self::LAYER_EDITED) {
            $path = $layer === self::LAYER_CLEANED ? $dataset->cleaned_path : $dataset->edited_path;
            $raw = $this->reader->read($disk->path($path), 'csv', limit: $limit, encoding: 'UTF-8', delimiter: ',');
            $from = $layer === self::LAYER_CLEANED ? ColumnProjector::FROM_CLEANED : ColumnProjector::FROM_EDITED;
        } else {
            $raw = $this->reader->read(
                $disk->path($dataset->stored_path),
                $dataset->file_format,
                sheet: $dataset->sheet_name,
                limit: $limit,
                encoding: $dataset->encoding,
                delimiter: $dataset->delimiter,
            );
            $from = ColumnProjector::FROM_SOURCE;
        }

        return (new ColumnProjector)->project($raw['rows'], $columns, $from);
    }

    /**
     * Bahan untuk pembersihan: salinan hasil edit bila ada, jika tidak file asli
     * (hasil pembersihan sebelumnya tidak dipakai, sehingga pembersihan tetap bisa diulang).
     *
     * @return array{headers: array<int, string>, rows: array<int, array<int, string|null>>}
     */
    public function loadCleaningBase(Dataset $dataset): array
    {
        $disk = Storage::disk('local');
        $columns = $dataset->relationLoaded('columns') ? $dataset->columns : $dataset->columns()->get();

        if ($dataset->edited_path && $disk->exists($dataset->edited_path)) {
            $raw = $this->reader->read($disk->path($dataset->edited_path), 'csv', encoding: 'UTF-8', delimiter: ',');
            $from = ColumnProjector::FROM_EDITED;
        } else {
            $raw = $this->reader->read(
                $disk->path($dataset->stored_path),
                $dataset->file_format,
                sheet: $dataset->sheet_name,
                encoding: $dataset->encoding,
                delimiter: $dataset->delimiter,
            );
            $from = ColumnProjector::FROM_SOURCE;
        }

        return (new ColumnProjector)->project($raw['rows'], $columns, $from);
    }
}
