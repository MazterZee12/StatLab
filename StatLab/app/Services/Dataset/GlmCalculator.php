<?php

namespace App\Services\Dataset;

/**
 * Statistik pendukung General Linear Model (Univariate, Multivariate, Repeated Measures) yang mengikuti rumus SPSS.
 * Semua fungsi murni (tanpa Eloquent/HTTP) sehingga mudah diuji dengan nilai acuan dari paket statistik lain.
 */
final class GlmCalculator
{
    public const POSTHOC = [
        'none' => 'Tidak ada',
        'lsd' => 'LSD',
        'bonferroni' => 'Bonferroni',
        'sidak' => 'Sidak',
        'scheffe' => 'Scheffe',
        'tukey' => 'Tukey',
    ];

    /** Koreksi untuk "Compare main effects" (SPSS: LSD(none), Bonferroni, Sidak). */
    public const ADJUSTMENTS = [
        'lsd' => 'LSD (none)',
        'bonferroni' => 'Bonferroni',
        'sidak' => 'Sidak',
    ];

    // ================================================================ Uji multivariat

    /**
     * Empat statistik multivariat SPSS untuk satu hipotesis.
     *
     * @param  array<int, array<int, float>>  $h  SSCP hipotesis (p × p)
     * @param  array<int, array<int, float>>  $e  SSCP galat (p × p)
     * @param  int  $q  derajat bebas hipotesis
     * @param  int  $v  derajat bebas galat
     * @return ?array<int, array<string, mixed>>  null bila E singular atau q < 1; urutan: Pillai, Wilks, Hotelling, Roy
     */
    public function multivariate(array $h, array $e, int $q, int $v): ?array
    {
        $p = count($e);
        if ($q < 1 || $v < 1 || $p < 1) {
            return null;
        }
        $lambda = GlmMath::hypothesisEigenvalues($h, $e);
        if ($lambda === null) {
            return null;
        }

        $s = min($p, $q);
        $m = (abs($p - $q) - 1) / 2;
        $n = ($v - $p - 1) / 2;

        $rows = [];

        // Pillai's Trace
        $trace = 0.0;
        foreach ($lambda as $l) {
            $trace += $l / (1 + $l);
        }
        $df1 = $s * (2 * $m + $s + 1);
        $df2 = $s * (2 * $n + $s + 1);
        $rows[] = $this->mvRow('pillai', "Pillai's Trace", $trace, $trace < $s ? ($df2 / $df1) * $trace / ($s - $trace) : INF, $df1, $df2, $s === 1 ? 'exact' : 'approx');

        // Wilks' Lambda (aproksimasi F Rao)
        $wilks = 1.0;
        foreach ($lambda as $l) {
            $wilks /= (1 + $l);
        }
        $t = $p * $p + $q * $q - 5 > 0 ? sqrt(($p * $p * $q * $q - 4) / ($p * $p + $q * $q - 5)) : 1.0;
        $w = $v + $q - ($p + $q + 1) / 2;
        $df1 = $p * $q;
        $df2 = $w * $t - $p * $q / 2 + 1;
        $root = $wilks ** (1 / $t);
        $f = ($df2 > 0 && $root > 0) ? ((1 - $root) / $root) * ($df2 / $df1) : INF;
        $rows[] = $this->mvRow('wilks', "Wilks' Lambda", $wilks, $f, $df1, $df2, min($p, $q) <= 2 ? 'exact' : 'approx');

        // Hotelling's Trace
        $hl = array_sum($lambda);
        $df1 = $s * (2 * $m + $s + 1);
        $df2 = 2 * ($s * $n + 1);
        $rows[] = $this->mvRow('hotelling', "Hotelling's Trace", $hl, $df2 > 0 ? $df2 * $hl / ($s * $df1) : INF, $df1, $df2, $s === 1 ? 'exact' : 'approx');

        // Roy's Largest Root (batas atas F)
        $roy = $lambda[0] ?? 0.0;
        $r = max($p, $q);
        $df1 = $r;
        $df2 = $v - $r + $q;
        $rows[] = $this->mvRow('roy', "Roy's Largest Root", $roy, $df2 > 0 ? $roy * $df2 / $df1 : INF, $df1, $df2, $s === 1 ? 'exact' : 'bound');

        return $rows;
    }

