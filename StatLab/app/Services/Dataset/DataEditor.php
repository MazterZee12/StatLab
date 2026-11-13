<?php

namespace App\Services\Dataset;

use App\Models\Dataset;
use App\Models\DatasetColumn;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Editor data ala "Data View" SPSS: mengganti isi sel, mengosongkan atau mengisi sel kosong,
 * menghapus baris, dan menambah baris baru.
 *
 * File yang diunggah tidak pernah diubah. Hasil edit ditulis ke salinan kerja:
 *  - bila dataset sudah dibersihkan, perubahan ditulis ke file hasil pembersihan (versi aktif);
 *  - jika belum, ke salinan hasil edit (edited_path) yang kemudian dipakai sebagai versi aktif
 *    dan sebagai bahan pembersihan berikutnya.
 *
 * Semua perubahan satu kali simpan diterapkan sekaligus (atomik): bila ada satu sel yang tidak valid,
 * tidak ada yang tersimpan.
 */
final class DataEditor
{
    public const PER_PAGE = 100;

    public const MAX_CELL_LENGTH = 1000;

    public const MAX_CELLS_PER_SAVE = 5000;

    public const MAX_INSERTS_PER_SAVE = 500;

    public const MAX_DELETES_PER_SAVE = 100000;

    public function __construct(
        private readonly DatasetLoader $loader,
        private readonly DatasetCleaner $cleaner,
        private readonly ColumnProfiler $profiler,
    ) {}

    /**
     * Penanda keadaan data + variabel. Editor mengirimnya kembali saat menyimpan; bila berbeda
     * (data/variabel berubah di tab lain), penyimpanan ditolak agar nomor baris dan kolom tidak meleset.
     */
    public function version(Dataset $dataset): string
    {
        $disk = Storage::disk('local');
        $layer = $this->loader->layer($dataset);
        $path = $this->pathFor($dataset, $layer);
        $stamp = $disk->exists($path) ? $disk->lastModified($path).':'.$disk->size($path) : '0';

        $columns = $dataset->columns()->get()
            ->map(fn (DatasetColumn $c) => $c->id.':'.$c->position.':'.$c->column_name.':'.$c->format_type)
            ->implode('|');

        return sha1($layer.'|'.$path.'|'.$stamp.'|'.$columns);
    }

