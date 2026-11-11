<?php

namespace App\Services\Dataset;

/**
 * Perhitungan menu "Correlate" ala SPSS:
 *   - Bivariate Correlations : Pearson, Spearman (rho), Kendall (tau-b)
 *   - Partial Correlations   : korelasi dua variabel dengan satu atau lebih variabel kontrol
 *   - Distances              : ukuran jarak/kemiripan antar kasus
 *
 * Logika murni (tanpa Eloquent/HTTP) agar mudah diuji. Distribusi t dipakai ulang dari
 * CompareMeansCalculator; distribusi normal dihitung lewat fungsi gamma tak-lengkap.
 */
final class CorrelateCalculator
{
    public const MEASURES = [
        'euclidean' => 'Euclidean distance',
        'sqeuclidean' => 'Squared Euclidean distance',
        'manhattan' => 'Manhattan (city-block) distance',
        'chebyshev' => 'Chebyshev distance',
        'cosine' => 'Cosine similarity',
        'pearson' => 'Pearson correlation (kemiripan pola)',
    ];

    /** Ukuran yang berupa kemiripan (makin besar makin mirip), bukan jarak. */
    public const SIMILARITIES = ['cosine', 'pearson'];

    // ================================================================ Bivariate

    /**
     * Korelasi dua deret yang sudah berpasangan (tanpa nilai kosong).
     *
     * @param  array<int, float>  $x
     * @param  array<int, float>  $y
     * @param  string  $method  pearson | spearman | kendall
     * @return array{n: int, r: float, p: ?float, ci: ?array{0: float, 1: float}}|null  null bila n < 3 atau salah satu deret konstan
     */
    public function correlate(array $x, array $y, string $method = 'pearson', float $conf = 0.95): ?array
    {
        $n = min(count($x), count($y));
        if ($n < 3) {
            return null;
        }
        $x = array_slice(array_values($x), 0, $n);
        $y = array_slice(array_values($y), 0, $n);

        return match ($method) {
            'spearman' => $this->spearman($x, $y),
            'kendall' => $this->kendall($x, $y),
            default => $this->pearson($x, $y, $conf),
        };
    }

    /** @return array{n: int, r: float, p: ?float, ci: ?array{0: float, 1: float}}|null */
    public function pearson(array $x, array $y, float $conf = 0.95): ?array
    {
        $n = count($x);
        $r = $this->corr($x, $y);
        if ($r === null || $n < 3) {
            return null;
        }

        return [
            'n' => $n,
            'r' => $r,
            'p' => $this->pFromR($r, $n - 2),
            'ci' => $this->fisherCi($r, $n - 3, $conf),
        ];
    }

    /** @return array{n: int, r: float, p: ?float, ci: null}|null */
    public function spearman(array $x, array $y): ?array
    {
        $n = count($x);
        $r = $this->corr($this->ranks($x), $this->ranks($y));
        if ($r === null || $n < 3) {
            return null;
        }

        return ['n' => $n, 'r' => $r, 'p' => $this->pFromR($r, $n - 2), 'ci' => null];
    }

    /**
     * Kendall tau-b dengan koreksi ikatan (ties). Nilai-p memakai aproksimasi normal
     * dengan varians terkoreksi ties, sama seperti SPSS dan scipy (mode asimtotik).
     *
     * @return array{n: int, r: float, p: ?float, ci: null}|null
     */
    public function kendall(array $x, array $y): ?array
    {
        $n = count($x);
        if ($n < 3) {
            return null;
        }

        $s = 0;
        for ($i = 0; $i < $n - 1; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                $s += ($x[$i] <=> $x[$j]) * ($y[$i] <=> $y[$j]);
            }
        }

        [$t1, $vx, $wx, $ux] = $this->tieTerms($x);
        [$u1, $vy, $wy, $uy] = $this->tieTerms($y);

        $n0 = $n * ($n - 1) / 2;
        $denominator = sqrt(($n0 - $t1) * ($n0 - $u1));
        if ($denominator <= 0) {
            return null; // salah satu deret konstan
        }

        $tau = max(-1.0, min(1.0, $s / $denominator));

        $variance = ($n * ($n - 1) * (2 * $n + 5) - $vx - $vy) / 18
            + ($ux * $uy) / (2 * $n * ($n - 1))
            + ($wx * $wy) / (9 * $n * ($n - 1) * ($n - 2));

