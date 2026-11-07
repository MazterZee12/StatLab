<?php

namespace App\Services\Dataset;

use Illuminate\Support\Collection;

/**
 * Menyusun data sesuai daftar variabel terkini (urutan, nama, variabel yang dihapus/ditambah).
 *
 * File yang diunggah tidak pernah diubah. Tiap variabel menyimpan indeks kolomnya di file asli
 * (source_index) dan di file hasil pembersihan (cleaned_index). Variabel baru belum punya indeks,
 * sehingga seluruh selnya kosong. Variabel yang dihapus cukup tidak ikut disusun.
 */
final class ColumnProjector
{
    public const FROM_SOURCE = 'source_index';

    public const FROM_CLEANED = 'cleaned_index';

    public const FROM_EDITED = 'edited_index';

    /**
     * @param  array<int, array<int, string|null>>  $rows
     * @param  Collection<int, \App\Models\DatasetColumn>  $columns  urut berdasarkan position
     * @param  self::FROM_SOURCE|self::FROM_CLEANED|self::FROM_EDITED  $from
     * @return array{headers: array<int, string>, rows: array<int, array<int, string|null>>}
     */
    public function project(array $rows, Collection $columns, string $from = self::FROM_SOURCE): array
    {
        $columns = $columns->sortBy('position')->values();

        $names = [];
        $plans = [];

        foreach ($columns as $column) {
            $names[] = $column->column_name;

            $index = $column->{$from};

            // Angka bersimbol/berpemisah ribuan dirapikan agar bisa dihitung (kecuali Restricted numeric:
            // nol di depan harus tetap utuh).
            $normalize = VariableFormatter::isNumericFamily($column->format_type)
                && $column->format_type !== 'restricted_numeric';

            $plans[] = [$index === null ? null : (int) $index, $normalize];
        }

        $projected = [];

        foreach ($rows as $row) {
            $out = [];

            foreach ($plans as [$index, $normalize]) {
                $cell = $index === null ? '' : ($row[$index] ?? null);

                if ($normalize && $cell !== null && $cell !== '' && ! is_numeric($cell) && ! ColumnProfiler::isMissing($cell)) {
                    $cell = VariableFormatter::normalizeNumber((string) $cell) ?? $cell;
                }

                $out[] = $cell;
            }

            $projected[] = $out;
        }

        return ['headers' => $names, 'rows' => $projected];
    }
}
