<?php

namespace App\Services\Dataset;

/**
 * Perhitungan inti model loglinear untuk tabel kontingensi (tanpa akses data/DB).
 *
 * Sel tabel disimpan sebagai vektor datar; indeks sel = sistem bilangan campuran dengan faktor TERAKHIR
 * berubah paling cepat. Model hierarkis dinyatakan dengan "generating class" (kelas pembangkit): daftar
 * himpunan indeks faktor, mis. [[0,1],[2]] = A*B + C (semua efek tingkat bawahnya ikut otomatis).
 *
 *   - ipf()      : nilai harapan lewat Iterative Proportional Fitting (cepat; untuk membandingkan banyak model)
 *   - fit()      : kecocokan lengkap lewat regresi Poisson (IRLS) dengan koding dummy kategori-terakhir = acuan
 *                  (sama dengan SPSS): parameter, galat baku, matriks hat, dan residual.
 *   - gof()      : statistik uji Likelihood Ratio (G²) dan Pearson (X²)
 *   - chiSquareUpperP() : nilai-p sisi atas distribusi chi-square
 */
final class LoglinearCalculator
{
    private const MAX_ITER = 100;

    // ================================================================ Struktur model

    /**
     * Semua himpunan bagian tak-kosong dari tiap generating class, unik, urut menurut ukuran lalu isi.
     *
     * @param  array<int, array<int, int>>  $classes
     * @return array<int, array<int, int>>
     */
    public static function terms(array $classes): array
    {
        $seen = [];
        foreach ($classes as $class) {
            $class = array_values($class);
            sort($class);
            $n = count($class);
            for ($mask = 1; $mask < (1 << $n); $mask++) {
                $subset = [];
                for ($i = 0; $i < $n; $i++) {
                    if ($mask & (1 << $i)) {
                        $subset[] = $class[$i];
                    }
                }
                $seen[implode(',', $subset)] = $subset;
            }
        }

        $terms = array_values($seen);
        usort($terms, fn ($a, $b) => count($a) <=> count($b) ?: $a <=> $b);

        return $terms;
    }

    /**
     * Buang kelas yang seluruhnya termuat di kelas lain; hasil terurut dan unik.
     *
     * @param  array<int, array<int, int>>  $classes
     * @return array<int, array<int, int>>
     */
    public static function maximal(array $classes): array
    {
        $unique = [];
        foreach ($classes as $class) {
            $class = array_values(array_unique($class));
            sort($class);
            $unique[implode(',', $class)] = $class;
        }
        $unique = array_values($unique);

        $keep = [];
        foreach ($unique as $i => $class) {
            $contained = false;
            foreach ($unique as $j => $other) {
                if ($i !== $j && count($other) > count($class) && array_diff($class, $other) === []) {
                    $contained = true;
                    break;
                }
            }
            if (! $contained) {
                $keep[] = $class;
            }
        }
        usort($keep, fn ($a, $b) => count($b) <=> count($a) ?: $a <=> $b);

        return $keep;
    }

    /** Banyak parameter model hierarkis (termasuk konstanta), mengasumsikan peringkat penuh. */
    public static function paramCount(array $classes, array $levels): int
    {
        $count = 1;
        foreach (self::terms($classes) as $term) {
            $product = 1;
            foreach ($term as $f) {
                $product *= $levels[$f] - 1;
            }
            $count += $product;
        }

        return $count;
    }

    /** @return array<int, array<int, int>> semua himpunan bagian berukuran $k dari $items */
    public static function combinations(array $items, int $k): array
    {
        $items = array_values($items);
        $out = [];
        $walk = function (int $start, array $current) use (&$walk, &$out, $items, $k): void {
            if (count($current) === $k) {
                $out[] = $current;

                return;
            }
            for ($i = $start; $i < count($items); $i++) {
                $walk($i + 1, array_merge($current, [$items[$i]]));
            }
        };
        $walk(0, []);

        return $out;
    }

    /** @return array<int, int> koordinat (indeks kategori per faktor) dari indeks sel */
    public static function coords(int $cell, array $levels): array
    {
        $coords = array_fill(0, count($levels), 0);
        for ($f = count($levels) - 1; $f >= 0; $f--) {
            $coords[$f] = $cell % $levels[$f];
            $cell = intdiv($cell, $levels[$f]);
        }

        return $coords;
    }

    // ================================================================ IPF