    /** @return array<string, mixed> */
    private function mvRow(string $key, string $label, float $value, float $f, float $df1, float $df2, string $kind): array
    {
        $p = is_infinite($f) ? 0.0 : ($df2 > 0 ? CompareMeansCalculator::fUpperP($f, $df1, $df2) : null);
        // Partial eta squared = df1·F / (df1·F + df2): sama dengan V/s (Pillai), 1 − Λ^(1/t) (Wilks), T/(T+s) (Hotelling), θ/(1+θ)... (Roy)
        $eta = is_infinite($f) ? 1.0 : ($df2 > 0 ? $df1 * $f / ($df1 * $f + $df2) : null);

        return [
            'key' => $key, 'label' => $label, 'value' => $value, 'f' => $f, 'df1' => $df1, 'df2' => $df2,
            'p' => $p, 'eta2' => $eta, 'noncent' => is_infinite($f) ? null : $df1 * $f, 'kind' => $kind,
        ];
    }

    // ================================================================ Sphericity (Mauchly) dan epsilon

    /**
     * Uji Mauchly dan epsilon untuk matriks kovarians galat hasil transformasi ortonormal (r × r).
     *
     * @param  array<int, array<int, float>>  $eSscp  SSCP galat hasil transformasi (r × r)
     * @param  int  $dfe  derajat bebas galat antar-subjek
     * @param  int  $rank  banyak parameter antar-subjek (n − dfe)
     * @return array{r: int, w: ?float, chi: ?float, df: ?int, p: ?float, gg: float, hf: float, lb: float}
     */
    public function sphericity(array $eSscp, int $dfe, int $rank): array
    {
        $r = count($eSscp);
        if ($r < 2 || $dfe < 1) {
            return ['r' => $r, 'w' => null, 'chi' => null, 'df' => null, 'p' => null, 'gg' => 1.0, 'hf' => 1.0, 'lb' => 1.0];
        }

        $sigma = [];
        foreach ($eSscp as $i => $row) {
            foreach ($row as $j => $x) {
                $sigma[$i][$j] = $x / $dfe;
            }
        }
        $tr = GlmMath::trace($sigma);
        $tr2 = 0.0;
        foreach ($sigma as $row) {
            foreach ($row as $x) {
                $tr2 += $x * $x;
            }
        }
        $gg = $tr2 > 0 ? min(1.0, $tr * $tr / ($r * $tr2)) : 1.0;
        $lb = 1 / $r;

        $denominator = $r * ($dfe - $r * $gg);
        $hf = $denominator > 0 ? ($dfe + $rank) * $r * $gg - 2 : null;
        $hf = $hf === null ? 1.0 : min(1.0, max($lb, $hf / $denominator));

        $logDet = GlmMath::logDet($sigma);
        $w = $chi = $p = null;
        $df = intdiv($r * ($r + 1), 2) - 1;
        if ($logDet !== null && $tr > 0) {
            $logW = $logDet - $r * log($tr / $r);
            $w = min(1.0, exp($logW));
            $chi = -($dfe - (2 * $r * $r + $r + 2) / (6 * $r)) * $logW;
            $chi = max(0.0, $chi);
            $p = LoglinearCalculator::chiSquareUpperP($chi, $df);
        }

        return ['r' => $r, 'w' => $w, 'chi' => $chi, 'df' => $df, 'p' => $p, 'gg' => $gg, 'hf' => $hf, 'lb' => $lb];
    }

    // ================================================================ Kontras dalam-subjek

