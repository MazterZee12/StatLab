<?php

namespace App\Services\Dataset;

/**
 * Membersihkan dataset: normalisasi spasi, buang baris kosong/duplikat, tangani data kosong.
 */
final class DatasetCleaner
{
    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string|null>>  $rows
     * @param  array<int, string>  $types  assigned_type per indeks kolom (numeric|categorical|date|text)
     * @param  array{trim_whitespace: bool, remove_empty_rows: bool, remove_duplicates: bool, missing_strategy: string, numeric_fill: string}  $options
     * @return array{rows: array<int, array<int, string>>, log: array<string, mixed>}
     */
    public function clean(array $headers, array $rows, array $types, array $options): array
    {
        $before = count($rows);
        $width = count($headers);

        // 1. Normalisasi sel (nilai "NA", "null", "-" dst. dijadikan kosong;
        //    angka pada kolom numerik diseragamkan memakai titik desimal)
        $rows = array_map(function (array $row) use ($options, $types): array {
            foreach ($row as $i => $cell) {
                if (ColumnProfiler::isMissing($cell)) {
                    $row[$i] = '';

                    continue;
                }

                $cell = (string) $cell;

                if ($options['trim_whitespace']) {
                    $cell = trim(preg_replace('/\s+/u', ' ', $cell) ?? $cell);
                }

                if (($types[$i] ?? null) === 'numeric' && ($number = ColumnProfiler::toNumber($cell)) !== null) {
                    $cell = $this->formatNumber($number, 10);
                }

                $row[$i] = $cell;
            }

            return array_values($row);
        }, $rows);

        // 2. Baris kosong total
        $removedEmpty = 0;

        if ($options['remove_empty_rows']) {
            $kept = array_filter($rows, fn (array $row) => array_filter($row, fn (string $c) => $c !== '') !== []);
            $removedEmpty = count($rows) - count($kept);
            $rows = array_values($kept);
        }

        // 3. Duplikat
        $removedDuplicates = 0;

        if ($options['remove_duplicates']) {
            $seen = [];
            $unique = [];

            foreach ($rows as $row) {
                $key = implode("\x1F", $row);

                if (isset($seen[$key])) {
                    continue;
                }

                $seen[$key] = true;
                $unique[] = $row;
            }

            $removedDuplicates = count($rows) - count($unique);
            $rows = $unique;
        }

        // 4. Data kosong
        $droppedMissing = 0;
        $filledByColumn = [];

        if ($options['missing_strategy'] === 'drop_rows') {
            $kept = array_filter($rows, fn (array $row) => ! in_array('', $row, true));
            $droppedMissing = count($rows) - count($kept);
            $rows = array_values($kept);
        } elseif ($options['missing_strategy'] === 'fill') {
            for ($i = 0; $i < $width; $i++) {
                $fillValue = $this->fillValue(array_column($rows, $i), $types[$i] ?? 'text', $options['numeric_fill']);

                if ($fillValue === null) {
                    continue;
                }

                $count = 0;

                foreach ($rows as $r => $row) {
                    if ($row[$i] === '') {
                        $rows[$r][$i] = $fillValue;
                        $count++;
                    }
                }

                if ($count > 0) {
                    $filledByColumn[$headers[$i]] = $count;
                }
            }
        }

        $remainingMissing = 0;

        foreach ($rows as $row) {
            $remainingMissing += count(array_filter($row, fn (string $c) => $c === ''));
        }

        return [
            'rows' => $rows,
            'log' => [
                'cleaned_at' => now()->toDateTimeString(),
                'rows_before' => $before,
                'rows_after' => count($rows),
                'removed_empty_rows' => $removedEmpty,
                'removed_duplicates' => $removedDuplicates,
                'dropped_missing_rows' => $droppedMissing,
                'filled_cells' => array_sum($filledByColumn),
                'filled_by_column' => $filledByColumn,
                'remaining_missing_cells' => $remainingMissing,
                'options' => $options,
            ],
        ];
    }

    /**
     * Menulis hasil bersih sebagai CSV UTF-8 (dengan BOM agar nyaman dibuka di Excel).
     *
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string>>  $rows
     */
    public function writeCsv(string $path, array $headers, array $rows): void
    {
        $handle = fopen($path, 'wb');

        if ($handle === false) {
            throw new DatasetReadException('Gagal menulis file hasil pembersihan.');
        }

        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, $headers, ',', '"', '');

        foreach ($rows as $row) {
            fputcsv($handle, $row, ',', '"', '');
        }

        fclose($handle);
    }

    /** @param  array<int, string>  $column */
    private function fillValue(array $column, string $type, string $numericFill): ?string
    {
        $present = array_values(array_filter($column, fn (string $c) => $c !== ''));

        if ($present === []) {
            return null;
        }

        if ($type === 'numeric') {
            $numbers = array_values(array_filter(array_map(ColumnProfiler::toNumber(...), $present), fn ($n) => $n !== null));

            if ($numbers !== []) {
                $value = $numericFill === 'median' ? $this->median($numbers) : array_sum($numbers) / count($numbers);

                return $this->formatNumber($value, 4);
            }
        }

        // kategorik / teks / tanggal: modus (nilai paling sering muncul)
        $counts = array_count_values(array_map('strval', $present));
        arsort($counts);

        return (string) array_key_first($counts);
    }

    private function formatNumber(float $value, int $decimals): string
    {
        $text = number_format($value, $decimals, '.', '');

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }

    /** @param  array<int, float>  $numbers */
    private function median(array $numbers): float
    {
        sort($numbers);
        $n = count($numbers);
        $middle = intdiv($n, 2);

        return $n % 2 === 0 ? ($numbers[$middle - 1] + $numbers[$middle]) / 2 : $numbers[$middle];
    }
}
