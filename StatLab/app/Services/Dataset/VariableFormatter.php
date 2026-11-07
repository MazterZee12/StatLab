<?php

namespace App\Services\Dataset;

/**
 * Aturan "Variable View": tipe format, lebar (width), desimal, dan cara menampilkan nilai.
 *
 * Seperti SPSS, tipe/lebar/desimal hanya mengatur TAMPILAN. Nilai di file tidak diubah, jadi
 * mengubah desimal dari 2 ke 0 lalu kembali ke 2 tidak menghilangkan angka di belakang koma.
 */
final class VariableFormatter
{
    public const NUMERIC_FAMILY = [
        'numeric', 'comma', 'dot', 'scientific', 'dollar', 'custom_currency', 'restricted_numeric',
    ];

    public const MAX_DECIMALS = 16;

    /**
     * Batas isian per tipe.
     *
     * @return array{min: int, max: int, default: int, uses_width: bool, uses_decimals: bool}
     */
    public static function limits(string $type): array
    {
        return match ($type) {
            'date' => ['min' => 10, 'max' => 10, 'default' => 10, 'uses_width' => false, 'uses_decimals' => false],
            'string' => ['min' => 1, 'max' => 255, 'default' => 255, 'uses_width' => true, 'uses_decimals' => false],
            'restricted_numeric' => ['min' => 1, 'max' => 16, 'default' => 8, 'uses_width' => true, 'uses_decimals' => false],
            default => ['min' => 1, 'max' => 40, 'default' => 12, 'uses_width' => true, 'uses_decimals' => true],
        };
    }

    public static function isNumericFamily(string $type): bool
    {
        return in_array($type, self::NUMERIC_FAMILY, true);
    }

    /** Tipe yang tidak memakai lebar/desimal dipaksa ke nilai tetapnya. @return array{0: int, 1: int} [width, decimals] */
    public static function settle(string $type, ?int $width, ?int $decimals): array
    {
        $limits = self::limits($type);

        $width = $limits['uses_width'] ? max($limits['min'], min($limits['max'], $width ?? $limits['default'])) : $limits['default'];
        $decimals = $limits['uses_decimals'] ? max(0, min(self::MAX_DECIMALS, $decimals ?? 0)) : 0;

        return [$width, $decimals];
    }

    /**
     * Cara analisis (dipakai DatasetAnalyzer/Filter/Cleaner) yang diturunkan dari tipe + skala:
     *  - tipe angka + Scale            -> numeric   (statistik, histogram, scatter, filter rentang)
     *  - tipe angka + Nominal/Ordinal  -> categorical (frekuensi, bar/pie, filter kategori)
     *  - Date                          -> date
     *  - String (dan Restricted numeric bukan Scale) -> categorical bila variasi nilainya sedikit, selain itu text
     */
    public static function analysisType(string $format, string $scale, int $uniqueCount, int $nonMissingCount): string
    {
        if ($format === 'date') {
            return 'date';
        }

        if ($format === 'restricted_numeric' && $scale === 'scale') {
            return 'numeric';
        }

        if ($format === 'string' || $format === 'restricted_numeric') {
            return ColumnProfiler::looksCategorical($uniqueCount, $nonMissingCount) ? 'categorical' : 'text';
        }

        return $scale === 'scale' ? 'numeric' : 'categorical';
    }

    // ------------------------------------------------------------------ Tampilan

    /**
     * Menampilkan nilai sesuai format variabel. Bila angka tidak muat dalam lebar yang ditetapkan,
     * hasilnya berupa tanda bintang (seperti SPSS). Teks dipotong sesuai lebar.
     * Nilai yang tidak bisa diformat ditampilkan apa adanya.
     *
     * @param  object  $column  DatasetColumn (format_type, width, decimals, currency_symbol)
     */
    public static function display(mixed $value, object $column): string
    {
        $text = trim((string) $value);

        if ($text === '' || ColumnProfiler::isMissing($text)) {
            return $text;
        }

        $type = (string) ($column->format_type ?? 'string');
        $width = (int) ($column->width ?? 8);
        $decimals = (int) ($column->decimals ?? 0);

        if ($type === 'string') {
            return mb_strlen($text) > $width ? mb_substr($text, 0, $width) : $text;
        }

        if ($type === 'date') {
            $date = self::parseDate($text);

            return $date === null ? $text : sprintf('%02d-%02d-%04d', $date[2], $date[1], $date[0]);
        }

        if ($type === 'restricted_numeric') {
            if (! preg_match('/^\d+$/', $text)) {
                return $text;
            }

            $digits = ltrim($text, '0');
            $digits = $digits === '' ? '0' : $digits;

            return strlen($digits) > $width ? str_repeat('*', $width) : str_pad($digits, $width, '0', STR_PAD_LEFT);
        }

        $number = self::toFloat($text);

        if ($number === null) {
            return $text;
        }

        $formatted = self::formatNumber($number, $type, $decimals, (string) ($column->currency_symbol ?? ''));

        return mb_strlen($formatted) > $width ? str_repeat('*', $width) : $formatted;
    }

