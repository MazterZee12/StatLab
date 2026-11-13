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

            [$format, $width, $decimals] = $this->suggestFormat($detected, $values, $isIdentifier);

            // Angka dan tanggal -> Scale; teks dan kode bernol-di-depan -> Nominal.
            $scale = in_array($format, ['string', 'restricted_numeric'], true) ? 'nominal' : 'scale';

            $result[] = [
                'position' => $index + 1,
                'source_index' => $index,
                'column_name' => $name,
                'detected_type' => $detected,
                'format_type' => $format,
                'width' => $width,
                'decimals' => $decimals,
                'assigned_type' => VariableFormatter::analysisType($format, $scale, $unique, count($values)),
                'measurement_scale' => $scale,
                'variable_role' => \App\Models\DatasetColumn::DEFAULT_ROLE,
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

        return self::looksCategorical($unique, count($values)) ? 'categorical' : 'text';
    }

    /** Variasi nilai cukup sedikit untuk dianggap kategori (bukan teks bebas / pengenal). */
    public static function looksCategorical(int $uniqueCount, int $nonMissingCount): bool
    {
        $threshold = max(10, (int) ceil($nonMissingCount * 0.05));

        return $uniqueCount <= min($threshold, 50) && $uniqueCount < $nonMissingCount;
    }

    /**
     * Saran tipe format, lebar, dan desimal dari isi kolom, agar angka yang ada langsung muat.
     *
     * @param  array<int, string>  $values  nilai tidak kosong
     * @return array{0: string, 1: int, 2: int} [format_type, width, decimals]
     */
    private function suggestFormat(string $detected, array $values, bool $isIdentifier): array
    {
        if ($detected === 'date') {
            return ['date', 10, 0];
        }

        $maxLength = 1;
        foreach ($values as $value) {
            $maxLength = max($maxLength, mb_strlen($value));
        }

        if (in_array($detected, ['integer', 'decimal'], true) && ! $isIdentifier) {
            if ($detected === 'integer' && $maxLength <= 16 && $this->hasLeadingZeros($values)) {
                return ['restricted_numeric', $maxLength, 0];
            }

            $decimals = 0;
            if ($detected === 'decimal') {
                foreach ($values as $value) {
                    $decimals = max($decimals, $this->decimalPlaces($value));
                }
            }

            $width = 1;
            foreach ($values as $value) {
                $number = self::toNumber($value);
                if ($number !== null) {
                    $width = max($width, strlen(number_format($number, $decimals, '.', '')));
                }
            }

            return ['numeric', min(40, $width), $decimals];
        }

        // Pengenal berangka dengan nol di depan (mis. NIM "0012") tetap utuh sebagai Restricted numeric.
        if ($detected === 'integer' && $maxLength <= 16 && $this->hasLeadingZeros($values)) {
            return ['restricted_numeric', $maxLength, 0];
        }

        return ['string', min(255, max(8, $maxLength)), 0];
    }

    /** @param  array<int, string>  $values */
    private function hasLeadingZeros(array $values): bool
    {
        $found = false;

        foreach ($values as $value) {
            if (! preg_match('/^\d+$/', $value)) {
                return false;
            }

            if (strlen($value) > 1 && $value[0] === '0') {
                $found = true;
            }
        }

        return $found;
    }

    private function decimalPlaces(string $value): int
    {
        $number = self::toNumber($value);

        if ($number === null) {
            return 0;
        }

        $text = rtrim(rtrim(number_format($number, 8, '.', ''), '0'), '.');
        $dot = strpos($text, '.');

        return $dot === false ? 0 : strlen($text) - $dot - 1;
    }

    private function looksLikeDate(string $value): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}([ T]\d{2}:\d{2}(:\d{2})?)?$/', $value) === 1
            || preg_match('/^\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4}$/', $value) === 1;
    }
}