    /**
     * Satu halaman data untuk editor. Kunci array baris = nomor baris sebenarnya (mulai 0) di versi aktif.
     *
     * @return array{headers: array<int, string>, rows: array<int, array<int, string|null>>, total: int, pages: int, page: int}
     */
    public function page(Dataset $dataset, int $page, int $perPage = self::PER_PAGE, bool $onlyMissing = false): array
    {
        $page = max(1, $page);

        if ($onlyMissing) {
            $data = $this->loader->load($dataset);
            $matches = [];

            foreach ($data['rows'] as $index => $row) {
                if ($this->hasMissing($row)) {
                    $matches[$index] = $row;
                }
            }

            $total = count($matches);
            $pages = max(1, (int) ceil($total / $perPage));
            $page = min($page, $pages);
            $rows = array_slice($matches, ($page - 1) * $perPage, $perPage, true);
        } else {
            $total = (int) $dataset->total_rows;
            $pages = max(1, (int) ceil($total / $perPage));
            $page = min($page, $pages);

            // Cukup membaca sampai akhir halaman yang diminta.
            $data = $this->loader->load($dataset, $page * $perPage);
            $rows = array_slice($data['rows'], ($page - 1) * $perPage, $perPage, true);
        }

        return ['headers' => $data['headers'], 'rows' => $rows, 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    /**
     * @param  array<int, array{row: int, col: int, value: ?string}>  $cells  sel yang diganti (nomor baris/kolom mulai 0)
     * @param  array<int, int>  $deletedRows  nomor baris yang dihapus
     * @param  array<int, array{key: string, after: int, values: array<int, ?string>}>  $inserts  baris baru; after = nomor baris
     *                                                                                          tempat baris disisipkan di bawahnya (-1 = paling atas)
     * @return array{updated_cells: int, filled_cells: int, deleted_rows: int, inserted_rows: int, rows_after: int}
     *
     * @throws DataEditException
     */
    public function apply(Dataset $dataset, string $version, array $cells, array $deletedRows, array $inserts): array
    {
        if (! hash_equals($this->version($dataset), $version)) {
            throw new DataEditException('Data atau variabel sudah berubah sejak halaman ini dibuka. Muat ulang halaman lalu ulangi perubahan.', [], 409);
        }

        if (count($cells) > self::MAX_CELLS_PER_SAVE) {
            throw new DataEditException('Terlalu banyak sel diubah sekaligus (maks. '.number_format(self::MAX_CELLS_PER_SAVE).'). Simpan bertahap.');
        }

        if (count($inserts) > self::MAX_INSERTS_PER_SAVE) {
            throw new DataEditException('Terlalu banyak baris baru sekaligus (maks. '.self::MAX_INSERTS_PER_SAVE.'). Simpan bertahap.');
        }

        $columns = $dataset->columns()->get()->sortBy('position')->values();
        $dataset->setRelation('columns', $columns);
        $width = $columns->count();

        $data = $this->loader->load($dataset);
        $rows = $data['rows'];
        $total = count($rows);
        $errors = [];

        // --- Hapus baris
        $deleted = [];
        foreach ($deletedRows as $index) {
            if (is_int($index) && $index >= 0 && $index < $total) {
                $deleted[$index] = true;
            } else {
                $errors['row:'.(is_scalar($index) ? $index : '?')] = 'Baris tidak ditemukan.';
            }
        }

        // --- Ganti sel
        $edits = [];
        $filled = 0;
        $updated = 0;

        foreach ($cells as $cell) {
            $r = $cell['row'];
            $c = $cell['col'];
            $key = "cell:{$r}:{$c}";

            if ($r < 0 || $r >= $total || $c < 0 || $c >= $width) {
                $errors[$key] = 'Sel tidak ditemukan.';

                continue;
            }

            if (isset($deleted[$r])) {
                continue; // barisnya dihapus, perubahan selnya tidak relevan
            }

            [$value, $error] = $this->check((string) ($cell['value'] ?? ''), $columns[$c]);

            if ($error !== null) {
                $errors[$key] = $error;

                continue;
            }

            $old = (string) ($rows[$r][$c] ?? '');

            if (trim($old) === $value) {
                continue; // tidak ada perubahan nyata
            }

            $edits[$r][$c] = $value;
            $updated++;

            if (ColumnProfiler::isMissing($old) && ! ColumnProfiler::isMissing($value)) {
                $filled++;
            }
        }

        // --- Baris baru
        $insertAfter = [];
        $inserted = 0;

        foreach ($inserts as $insert) {
            $after = $insert['after'];

            if ($after < -1 || $after >= $total) {
                $errors['new:'.$insert['key']] = 'Posisi baris baru tidak valid.';

                continue;
            }

            $newRow = array_fill(0, $width, '');
            $rowHasError = false;

            foreach ($insert['values'] as $c => $raw) {
                $c = (int) $c;

                if ($c < 0 || $c >= $width) {
                    continue;
                }

                [$value, $error] = $this->check((string) ($raw ?? ''), $columns[$c]);

                if ($error !== null) {
                    $errors['new:'.$insert['key'].':'.$c] = $error;
                    $rowHasError = true;

                    continue;
                }

                $newRow[$c] = $value;
            }

            if ($rowHasError || $this->isBlank($newRow)) {
                continue; // baris yang sama sekali kosong diabaikan
            }

            $insertAfter[$after][] = $newRow;
            $inserted++;
        }

        if ($errors !== []) {
            throw new DataEditException('Ada isian yang tidak valid. Perbaiki sel yang ditandai merah, lalu simpan lagi.', $errors);
        }

        $summary = [
            'updated_cells' => $updated,
            'filled_cells' => $filled,
            'deleted_rows' => count($deleted),
            'inserted_rows' => $inserted,
            'rows_after' => $total - count($deleted) + $inserted,
        ];

        if ($updated === 0 && $deleted === [] && $inserted === 0) {
            return $summary; // tidak ada yang perlu ditulis
        }

        if ($summary['rows_after'] < 1) {
            throw new DataEditException('Tidak boleh menghapus semua baris. Hapus dataset bila memang tidak diperlukan.');
        }

        if ($summary['rows_after'] > DatasetReader::MAX_ROWS) {
            throw new DataEditException('Dataset akan melebihi batas '.number_format(DatasetReader::MAX_ROWS).' baris.');
        }

        // --- Susun baris hasil
        $out = [];

        foreach ($insertAfter[-1] ?? [] as $newRow) {
            $out[] = $newRow;
        }

        foreach ($rows as $index => $row) {
            if (! isset($deleted[$index])) {
                $row = array_map(fn ($cell) => $cell ?? '', array_pad($row, $width, ''));

                foreach ($edits[$index] ?? [] as $c => $value) {
                    $row[$c] = $value;
                }

                $out[] = $row;
            }

            foreach ($insertAfter[$index] ?? [] as $newRow) {
                $out[] = $newRow;
            }
        }

        $this->persist($dataset, $columns->all(), $data['headers'], $out);

        return $summary;
    }

    /** Ringkasan satu baris untuk riwayat aktivitas. */
    public static function describe(array $summary): string
    {
        $parts = [];

        if ($summary['updated_cells'] > 0) {
            $parts[] = number_format($summary['updated_cells']).' sel diubah';
        }
        if ($summary['filled_cells'] > 0) {
            $parts[] = number_format($summary['filled_cells']).' sel kosong terisi';
        }
        if ($summary['deleted_rows'] > 0) {
            $parts[] = number_format($summary['deleted_rows']).' baris dihapus';
        }
        if ($summary['inserted_rows'] > 0) {
            $parts[] = number_format($summary['inserted_rows']).' baris ditambah';
        }

        return $parts === [] ? 'Tidak ada perubahan' : implode(' · ', $parts);
    }

    // ------------------------------------------------------------------ Internal

    /**
     * Memeriksa dan merapikan isi sel menurut tipe variabel.
     *
     * @return array{0: ?string, 1: ?string}  [nilai tersimpan, pesan galat]
     */
    public function check(string $raw, object $column): array
    {
        $text = trim($raw);

        if (mb_strlen($text) > self::MAX_CELL_LENGTH) {
            return [null, 'Maksimal '.number_format(self::MAX_CELL_LENGTH).' karakter.'];
        }

        if (str_contains($text, "\0")) {
            return [null, 'Karakter tidak valid.'];
        }

        // Kosong, atau penanda data kosong (NA, null, -, ...): disimpan sebagai sel kosong.
        if ($text === '' || ColumnProfiler::isMissing($text)) {
            return ['', null];
        }

        $type = (string) $column->format_type;

        if ($type === 'date') {
            $date = VariableFormatter::parseDate($text);

            return $date === null
                ? [null, 'Tanggal tidak valid. Contoh: 31-12-2026.']
                : [sprintf('%04d-%02d-%02d', $date[0], $date[1], $date[2]), null];
        }

        if ($type === 'restricted_numeric') {
            if (! preg_match('/^\d+$/', $text)) {
                return [null, 'Hanya boleh angka 0-9.'];
            }

            return strlen($text) > (int) $column->width
                ? [null, 'Maksimal '.(int) $column->width.' digit.']
                : [$text, null];
        }

        if (VariableFormatter::isNumericFamily($type)) {
            $number = VariableFormatter::normalizeNumber($text);

            return $number === null ? [null, 'Harus berupa angka.'] : [$number, null];
        }

        return [$text, null];
    }

    /** @param  array<int, string|null>  $row */
    private function hasMissing(array $row): bool
    {
        foreach ($row as $cell) {
            if (ColumnProfiler::isMissing($cell)) {
                return true;
            }
        }

        return false;
    }

    /** @param  array<int, string>  $row */
    private function isBlank(array $row): bool
    {
        foreach ($row as $cell) {
            if ($cell !== '') {
                return false;
            }
        }

        return true;
    }

    private function pathFor(Dataset $dataset, string $layer): string
    {
        return match ($layer) {
            DatasetLoader::LAYER_CLEANED => (string) $dataset->cleaned_path,
            DatasetLoader::LAYER_EDITED => (string) $dataset->edited_path,
            default => (string) $dataset->stored_path,
        };
    }

    /**
     * Menulis baris hasil ke file baru dan memperbarui metadata (indeks kolom, jumlah kosong, tipe analisis).
     * File lama dihapus setelah database berhasil diperbarui.
     *
     * @param  array<int, DatasetColumn>  $columns
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string>>  $rows
     */
    private function persist(Dataset $dataset, array $columns, array $headers, array $rows): void
    {
        $disk = Storage::disk('local');
        $cleanedLayer = $this->loader->layer($dataset) === DatasetLoader::LAYER_CLEANED;

        $pathField = $cleanedLayer ? 'cleaned_path' : 'edited_path';
        $indexField = $cleanedLayer ? 'cleaned_index' : 'edited_index';
        $old = $dataset->{$pathField};

        $directory = 'datasets/'.$dataset->user_id;
        $relative = $directory.'/'.($cleanedLayer ? 'cleaned' : 'edited').'_'.$dataset->id
            .'_'.now()->format('YmdHis').'_'.Str::lower(Str::random(5)).'.csv';

        $disk->makeDirectory($directory);
        $this->cleaner->writeCsv($disk->path($relative), $headers, $rows);

        $stats = $this->profiler->profile($headers, $rows);
        $count = count($rows);

        try {
            DB::transaction(function () use ($dataset, $columns, $stats, $relative, $pathField, $indexField, $count) {
                $dataset->update([$pathField => $relative, 'total_rows' => $count]);

                foreach ($columns as $i => $column) {
                    $unique = (int) $stats[$i]['unique_count'];
                    $missing = (int) $stats[$i]['missing_count'];

                    $column->update([
                        $indexField => $i,
                        'missing_count' => $missing,
                        'unique_count' => $unique,
                        'assigned_type' => VariableFormatter::analysisType(
                            $column->format_type, $column->measurement_scale, $unique, max(0, $count - $missing),
                        ),
                    ]);
                }
            });
        } catch (Throwable $e) {
            $disk->delete($relative);

            throw $e;
        }

        if ($old && $old !== $relative) {
            $disk->delete($old);
        }
    }
}