    private static function formatNumber(float $number, string $type, int $decimals, string $symbol): string
    {
        $negative = $number < 0;
        $abs = abs($number);

        return match ($type) {
            'comma' => ($negative ? '-' : '').number_format($abs, $decimals, '.', ','),
            'dot' => ($negative ? '-' : '').number_format($abs, $decimals, ',', '.'),
            'dollar' => ($negative ? '-' : '').'$'.number_format($abs, $decimals, '.', ','),
            'custom_currency' => ($negative ? '-' : '').$symbol.(self::endsWithLetter($symbol) ? ' ' : '').number_format($abs, $decimals, ',', '.'),
            'scientific' => sprintf('%.'.$decimals.'E', $number),
            default => ($negative ? '-' : '').number_format($abs, $decimals, '.', ''),
        };
    }

    private static function endsWithLetter(string $symbol): bool
    {
        return $symbol !== '' && preg_match('/\p{L}$/u', $symbol) === 1;
    }

    // -------------------------------------------------------------------- Parsing

    /**
     * Mengubah teks angka yang "berdandan" (simbol mata uang, pemisah ribuan) menjadi angka polos
     * yang dipahami seluruh pipeline analisis, mis. "Rp 1.234,56" -> "1234.56", "$1,234.56" -> "1234.56".
     * Mengembalikan null bila bukan angka.
     *
     * Hanya pola yang tidak ambigu yang ditafsirkan sebagai pemisah ribuan; "1,234" dan "1.234"
     * (satu kelompok tiga digit) dibaca sebagai desimal, sama seperti ColumnProfiler::toNumber().
     */
    public static function normalizeNumber(string $raw): ?string
    {
        $text = str_replace([' ', "\u{00A0}"], '', trim($raw));

        // Simbol/singkatan mata uang di depan atau di belakang: $, €, Rp, Rp., USD ...
        $text = preg_replace('/^(?:\p{Sc}|[A-Za-z]{1,5}\.?)(?=[\d\-+.,])/u', '', $text) ?? $text;
        $text = preg_replace('/(?<=\d)(?:\p{Sc}|[A-Za-z]{1,5}\.?)$/u', '', $text) ?? $text;

        $sign = '';
        if ($text !== '' && ($text[0] === '-' || $text[0] === '+')) {
            $sign = $text[0] === '-' ? '-' : '';
            $text = substr($text, 1);
        }

        // Simbol bisa muncul setelah tanda minus: "-$5"
        $text = preg_replace('/^(?:\p{Sc}|[A-Za-z]{1,5}\.?)(?=[\d.,])/u', '', $text) ?? $text;

        if (preg_match('/^\d{1,3}(,\d{3})+\.\d+$/', $text) || preg_match('/^\d{1,3}(,\d{3}){2,}$/', $text)) {
            $text = str_replace(',', '', $text);                       // 1,234.56 | 1,234,567
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+,\d+$/', $text)) {
            $text = str_replace(['.', ','], ['', '.'], $text);         // 1.234,56
        } elseif (preg_match('/^\d{1,3}(\.\d{3}){2,}$/', $text)) {
            $text = str_replace('.', '', $text);                       // 1.234.567
        } elseif (preg_match('/^\d+,\d+$/', $text)) {
            $text = str_replace(',', '.', $text);                      // 12,5
        }

        $result = $sign.$text;

        return is_numeric($result) ? $result : null;
    }

    private static function toFloat(string $text): ?float
    {
        if (is_numeric($text)) {
            return (float) $text;
        }

        $normalized = self::normalizeNumber($text);

        return $normalized === null ? null : (float) $normalized;
    }

    /** @return array{0: int, 1: int, 2: int}|null [tahun, bulan, hari] (tanggal diasumsikan hari-dulu: 31/12/2026) */
    public static function parseDate(string $text): ?array
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T]\d{2}:\d{2}(?::\d{2})?)?$/', $text, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{2,4})$/', $text, $m)) {
            [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];

            if ($y < 100) {
                $y += $y < 70 ? 2000 : 1900;
            }
        } else {
            return null;
        }

        return checkdate($mo, $d, $y) ? [$y, $mo, $d] : null;
    }
}