    /**
     * Kontras polinomial ortonormal (jarak antar level sama): (k − 1) baris, k kolom. Linear, Quadratic, Cubic, ...
     *
     * @return array<int, array<int, float>>
     */
    public static function polynomialContrasts(int $k): array
    {
        $vectors = [];
        for ($d = 0; $d < $k; $d++) {
            $v = [];
            for ($i = 0; $i < $k; $i++) {
                $v[] = ($i - ($k - 1) / 2) ** $d;
            }
            // Gram–Schmidt termodifikasi terhadap vektor sebelumnya
            foreach ($vectors as $u) {
                $dot = 0.0;
                foreach ($v as $i => $x) {
                    $dot += $x * $u[$i];
                }
                foreach ($v as $i => $x) {
                    $v[$i] = $x - $dot * $u[$i];
                }
            }
            $norm = sqrt(array_sum(array_map(fn ($x) => $x * $x, $v)));
            $vectors[] = array_map(fn ($x) => $x / $norm, $v);
        }

        return array_slice($vectors, 1);
    }

    public static function contrastName(int $degree): string
    {
        return match ($degree) {
            1 => 'Linear',
            2 => 'Quadratic',
            3 => 'Cubic',
            default => 'Order '.$degree,
        };
    }

    /**
     * Matriks transformasi ortonormal untuk satu efek dalam-subjek.
     * Faktor yang ikut efek memakai kontras polinomial; faktor lain dirata-ratakan (bobot 1/√L).
     * Variabel diurutkan dengan faktor pertama paling lambat berubah (seperti penomoran (i,j) di SPSS).
     *
     * @param  array<int, int>  $levels  jumlah level tiap faktor dalam-subjek
     * @param  array<int, int>  $effect  indeks faktor yang membentuk efek
     * @return array{m: array<int, array<int, float>>, labels: array<int, string>}
     */
    public static function withinTransform(array $levels, array $effect): array
    {
        $slots = GlmDesign::cartesian($levels);
        $perFactor = [];
        foreach ($levels as $f => $count) {
            if (in_array($f, $effect, true)) {
                $perFactor[$f] = self::polynomialContrasts($count);
            } else {
                $perFactor[$f] = [array_fill(0, $count, 1 / sqrt($count))];
            }
        }

        $rowCounts = array_map(fn ($rows) => count($rows), $perFactor);
        $m = [];
        $labels = [];
        foreach (GlmDesign::cartesian($rowCounts) as $combo) {
            $row = [];
            foreach ($slots as $idx) {
                $v = 1.0;
                foreach ($idx as $f => $level) {
                    $v *= $perFactor[$f][$combo[$f]][$level];
                }
                $row[] = $v;
            }
            $m[] = $row;
            $names = [];
            foreach ($effect as $f) {
                $names[] = self::contrastName($combo[$f] + 1);
            }
            $labels[] = implode(' × ', $names);
        }

        return ['m' => $m, 'labels' => $labels];
    }

    /**
     * M S Mᵀ untuk matriks SSCP S (K × K) dan transformasi M (r × K).
     *
     * @return array<int, array<int, float>>
     */
    public static function transformSscp(array $m, array $s): array
    {
        return GlmMath::mul(GlmMath::mul($m, $s), GlmMath::transpose($m));
    }

    // ================================================================ Perbandingan berganda