        return [
            'n' => $n,
            'r' => $tau,
            'p' => $variance > 0 ? self::normalTwoTailedP($s / sqrt($variance)) : null,
            'ci' => null,
        ];
    }

    // ================================================================ Partial

    /**
     * Korelasi parsial antara series[0] dan series[1] dengan series[2..] sebagai variabel kontrol.
     * Dihitung dari invers matriks korelasi: r_xy.z = −P₀₁ / √(P₀₀·P₁₁).
     *
     * @param  array<int, array<int, float>>  $series  semua deret harus sama panjang (listwise)
     * @return array{n: int, k: int, df: int, r: float, t: float, p: float, ci: ?array{0: float, 1: float}, corr: array<int, array<int, float>>}|null
     *                                                                                                                                              null bila df ≤ 0, ada deret konstan, atau matriks korelasi singular (kolinear sempurna)
     */
    public function partial(array $series, float $conf = 0.95): ?array
    {
        $m = count($series);
        if ($m < 3) {
            return null;
        }
        $n = count($series[0]);
        $k = $m - 2;
        $df = $n - 2 - $k;
        if ($df < 1) {
            return null;
        }

        $corr = [];
        for ($i = 0; $i < $m; $i++) {
            $corr[$i][$i] = 1.0;
            for ($j = $i + 1; $j < $m; $j++) {
                $r = $this->corr($series[$i], $series[$j]);
                if ($r === null) {
                    return null;
                }
                $corr[$i][$j] = $corr[$j][$i] = $r;
            }
        }

        $inverse = $this->invert($corr);
        if ($inverse === null || $inverse[0][0] <= 0 || $inverse[1][1] <= 0) {
            return null;
        }

        $r = max(-1.0, min(1.0, -$inverse[0][1] / sqrt($inverse[0][0] * $inverse[1][1])));
        $t = abs($r) >= 1 ? INF * ($r <=> 0) : $r * sqrt($df / (1 - $r * $r));

        return [
            'n' => $n,
            'k' => $k,
            'df' => $df,
            'r' => $r,
            't' => $t,
            'p' => CompareMeansCalculator::tTwoTailedP($t, $df),
            'ci' => $this->fisherCi($r, $n - 3 - $k, $conf),
            'corr' => $corr,
        ];
    }

    // ================================================================ Distances

    /**
     * Mengubah tiap kolom menjadi z-score (rata-rata 0, simpangan baku sampel 1).
     * Kolom konstan menjadi 0 semua.
     *
     * @param  array<int, array<int, float>>  $vectors  satu baris per kasus
     * @return array<int, array<int, float>>
     */
    public function standardize(array $vectors): array
    {
        $n = count($vectors);
        if ($n === 0) {
            return [];
        }

        $p = count($vectors[0]);
        $out = $vectors;
        for ($c = 0; $c < $p; $c++) {
            $col = array_column($vectors, $c);
            $mean = array_sum($col) / $n;
            $ss = 0.0;
            foreach ($col as $v) {
                $ss += ($v - $mean) ** 2;
            }
            $sd = $n > 1 ? sqrt($ss / ($n - 1)) : 0.0;
            foreach ($vectors as $i => $row) {
                $out[$i][$c] = $sd > 0 ? ($row[$c] - $mean) / $sd : 0.0;
            }
        }

        return $out;
    }

    /**
     * Matriks jarak/kemiripan antar kasus.
     *
     * @param  array<int, array<int, float>>  $vectors  satu baris per kasus
     * @return array<int, array<int, ?float>>  null untuk pasangan yang tidak terdefinisi (mis. cosine pada vektor nol)
     */
    public function distanceMatrix(array $vectors, string $measure): array
    {
        $n = count($vectors);
        $similarity = in_array($measure, self::SIMILARITIES, true);
        $matrix = [];

        for ($i = 0; $i < $n; $i++) {
            for ($j = $i; $j < $n; $j++) {
                $value = $i === $j
                    ? ($similarity ? $this->pairValue($vectors[$i], $vectors[$j], $measure) : 0.0)
                    : $this->pairValue($vectors[$i], $vectors[$j], $measure);
                $matrix[$i][$j] = $matrix[$j][$i] = $value;
            }
        }

        return $matrix;
    }

    /** @return ?float */
    public function pairValue(array $a, array $b, string $measure): ?float
    {
        $p = count($a);

        switch ($measure) {
            case 'sqeuclidean':
            case 'euclidean':
                $sum = 0.0;
                for ($i = 0; $i < $p; $i++) {
                    $sum += ($a[$i] - $b[$i]) ** 2;
                }

                return $measure === 'euclidean' ? sqrt($sum) : $sum;

            case 'manhattan':
                $sum = 0.0;
                for ($i = 0; $i < $p; $i++) {
                    $sum += abs($a[$i] - $b[$i]);
                }

                return $sum;

            case 'chebyshev':
                $max = 0.0;
                for ($i = 0; $i < $p; $i++) {
                    $max = max($max, abs($a[$i] - $b[$i]));
                }

                return $max;

            case 'cosine':
                $dot = $na = $nb = 0.0;
                for ($i = 0; $i < $p; $i++) {
                    $dot += $a[$i] * $b[$i];
                    $na += $a[$i] ** 2;
                    $nb += $b[$i] ** 2;
                }

                return ($na <= 0 || $nb <= 0) ? null : max(-1.0, min(1.0, $dot / sqrt($na * $nb)));

            case 'pearson':
                return $this->corr($a, $b);
        }

        return null;
    }

    // ================================================================ Bantu

    /**
     * Koefisien korelasi Pearson mentah (butuh minimal 2 pasang dan tidak konstan).
     *
     * @param  array<int, float>  $x
     * @param  array<int, float>  $y
     */
    private function corr(array $x, array $y): ?float
    {
        $n = min(count($x), count($y));
        if ($n < 2) {
            return null;
        }

        $x = array_values($x);
        $y = array_values($y);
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

        // Toleransi relatif: deret yang hanya berbeda akibat galat pembulatan dianggap konstan.
        if ($sxx <= 1e-24 * max(1.0, $mx * $mx) * $n || $syy <= 1e-24 * max(1.0, $my * $my) * $n) {
            return null;
        }

        return max(-1.0, min(1.0, $sxy / sqrt($sxx * $syy)));
    }

    private function pFromR(float $r, int $df): float
    {
        if (abs($r) >= 1) {
            return 0.0;
        }

        return CompareMeansCalculator::tTwoTailedP($r * sqrt($df / (1 - $r * $r)), $df);
    }

    /**
     * Selang kepercayaan lewat transformasi Fisher z (se = 1/√dfz). Null bila |r| = 1 atau dfz ≤ 0.
     *
     * @return ?array{0: float, 1: float}
     */
    private function fisherCi(float $r, int $dfz, float $conf): ?array
    {
        if (abs($r) >= 1 || $dfz <= 0) {
            return null;
        }

        $z = atanh($r);
        $se = 1 / sqrt($dfz);
        $crit = self::zCritical(1 - $conf);

        return [tanh($z - $crit * $se), tanh($z + $crit * $se)];
    }

    /**
     * Peringkat dengan rata-rata untuk nilai kembar (ties).
     *
     * @param  array<int, float>  $v
     * @return array<int, float>
     */
    private function ranks(array $v): array
    {
        $v = array_values($v);
        $n = count($v);
        $order = range(0, $n - 1);
        usort($order, fn ($a, $b) => $v[$a] <=> $v[$b]);

        $ranks = array_fill(0, $n, 0.0);
        $i = 0;
        while ($i < $n) {
            $j = $i;
            while ($j + 1 < $n && $v[$order[$j + 1]] == $v[$order[$i]]) {
                $j++;
            }
            $average = ($i + $j) / 2 + 1;
            for ($k = $i; $k <= $j; $k++) {
                $ranks[$order[$k]] = $average;
            }
            $i = $j + 1;
        }

        return $ranks;
    }

    /**
     * Suku koreksi ties untuk Kendall: [Σt(t−1)/2, Σt(t−1)(2t+5), Σt(t−1)(t−2), Σt(t−1)].
     *
     * @param  array<int, float>  $v
     * @return array{0: int|float, 1: int|float, 2: int|float, 3: int|float}
     */
    private function tieTerms(array $v): array
    {
        $counts = [];
        foreach ($v as $value) {
            $key = (string) $value;
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        $a = $b = $c = $d = 0;
        foreach ($counts as $t) {
            if ($t < 2) {
                continue;
            }
            $a += $t * ($t - 1) / 2;
            $b += $t * ($t - 1) * (2 * $t + 5);
            $c += $t * ($t - 1) * ($t - 2);
            $d += $t * ($t - 1);
        }

        return [$a, $b, $c, $d];
    }

    /**
     * Invers matriks persegi dengan eliminasi Gauss-Jordan (pivot parsial). Null bila singular.
     *
     * @param  array<int, array<int, float>>  $a
     * @return ?array<int, array<int, float>>
     */
    private function invert(array $a): ?array
    {
        $n = count($a);
        $inv = [];
        for ($i = 0; $i < $n; $i++) {
            for ($j = 0; $j < $n; $j++) {
                $inv[$i][$j] = $i === $j ? 1.0 : 0.0;
            }
        }

        for ($col = 0; $col < $n; $col++) {
            $pivot = $col;
            for ($r = $col + 1; $r < $n; $r++) {
                if (abs($a[$r][$col]) > abs($a[$pivot][$col])) {
                    $pivot = $r;
                }
            }
            if (abs($a[$pivot][$col]) < 1e-10) {
                return null;
            }
            [$a[$col], $a[$pivot]] = [$a[$pivot], $a[$col]];
            [$inv[$col], $inv[$pivot]] = [$inv[$pivot], $inv[$col]];

            $div = $a[$col][$col];
            for ($j = 0; $j < $n; $j++) {
                $a[$col][$j] /= $div;
                $inv[$col][$j] /= $div;
            }
            for ($r = 0; $r < $n; $r++) {
                if ($r === $col) {
                    continue;
                }
                $factor = $a[$r][$col];
                if ($factor == 0) {
                    continue;
                }
                for ($j = 0; $j < $n; $j++) {
                    $a[$r][$j] -= $factor * $a[$col][$j];
                    $inv[$r][$j] -= $factor * $inv[$col][$j];
                }
            }
        }

        return $inv;
    }

    // ================================================================ Distribusi normal

    /** Nilai-p dua sisi untuk statistik z: P(|Z| > |z|) = Q(½, z²/2). */
    public static function normalTwoTailedP(float $z): float
    {
        if (is_nan($z)) {
            return 1.0;
        }
        $z = abs($z);
        if ($z == 0) {
            return 1.0;
        }
        if (is_infinite($z)) {
            return 0.0;
        }

        return min(1.0, max(0.0, self::upperGammaHalf($z * $z / 2)));
    }

    /** Nilai kritis normal dua sisi: z sehingga P(|Z| > z) = $alpha. */
    public static function zCritical(float $alpha): float
    {
        $lo = 0.0;
        $hi = 1.0;
        while (self::normalTwoTailedP($hi) > $alpha && $hi < 40) {
            $hi *= 2;
        }
        for ($i = 0; $i < 100; $i++) {
            $mid = ($lo + $hi) / 2;
            if (self::normalTwoTailedP($mid) > $alpha) {
                $lo = $mid;
            } else {
                $hi = $mid;
            }
        }

        return ($lo + $hi) / 2;
    }

    /** Fungsi gamma tak-lengkap teregularisasi sisi atas Q(½, x). */
    private static function upperGammaHalf(float $x): float
    {
        $a = 0.5;
        $lnPrefix = -$x + $a * log($x) - 0.5 * log(M_PI); // lgamma(½) = ½·ln π

        if ($x < $a + 1) {
            // Deret untuk P(a, x), lalu Q = 1 − P.
            $term = 1 / $a;
            $sum = $term;
            $ap = $a;
            for ($i = 0; $i < 500; $i++) {
                $ap += 1;
                $term *= $x / $ap;
                $sum += $term;
                if (abs($term) < abs($sum) * 1e-16) {
                    break;
                }
            }

            return 1 - $sum * exp($lnPrefix);
        }

        // Pecahan berlanjut (Lentz) untuk Q(a, x).
        $tiny = 1e-300;
        $b = $x + 1 - $a;
        $c = 1 / $tiny;
        $d = 1 / $b;
        $h = $d;
        for ($i = 1; $i <= 500; $i++) {
            $an = -$i * ($i - $a);
            $b += 2;
            $d = $an * $d + $b;
            $d = abs($d) < $tiny ? $tiny : $d;
            $c = $b + $an / $c;
            $c = abs($c) < $tiny ? $tiny : $c;
            $d = 1 / $d;
            $delta = $d * $c;
            $h *= $delta;
            if (abs($delta - 1) < 1e-16) {
                break;
            }
        }

        return exp($lnPrefix) * $h;
    }
}