    /**
     * Nilai harapan model hierarkis dengan Iterative Proportional Fitting.
     *
     * @param  array<int, float|int>  $counts
     * @param  array<int, array<int, int>>  $classes
     * @return array<int, float>
     */
    public function ipf(array $counts, array $levels, array $classes): array
    {
        $cells = count($counts);
        $total = (float) array_sum($counts);
        $mu = array_fill(0, $cells, $total / $cells);
        $classes = self::maximal($classes);
        if ($classes === []) {
            return $mu;
        }

        // Kunci marginal tiap sel untuk tiap kelas.
        $keys = [];
        foreach ($classes as $k => $class) {
            for ($c = 0; $c < $cells; $c++) {
                $coords = self::coords($c, $levels);
                $key = 0;
                foreach ($class as $f) {
                    $key = $key * $levels[$f] + $coords[$f];
                }
                $keys[$k][$c] = $key;
            }
        }

        for ($iter = 0; $iter < 1000; $iter++) {
            $worst = 0.0;
            foreach ($classes as $k => $class) {
                $observed = [];
                $fitted = [];
                for ($c = 0; $c < $cells; $c++) {
                    $key = $keys[$k][$c];
                    $observed[$key] = ($observed[$key] ?? 0.0) + $counts[$c];
                    $fitted[$key] = ($fitted[$key] ?? 0.0) + $mu[$c];
                }
                foreach ($observed as $key => $o) {
                    $worst = max($worst, abs($o - $fitted[$key]));
                }
                for ($c = 0; $c < $cells; $c++) {
                    $key = $keys[$k][$c];
                    $mu[$c] = $fitted[$key] > 0 ? $mu[$c] * $observed[$key] / $fitted[$key] : 0.0;
                }
            }
            if ($worst < 1e-9) {
                break;
            }
        }

        return $mu;
    }

    // ================================================================ Statistik uji

    /**
     * @param  array<int, float|int>  $obs
     * @param  array<int, float>  $mu
     * @return array{g2: float, x2: float}
     */
    public function gof(array $obs, array $mu): array
    {
        $g2 = 0.0;
        $x2 = 0.0;
        foreach ($obs as $i => $o) {
            $m = $mu[$i];
            if ($m <= 0) {
                continue;
            }
            if ($o > 0) {
                $g2 += $o * log($o / $m);
            }
            $x2 += ($o - $m) ** 2 / $m;
        }

        return ['g2' => max(0.0, 2 * $g2), 'x2' => $x2];
    }

    // ================================================================ Kecocokan lengkap (IRLS)

    /**
     * Mencocokkan model hierarkis sebagai regresi Poisson berlink-log.
     * Null bila tidak konvergen (mis. ada marginal bernilai nol).
     *
     * @param  array<int, float|int>  $counts
     * @param  array<int, array<int, int>>  $classes
     * @return ?array{mu: array<int, float>, g2: float, x2: float, df: int, params: int, columns: array<int, array{factors: array<int, int>, levels: array<int, int>}>, beta: array<int, float>, se: array<int, float>, hat: array<int, float>, converged: bool}
     */
    public function fit(array $counts, array $levels, array $classes, float $delta = 0.0): ?array
    {
        $cells = count($counts);
        $terms = self::terms($classes);

        // Matriks desain: konstanta + dummy tiap efek (kategori terakhir = acuan).
        $columns = [['factors' => [], 'levels' => []]];
        foreach ($terms as $term) {
            $combos = [[]];
            foreach ($term as $f) {
                $next = [];
                foreach ($combos as $combo) {
                    for ($l = 0; $l < $levels[$f] - 1; $l++) {
                        $next[] = $combo + [$f => $l];
                    }
                }
                $combos = $next;
            }
            foreach ($combos as $combo) {
                $columns[] = ['factors' => array_keys($combo), 'levels' => array_values($combo)];
            }
        }

        $p = count($columns);
        $x = [];
        for ($c = 0; $c < $cells; $c++) {
            $coords = self::coords($c, $levels);
            $row = [];
            foreach ($columns as $col) {
                $hit = 1.0;
                foreach ($col['factors'] as $k => $f) {
                    if ($coords[$f] !== $col['levels'][$k]) {
                        $hit = 0.0;
                        break;
                    }
                }
                $row[] = $hit;
            }
            $x[] = $row;
        }

        $y = array_map(fn ($v) => (float) $v + $delta, $counts);
        $mu = array_map(fn ($v) => $v + 0.5, $y);
        $dev = INF;
        $converged = false;
        $beta = array_fill(0, $p, 0.0);
        $cov = null;

        for ($iter = 0; $iter < self::MAX_ITER; $iter++) {
            // Persamaan normal terboboti: (X'WX) β = X'W z, W = μ, z = η + (y − μ)/μ.
            $a = array_fill(0, $p, array_fill(0, $p, 0.0));
            $b = array_fill(0, $p, 0.0);
            for ($c = 0; $c < $cells; $c++) {
                $w = $mu[$c];
                $z = log($mu[$c]) + ($y[$c] - $mu[$c]) / $mu[$c];
                $row = $x[$c];
                $nz = [];
                foreach ($row as $j => $v) {
                    if ($v != 0.0) {
                        $nz[] = $j;
                    }
                }
                foreach ($nz as $j) {
                    $b[$j] += $w * $z;
                    foreach ($nz as $k) {
                        $a[$j][$k] += $w;
                    }
                }
            }

            $cov = $this->invert($a);
            if ($cov === null) {
                return null;
            }
            for ($j = 0; $j < $p; $j++) {
                $sum = 0.0;
                for ($k = 0; $k < $p; $k++) {
                    $sum += $cov[$j][$k] * $b[$k];
                }
                $beta[$j] = $sum;
            }

            $newMu = [];
            for ($c = 0; $c < $cells; $c++) {
                $eta = 0.0;
                foreach ($x[$c] as $j => $v) {
                    if ($v != 0.0) {
                        $eta += $beta[$j];
                    }
                }
                if (! is_finite($eta) || $eta > 50) {
                    return null;
                }
                $newMu[] = exp($eta);
            }
            $mu = $newMu;

            $newDev = 0.0;
            foreach ($y as $i => $o) {
                $newDev += 2 * (($o > 0 ? $o * log($o / $mu[$i]) : 0.0) - ($o - $mu[$i]));
            }
            if (abs($dev - $newDev) < 1e-11 * (abs($newDev) + 0.1)) {
                $converged = true;
                $dev = $newDev;
                break;
            }
            $dev = $newDev;
        }

        if (! $converged) {
            return null;
        }

        // Kovarians parameter pada bobot akhir (W = μ akhir).
        $a = array_fill(0, $p, array_fill(0, $p, 0.0));
        for ($c = 0; $c < $cells; $c++) {
            $nz = [];
            foreach ($x[$c] as $j => $v) {
                if ($v != 0.0) {
                    $nz[] = $j;
                }
            }
            foreach ($nz as $j) {
                foreach ($nz as $k) {
                    $a[$j][$k] += $mu[$c];
                }
            }
        }
        $cov = $this->invert($a);
        if ($cov === null) {
            return null;
        }

        $se = [];
        for ($j = 0; $j < $p; $j++) {
            $se[] = sqrt(max(0.0, $cov[$j][$j]));
        }

        // Elemen diagonal matriks hat: h = μ · x' Cov x.
        $hat = [];
        for ($c = 0; $c < $cells; $c++) {
            $nz = [];
            foreach ($x[$c] as $j => $v) {
                if ($v != 0.0) {
                    $nz[] = $j;
                }
            }
            $q = 0.0;
            foreach ($nz as $j) {
                foreach ($nz as $k) {
                    $q += $cov[$j][$k];
                }
            }
            $hat[] = $mu[$c] * $q;
        }

        $gof = $this->gof($y, $mu);

        return [
            'mu' => $mu,
            'g2' => $gof['g2'],
            'x2' => $gof['x2'],
            'df' => $cells - $p,
            'params' => $p,
            'columns' => $columns,
            'beta' => $beta,
            'se' => $se,
            'hat' => $hat,
            'converged' => $converged,
        ];
    }