    /**
     * Perbandingan berganda antar rata-rata amatan (post hoc SPSS).
     *
     * @param  array<int, array{label: string, mean: float, n: int}>  $groups
     * @return array<int, array{i: string, j: string, diff: float, se: float, p: float, ci: array{0: float, 1: float}}>
     */
    public function postHoc(array $groups, float $mse, int $dfe, string $method, float $alpha): array
    {
        $k = count($groups);
        $pairs = $k * ($k - 1) / 2;
        $rows = [];

        $tCrit = fn (float $a) => CompareMeansCalculator::tCritical($a, $dfe);
        $half = match ($method) {
            'bonferroni' => $tCrit($alpha / $pairs),
            'sidak' => $tCrit(1 - (1 - $alpha) ** (1 / $pairs)),
            'tukey' => GlmMath::qtukey(1 - $alpha, $k, $dfe) / sqrt(2),
            'scheffe' => sqrt(($k - 1) * GlmMath::fCritical($alpha, $k - 1, $dfe)),
            default => $tCrit($alpha),
        };

        for ($a = 0; $a < $k; $a++) {
            for ($b = $a + 1; $b < $k; $b++) {
                $x = $groups[$a];
                $y = $groups[$b];
                $diff = $x['mean'] - $y['mean'];
                $se = sqrt($mse * (1 / $x['n'] + 1 / $y['n']));
                $t = $se > 0 ? $diff / $se : 0.0;
                $lsd = CompareMeansCalculator::tTwoTailedP($t, $dfe);

                $p = match ($method) {
                    'bonferroni' => min(1.0, $lsd * $pairs),
                    'sidak' => 1 - (1 - $lsd) ** $pairs,
                    'scheffe' => CompareMeansCalculator::fUpperP($t * $t / ($k - 1), $k - 1, $dfe),
                    'tukey' => 1 - GlmMath::ptukey(sqrt(2) * abs($t), $k, $dfe),
                    default => $lsd,
                };
                $rows[] = [
                    'i' => $x['label'], 'j' => $y['label'], 'diff' => $diff, 'se' => $se,
                    'p' => min(1.0, max(0.0, $p)), 'ci' => [$diff - $half * $se, $diff + $half * $se],
                ];
            }
        }

        return $rows;
    }

    /**
     * Pembanding berpasangan untuk estimated marginal means ("Compare main effects").
     * $diffSe[i][j] = galat baku selisih rata-rata i dan j.
     *
     * @param  array<int, float>  $means
     * @param  array<int, array<int, float>>  $diffSe
     * @param  array<int, string>  $labels
     * @return array<int, array{i: string, j: string, diff: float, se: float, p: float, ci: array{0: float, 1: float}}>
     */
    public function pairwise(array $means, array $diffSe, array $labels, int $dfe, string $adjust, float $alpha): array
    {
        $k = count($means);
        $pairs = $k * ($k - 1) / 2;
        $half = match ($adjust) {
            'bonferroni' => CompareMeansCalculator::tCritical($alpha / $pairs, $dfe),
            'sidak' => CompareMeansCalculator::tCritical(1 - (1 - $alpha) ** (1 / $pairs), $dfe),
            default => CompareMeansCalculator::tCritical($alpha, $dfe),
        };

        $rows = [];
        for ($a = 0; $a < $k; $a++) {
            for ($b = $a + 1; $b < $k; $b++) {
                $diff = $means[$a] - $means[$b];
                $se = $diffSe[$a][$b];
                $lsd = $se > 0 ? CompareMeansCalculator::tTwoTailedP($diff / $se, $dfe) : 1.0;
                $p = match ($adjust) {
                    'bonferroni' => min(1.0, $lsd * $pairs),
                    'sidak' => 1 - (1 - $lsd) ** $pairs,
                    default => $lsd,
                };
                $rows[] = [
                    'i' => $labels[$a], 'j' => $labels[$b], 'diff' => $diff, 'se' => $se,
                    'p' => min(1.0, max(0.0, $p)), 'ci' => [$diff - $half * $se, $diff + $half * $se],
                ];
            }
        }

        return $rows;
    }

    // ================================================================ Homogenitas

