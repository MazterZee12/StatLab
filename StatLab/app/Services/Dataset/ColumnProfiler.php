<?php

namespace App\Services\Dataset;

/**
 * Mendeteksi tipe data dan menghitung statistik dasar tiap kolom.
 */
final class ColumnProfiler
{
    /** Nilai yang dianggap sebagai "data kosong" (huruf kecil). */
    private const MISSING_TOKENS = ['', 'na', 'n/a', 'nan', 'null', 'none', '-', '--', '?'];

    public static function isMissing(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }

        return in_array(mb_strtolower(trim((string) $value)), self::MISSING_TOKENS, true);
    }

    /** Nama kolom yang lazim dipakai sebagai pengenal (id, no, nim, kode, ...). */
    public static function looksLikeIdentifierName(string $name): bool
    {
        return preg_match('/(^id$|_id$|^id_|^no$|^nomor|^nim$|^kode)/i', $name) === 1;
    }

    /** Mengubah teks angka ("12,5", "1.234,56", "7") menjadi float, atau null jika bukan angka. */
    public static function toNumber(mixed $value): ?float
    {
        $text = str_replace([' ', "\u{00A0}"], '', trim((string) $value));

        if (preg_match('/^-?\d{1,3}(\.\d{3})+,\d+$/', $text)) {
            $text = str_replace(['.', ','], ['', '.'], $text);
        } elseif (preg_match('/^-?\d+,\d+$/', $text)) {
            $text = str_replace(',', '.', $text);
        }

        return is_numeric($text) ? (float) $text : null;
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string|null>>  $rows
     * @return array<int, array<string, mixed>>  siap dipakai untuk DatasetColumn::createMany()
     */
    public function profile(array $headers, array $rows): array
    {
        $totalRows = count($rows);
        $result = [];

        foreach ($headers as $index => $name) {
            $values = [];
            $missing = 0;

            foreach ($rows as $row) {
                $cell = $row[$index] ?? null;

                if (self::isMissing($cell)) {
                    $missing++;

                    continue;
                }

                $values[] = trim((string) $cell);
            }

            $unique = count(array_unique($values));
            $detected = $this->detectType($values, $unique);
            $isIdentifier = $totalRows > 1
                && $values !== []
                && $unique === count($values)
                && self::looksLikeIdentifierName($name);

            $assigned = match ($detected) {
                'integer', 'decimal' => 'numeric',
                default => $detected,
            };

            if ($isIdentifier) {
                $assigned = 'text';
            }

            $result[] = [
                'position' => $index + 1,
                'column_name' => $name,
                'detected_type' => $detected,
                'assigned_type' => $assigned,
                'measurement_scale' => match ($assigned) {
                    'numeric' => 'ratio',
                    'date' => 'interval',
                    default => 'nominal',
                },
                'variable_role' => $isIdentifier ? 'identifier' : 'none',
                'missing_count' => $missing,
                'unique_count' => $unique,
            ];
        }

        return $result;
    }

    /** @param  array<int, string>  $values  nilai tidak kosong */
    private function detectType(array $values, int $unique): string
    {
        if ($values === []) {
            return 'text';
        }

        $allNumeric = true;
        $allInteger = true;
        $allDate = true;

        foreach ($values as $value) {
            if ($allNumeric) {
                if (self::toNumber($value) === null) {
                    $allNumeric = false;
                } elseif (! preg_match('/^-?\d+$/', $value)) {
                    $allInteger = false;
                }
            }

            if ($allDate && ! $this->looksLikeDate($value)) {
                $allDate = false;
            }

            if (! $allNumeric && ! $allDate) {
                break;
            }
        }

        if ($allNumeric) {
            return $allInteger ? 'integer' : 'decimal';
        }

        if ($allDate) {
            return 'date';
        }

        $threshold = max(10, (int) ceil(count($values) * 0.05));

        return ($unique <= min($threshold, 50) && $unique < count($values)) ? 'categorical' : 'text';
    }

    private function looksLikeDate(string $value): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}([ T]\d{2}:\d{2}(:\d{2})?)?$/', $value) === 1
            || preg_match('/^\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4}$/', $value) === 1;
    }
}
