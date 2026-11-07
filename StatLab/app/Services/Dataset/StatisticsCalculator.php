<?php

namespace App\Services\Dataset;

/**
 * Statistik deskriptif dasar. Logika murni (tanpa Eloquent/HTTP) agar mudah diuji.
 */
final class StatisticsCalculator
{
    /**
     * Statistik deskriptif untuk satu kolom numerik.
     * Varians & simpangan baku memakai rumus SAMPEL (pembagi n-1), isi null bila n < 2.
     *
     * @param  array<int, float>  $values
     * @return array{n: int, mean: ?float, median: ?float, modes: array<int, float>, min: ?float, max: ?float, range: ?float, variance: ?float, std_dev: ?float}
     */
    public function describe(array $values): array
    {
        $n = count($values);

        if ($n === 0) {
            return ['n' => 0, 'mean' => null, 'median' => null, 'modes' => [], 'min' => null, 'max' => null, 'range' => null, 'variance' => null, 'std_dev' => null];
        }

        $sorted = array_values($values);
        sort($sorted);

        $mean = array_sum($sorted) / $n;
        $mid = intdiv($n, 2);
        $median = $n % 2 === 1 ? $sorted[$mid] : ($sorted[$mid - 1] + $sorted[$mid]) / 2;

        $variance = null;
        if ($n > 1) {
            $ss = 0.0;
            foreach ($sorted as $v) {
                $ss += ($v - $mean) ** 2;
            }
            $variance = $ss / ($n - 1);
        }

        return [
            'n' => $n,
            'mean' => $mean,
            'median' => (float) $median,
            'modes' => $this->modes($sorted),
            'min' => (float) $sorted[0],
            'max' => (float) $sorted[$n - 1],
            'range' => (float) ($sorted[$n - 1] - $sorted[0]),
            'variance' => $variance,
            'std_dev' => $variance === null ? null : sqrt($variance),
        ];
    }

    /**
     * Modus (bisa lebih dari satu). Kosong bila semua nilai hanya muncul sekali.
     *
     * @param  array<int, float>  $sorted
     * @return array<int, float>
     */
    private function modes(array $sorted): array
    {
        $counts = [];
        foreach ($sorted as $v) {
            $key = (string) $v;
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        $max = max($counts);
        if ($max < 2) {
            return [];
        }

        $modes = [];
        foreach ($counts as $key => $count) {
            if ($count === $max) {
                $modes[] = (float) $key;
            }
        }
        sort($modes);

        return $modes;
    }

    /**
     * Tabel frekuensi, diurutkan dari yang terbanyak. Kategori di luar $limit digabung menjadi "Lainnya".
     *
     * @param  array<int, string>  $values
     * @return array<int, array{label: string, count: int, percent: float}>
     */
    public function frequencies(array $values, int $limit = 12): array
    {
        $total = count($values);
        if ($total === 0) {
            return [];
        }

        $counts = array_count_values($values);
        arsort($counts);

        $result = [];
        $other = 0;
        $i = 0;

        foreach ($counts as $label => $count) {
            if ($i++ < $limit) {
                $result[] = ['label' => (string) $label, 'count' => $count, 'percent' => round($count / $total * 100, 1)];
            } else {
                $other += $count;
            }
        }

        if ($other > 0) {
            $result[] = ['label' => 'Lainnya', 'count' => $other, 'percent' => round($other / $total * 100, 1)];
        }

        return $result;
    }

    /**
     * Histogram dengan jumlah kelas aturan Sturges (dibatasi 5–20).
     *
     * @param  array<int, float>  $values
     * @return array{labels: array<int, string>, counts: array<int, int>}
     */
    public function histogram(array $values, ?int $bins = null): array
    {
        $n = count($values);
        if ($n === 0) {
            return ['labels' => [], 'counts' => []];
        }

        $min = min($values);
        $max = max($values);

        if ($min == $max) {
            return ['labels' => [self::format($min)], 'counts' => [$n]];
        }

        // Data bilangan bulat dengan rentang kecil (mis. angkatan, skor 1–5): satu kelas per nilai.
        if ($bins === null && $max - $min < 20 && $this->allIntegers($values)) {
            $counts = array_fill(0, (int) ($max - $min) + 1, 0);
            foreach ($values as $v) {
                $counts[(int) ($v - $min)]++;
            }

            return [
                'labels' => array_map(fn ($i) => self::format($min + $i, 0), array_keys($counts)),
                'counts' => $counts,
            ];
        }

        $bins ??= max(5, min(20, (int) ceil(log($n, 2) + 1)));
        $width = ($max - $min) / $bins;
        $counts = array_fill(0, $bins, 0);

        foreach ($values as $v) {
            $index = (int) floor(($v - $min) / $width);
            $counts[min($index, $bins - 1)]++; // nilai maksimum masuk kelas terakhir
        }

        $labels = [];
        for ($i = 0; $i < $bins; $i++) {
            $labels[] = self::format($min + $i * $width).' – '.self::format($min + ($i + 1) * $width);
        }

        return ['labels' => $labels, 'counts' => $counts];
    }

    /** @param  array<int, float>  $values */
    private function allIntegers(array $values): bool
    {
        foreach ($values as $v) {
            if ($v != floor($v)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Korelasi Pearson (r) antara dua deret berpasangan; null bila tidak terdefinisi.
     *
     * @param  array<int, float>  $x
     * @param  array<int, float>  $y
     */
    public function pearson(array $x, array $y): ?float
    {
        $n = min(count($x), count($y));
        if ($n < 3) {
            return null;
        }

        $mx = array_sum($x) / $n;
        $my = array_sum($y) / $n;
        $sxy = $sxx = $syy = 0.0;

        for ($i = 0; $i < $n; $i++) {
            $dx = $x[$i] - $mx;
            $dy = $y[$i] - $my;
            $sxy += $dx * $dy;
            $sxx += $dx * $dx;
            $syy += $dy * $dy;
        }

        if ($sxx <= 0 || $syy <= 0) {
            return null;
        }

        return $sxy / sqrt($sxx * $syy);
    }

    /** Format angka ringkas untuk label (maks. 2 desimal, tanpa nol di belakang). */
    public static function format(?float $value, int $decimals = 2): string
    {
        if ($value === null) {
            return '-';
        }

        $text = number_format($value, $decimals, '.', '');
        $text = rtrim(rtrim($text, '0'), '.');

        return $text === '' || $text === '-0' ? '0' : $text;
    }
}