    // ================================================================ Distribusi chi-square

    /** P(χ²(df) ≥ x). Null bila df ≤ 0. */
    public static function chiSquareUpperP(float $x, int $df): ?float
    {
        if ($df <= 0) {
            return null;
        }
        if ($x <= 0) {
            return 1.0;
        }

        return min(1.0, max(0.0, self::upperGamma($df / 2, $x / 2)));
    }

    /** Fungsi gamma tak-lengkap teregularisasi sisi atas Q(a, x). */
    private static function upperGamma(float $a, float $x): float
    {
        if ($x < $a + 1) {
            $term = 1 / $a;
            $sum = $term;
            $ap = $a;
            for ($i = 0; $i < 1000; $i++) {
                $ap += 1;
                $term *= $x / $ap;
                $sum += $term;
                if (abs($term) < abs($sum) * 1e-16) {
                    break;
                }
            }

            return 1 - $sum * exp(-$x + $a * log($x) - self::lgamma($a));
        }

        // Pecahan berlanjut (Lentz).
        $tiny = 1e-300;
        $b = $x + 1 - $a;
        $c = 1 / $tiny;
        $d = 1 / $b;
        $h = $d;
        for ($i = 1; $i < 1000; $i++) {
            $an = -$i * ($i - $a);
            $b += 2;
            $d = $an * $d + $b;
            if (abs($d) < $tiny) {
                $d = $tiny;
            }
            $c = $b + $an / $c;
            if (abs($c) < $tiny) {
                $c = $tiny;
            }
            $d = 1 / $d;
            $delta = $d * $c;
            $h *= $delta;
            if (abs($delta - 1) < 1e-16) {
                break;
            }
        }

        return exp(-$x + $a * log($x) - self::lgamma($a)) * $h;
    }

    /** Logaritma fungsi gamma (aproksimasi Lanczos). */
    private static function lgamma(float $x): float
    {
        static $c = [
            0.99999999999980993, 676.5203681218851, -1259.1392167224028, 771.32342877765313,
            -176.61502916214059, 12.507343278686905, -0.13857109526572012,
            9.9843695780195716e-6, 1.5056327351493116e-7,
        ];

        if ($x < 0.5) {
            return log(M_PI / abs(sin(M_PI * $x))) - self::lgamma(1 - $x);
        }

        $x -= 1;
        $sum = $c[0];
        for ($i = 1; $i < 9; $i++) {
            $sum += $c[$i] / ($x + $i);
        }
        $t = $x + 7.5;

        return 0.5 * log(2 * M_PI) + ($x + 0.5) * log($t) - $t + log($sum);
    }

    // ================================================================ Aljabar

    /**
     * Invers matriks persegi (Gauss-Jordan, pivot parsial). Null bila singular.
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
}