    /**
     * Uji kesamaan matriks kovarians Box's M (aproksimasi F, seperti SPSS).
     *
     * @param  array<int, array<int, array<int, float>>>  $cells  tiap sel: daftar kasus, tiap kasus = vektor p variabel
     * @return ?array{m: float, chi2: float, f: float, df1: float, df2: float, p: float}  null bila ada sel dengan n ≤ p atau kovarians singular
     */
    public function boxM(array $cells): ?array
    {
        $cells = array_values(array_filter($cells, fn ($c) => $c !== []));
        $g = count($cells);
        if ($g < 2) {
            return null;
        }
        $p = count($cells[0][0]);

        $total = 0;
        $pooled = array_fill(0, $p, array_fill(0, $p, 0.0));
        $stats = [];
        foreach ($cells as $cell) {
            $ni = count($cell);
            if ($ni <= $p) {
                return null;
            }
            $mean = array_fill(0, $p, 0.0);
            foreach ($cell as $row) {
                foreach ($row as $j => $x) {
                    $mean[$j] += $x / $ni;
                }
            }
            $ss = array_fill(0, $p, array_fill(0, $p, 0.0));
            foreach ($cell as $row) {
                for ($a = 0; $a < $p; $a++) {
                    for ($b = 0; $b < $p; $b++) {
                        $ss[$a][$b] += ($row[$a] - $mean[$a]) * ($row[$b] - $mean[$b]);
                    }
                }
            }
            $cov = [];
            for ($a = 0; $a < $p; $a++) {
                for ($b = 0; $b < $p; $b++) {
                    $pooled[$a][$b] += $ss[$a][$b];
                    $cov[$a][$b] = $ss[$a][$b] / ($ni - 1);
                }
            }
            $logDet = GlmMath::logDet($cov);
            if ($logDet === null) {
                return null;
            }
            $stats[] = ['n' => $ni, 'logdet' => $logDet];
            $total += $ni;
        }

        $dfTotal = $total - $g;
        for ($a = 0; $a < $p; $a++) {
            for ($b = 0; $b < $p; $b++) {
                $pooled[$a][$b] /= $dfTotal;
            }
        }
        $logPooled = GlmMath::logDet($pooled);
        if ($logPooled === null) {
            return null;
        }

        $m = $dfTotal * $logPooled;
        $sumInv = 0.0;
        $sumInv2 = 0.0;
        foreach ($stats as $st) {
            $m -= ($st['n'] - 1) * $st['logdet'];
            $sumInv += 1 / ($st['n'] - 1);
            $sumInv2 += 1 / (($st['n'] - 1) ** 2);
        }

        $c1 = ($sumInv - 1 / $dfTotal) * (2 * $p * $p + 3 * $p - 1) / (6 * ($p + 1) * ($g - 1));
        $c2 = ($sumInv2 - 1 / ($dfTotal ** 2)) * ($p - 1) * ($p + 2) / (6 * ($g - 1));
        $df1 = $p * ($p + 1) * ($g - 1) / 2;

        if ($c2 > $c1 * $c1) {
            $df2 = ($df1 + 2) / ($c2 - $c1 * $c1);
            $f = $m * (1 - $c1 - $df1 / $df2) / $df1;
        } else {
            $df2 = ($df1 + 2) / ($c1 * $c1 - $c2);
            $b = $df2 / (1 - $c1 + 2 / $df2);
            $f = $df2 * $m / ($df1 * ($b - $m));
        }

        return ['m' => $m, 'chi2' => $m * (1 - $c1), 'f' => $f, 'df1' => $df1, 'df2' => $df2, 'p' => CompareMeansCalculator::fUpperP($f, $df1, $df2)];
    }

    /**
     * Uji sphericity Bartlett untuk matriks kovarians galat (H0: sebanding dengan matriks identitas).
     *
     * @param  array<int, array<int, float>>  $eSscp
     * @return ?array{w: float, chi: float, df: int, p: float}
     */
    public function bartlett(array $eSscp, int $dfe): ?array
    {
        $r = $this->sphericity($eSscp, $dfe, 0);
        if ($r['w'] === null || $r['chi'] === null || $r['df'] === null || $r['p'] === null) {
            return null;
        }

        return ['w' => $r['w'], 'chi' => $r['chi'], 'df' => $r['df'], 'p' => $r['p']];
    }
}
