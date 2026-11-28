<?php

namespace App\Services\Dataset;

/**
 * Perhitungan uji beda rata-rata (menu "Compare Means" ala SPSS):
 * One-Sample T Test, Independent-Samples T Test, Paired-Samples T Test, dan One-Way ANOVA.
 *
 * Logika murni (tanpa Eloquent/HTTP) agar mudah diuji. Distribusi t dan F dihitung lewat
 * fungsi beta tak-lengkap teregularisasi, jadi tidak butuh paket tambahan.
 * Varians dan simpangan baku selalu memakai rumus sampel (pembagi n-1).
 */
final class CompareMeansCalculator
{
    // ================================================================ Deskriptif

    /**
     * @param  array<int, float>  $v
     * @return array{n: int, mean: ?float, sd: ?float, se: ?float, min: ?float, max: ?float}
     */
    public function describe(array $v): array
    {
        $n = count($v);
        if ($n === 0) {
            return ['n' => 0, 'mean' => null, 'sd' => null, 'se' => null, 'min' => null, 'max' => null];
        }

        $mean = array_sum($v) / $n;
        $sd = null;
        if ($n > 1) {
            $ss = 0.0;
            foreach ($v as $x) {
                $ss += ($x - $mean) ** 2;
            }
            $sd = sqrt($ss / ($n - 1));
        }

        return [
            'n' => $n,
            'mean' => $mean,
            'sd' => $sd,
            'se' => $sd === null ? null : $sd / sqrt($n),
            'min' => (float) min($v),
            'max' => (float) max($v),
        ];
    }

    // ================================================================ Means (ala SPSS)

    /**
     * Seluruh statistik sel yang tersedia di Analyze > Compare Means > Means (SPSS 22).
     * Rumus mengikuti SPSS: SD/varians pembagi n-1, skewness G1 dan kurtosis G2 versi sampel (bias terkoreksi).
     * Statistik yang tidak terdefinisi (mis. SD untuk n = 1, skewness untuk n < 3) bernilai null.
     *
     * @param  array<int, float>  $v  nilai sesuai urutan data (dipakai First dan Last)
     * @return array<string, float|int|null>
     */
    public function cellStats(array $v): array
    {
        $v = array_values($v);
        $n = count($v);
        $empty = [
            'n' => 0, 'mean' => null, 'sd' => null, 'se' => null, 'sum' => null, 'min' => null, 'max' => null, 'range' => null,
            'median' => null, 'gmedian' => null, 'first' => null, 'last' => null, 'var' => null,
            'kurt' => null, 'sekurt' => null, 'skew' => null, 'seskew' => null, 'gmean' => null, 'hmean' => null,
        ];
        if ($n === 0) {
            return $empty;
        }

        $d = $this->describe($v);
        $sorted = $v;
        sort($sorted);
        $median = $n % 2 === 1 ? $sorted[intdiv($n, 2)] : ($sorted[$n / 2 - 1] + $sorted[$n / 2]) / 2;

        $sd = $d['sd'];
        $skew = $seSkew = $kurt = $seKurt = null;
        if ($sd !== null && $sd > 0) {
            $m3 = 0.0;
            $m4 = 0.0;
            foreach ($v as $x) {
                $z = ($x - $d['mean']) / $sd;
                $m3 += $z ** 3;
                $m4 += $z ** 4;
            }
            if ($n > 2) {
                $skew = $n / (($n - 1) * ($n - 2)) * $m3;
            }
            if ($n > 3) {
                $kurt = ($n * ($n + 1)) / (($n - 1) * ($n - 2) * ($n - 3)) * $m4 - (3 * ($n - 1) ** 2) / (($n - 2) * ($n - 3));
            }
        }
        if ($n > 2) {
            $seSkew = sqrt((6.0 * $n * ($n - 1)) / (($n - 2) * ($n + 1) * ($n + 3)));
        }
        if ($n > 3 && $seSkew !== null) {
            $seKurt = sqrt(4.0 * ($n * $n - 1) * $seSkew ** 2 / (($n - 3) * ($n + 5)));
        }

        // Geometric mean hanya untuk nilai > 0, harmonic mean tidak boleh ada nilai 0 (kosong di SPSS bila dilanggar).
        $gmean = null;
        if (min($v) > 0) {
            $gmean = exp(array_sum(array_map('log', $v)) / $n);
        }
        $hmean = in_array(0.0, array_map('floatval', $v), true) ? null : $n / array_sum(array_map(fn ($x) => 1 / $x, $v));

        return [
            'n' => $n,
            'mean' => $d['mean'],
            'sd' => $sd,
            'se' => $d['se'],
            'sum' => array_sum($v),
            'min' => $d['min'],
            'max' => $d['max'],
            'range' => $d['max'] - $d['min'],
            'median' => (float) $median,
            'gmedian' => $this->groupedMedian($sorted),
            'first' => $v[0],
            'last' => $v[$n - 1],
            'var' => $sd === null ? null : $sd ** 2,
            'kurt' => $kurt,
            'sekurt' => $seKurt,
            'skew' => $skew,
            'seskew' => $seSkew,
            'gmean' => $gmean,
            'hmean' => $hmean,
        ];
    }

    /**
     * Grouped Median: median untuk data yang nilainya dianggap titik tengah kelas.
     * Tiap nilai unik dipandang sebagai tengah interval selebar w (w = selisih terkecil antar nilai unik berurutan):
     *   GM = L + ((n/2 − CF) / f) × w,  L = batas bawah kelas median, CF = frekuensi kumulatif sebelum kelas itu, f = frekuensi kelas.
     *
     * @param  array<int, float>  $sorted  nilai terurut naik
     */
    private function groupedMedian(array $sorted): ?float
    {
        $n = count($sorted);
        $freq = [];
        foreach ($sorted as $x) {
            $key = (string) $x;
            $freq[$key] = ($freq[$key] ?? 0) + 1;
        }
        $values = array_map('floatval', array_keys($freq));
        sort($values);
        if (count($values) === 1) {
            return $values[0];
        }

        $width = INF;
        for ($i = 1; $i < count($values); $i++) {
            $width = min($width, $values[$i] - $values[$i - 1]);
        }

        $cum = 0;
        foreach ($values as $x) {
            $f = $freq[(string) $x];
            if ($cum + $f >= $n / 2) {
                return ($x - $width / 2) + (($n / 2 - $cum) / $f) * $width;
            }
            $cum += $f;
        }

        return null;
    }

    /**
     * ANOVA tabel Means: Between Groups (Combined), Within Groups, Total, plus Eta dan — bila $x diberikan —
     * uji linearitas (Linearity, Deviation from Linearity, R, R Squared). Sama dengan opsi
     * "Anova table and eta" dan "Test for linearity" di SPSS.
     *
     * @param  array<string, array<int, float>>  $groups  label kategori => nilai dependen
     * @param  array<string, float>|null  $x  label kategori => nilai numerik variabel independen
     * @return array<string, mixed>|null  null bila < 2 kategori atau derajat bebas galat ≤ 0
     */
    public function meansAnova(array $groups, ?array $x = null): ?array
    {
        $groups = array_filter($groups, fn ($g) => count($g) > 0);
        $core = $this->anovaCore($groups);
        if ($core === null) {
            return null;
        }

        $k = count($groups);
        $n = array_sum(array_map('count', $groups));
        $grand = array_sum(array_map('array_sum', $groups)) / $n;
        $sst = 0.0;
        foreach ($groups as $g) {
            foreach ($g as $y) {
                $sst += ($y - $grand) ** 2;
            }
        }

        $eta2 = $sst > 0 ? min(1.0, $core['ss_between'] / $sst) : null;

        $out = [
            'k' => $k,
            'n' => $n,
            'core' => $core,
            'ss_total' => $sst,
            'df_total' => $n - 1,
            'eta' => $eta2 === null ? null : sqrt($eta2),
            'eta2' => $eta2,
            'lin' => null,
        ];

        if ($x === null || $k < 2) {
            return $out;
        }

        // x konstan dalam kategori, sehingga Sxy dan Sxx cukup dihitung dari rata-rata kategori.
        $xBar = 0.0;
        foreach ($groups as $label => $g) {
            $xBar += count($g) * $x[$label];
        }
        $xBar /= $n;

        $sxx = 0.0;
        $sxy = 0.0;
        foreach ($groups as $label => $g) {
            $dx = $x[$label] - $xBar;
            $sxx += count($g) * $dx ** 2;
            $sxy += count($g) * $dx * (array_sum($g) / count($g) - $grand);
        }
        if ($sxx <= 0) {
            return $out;
        }

        $ssLin = min($core['ss_between'], $sxy ** 2 / $sxx);
        $msw = $core['ms_within'];
        $dfw = $core['df_within'];
        $test = function (float $ms, int $df) use ($msw, $dfw): array {
            if ($msw <= 0) {
                return [null, $ms > 0 ? 0.0 : null]; // galat nol: F tak terdefinisi
            }
            $f = $ms / $msw;

            return [$f, self::fUpperP($f, $df, $dfw)];
        };

        [$fLin, $pLin] = $test($ssLin, 1);
        $ssDev = max(0.0, $core['ss_between'] - $ssLin);
        $dfDev = $k - 2;
        $msDev = $dfDev > 0 ? $ssDev / $dfDev : null;
        [$fDev, $pDev] = $dfDev > 0 ? $test($msDev, $dfDev) : [null, null];

        $out['lin'] = [
            'ss_lin' => $ssLin, 'df_lin' => 1, 'ms_lin' => $ssLin, 'f_lin' => $fLin, 'p_lin' => $pLin,
            'ss_dev' => $dfDev > 0 ? $ssDev : null, 'df_dev' => $dfDev > 0 ? $dfDev : null, 'ms_dev' => $msDev, 'f_dev' => $fDev, 'p_dev' => $pDev,
            'r' => $sst > 0 ? $sxy / sqrt($sxx * $sst) : null,
            'r2' => $sst > 0 ? $ssLin / $sst : null,
        ];

        return $out;
    }

    // ================================================================ Uji t

    /**
     * One-Sample T Test: H0 rata-rata populasi = $mu.
     *
     * @param  array<int, float>  $x
     * @return array<string, mixed>|null  null bila n < 2 atau data tidak bervariasi
     */
    public function oneSample(array $x, float $mu, float $conf = 0.95): ?array
    {
        $d = $this->describe($x);
        if ($d['n'] < 2 || ! $d['sd']) {
            return null;
        }

        $df = $d['n'] - 1;
        $diff = $d['mean'] - $mu;
        $t = $diff / $d['se'];
        $p = self::tTwoTailedP($t, $df);
        $crit = self::tCritical(1 - $conf, $df);

        return [
            'desc' => $d,
            'mu' => $mu,
            't' => $t,
            'df' => $df,
            'p2' => $p,
            'p1' => $p / 2,
            'diff' => $diff,
            'ci' => [$diff - $crit * $d['se'], $diff + $crit * $d['se']],
            'cohen_d' => $diff / $d['sd'],
        ];
    }

    /**
     * Paired-Samples T Test untuk dua deret berpasangan (selisih = a − b).
     *
     * @param  array<int, float>  $a
     * @param  array<int, float>  $b
     * @return array<string, mixed>|null
     */
    public function paired(array $a, array $b, float $conf = 0.95): ?array
    {
        $n = min(count($a), count($b));
        if ($n < 2) {
            return null;
        }

        $diffs = [];
        for ($i = 0; $i < $n; $i++) {
            $diffs[] = $a[$i] - $b[$i];
        }

        $dd = $this->describe($diffs);
        if (! $dd['sd']) {
            return null;
        }

        $df = $n - 1;
        $t = $dd['mean'] / $dd['se'];
        $crit = self::tCritical(1 - $conf, $df);

        $r = $this->pearson($a, $b);
        $rp = null;
        if ($r !== null && $n > 2) {
            $rp = abs($r) >= 1 ? 0.0 : self::tTwoTailedP($r * sqrt(($n - 2) / (1 - $r * $r)), $n - 2);
        }

        return [
            'a' => $this->describe($a),
            'b' => $this->describe($b),
            'diff' => $dd,
            'r' => $r,
            'r_p' => $rp,
            't' => $t,
            'df' => $df,
            'p2' => self::tTwoTailedP($t, $df),
            'ci' => [$dd['mean'] - $crit * $dd['se'], $dd['mean'] + $crit * $dd['se']],
            'cohen_dz' => $dd['mean'] / $dd['sd'],
        ];
    }

    /**
     * Independent-Samples T Test (selisih = rata-rata 1 − rata-rata 2), lengkap dengan uji Levene,
     * baris "varians sama" (pooled) dan "varians tidak sama" (Welch).
     *
     * @param  array<int, float>  $x1
     * @param  array<int, float>  $x2
     * @return array<string, mixed>|null
     */
    public function independent(array $x1, array $x2, float $conf = 0.95): ?array
    {
        $d1 = $this->describe($x1);
        $d2 = $this->describe($x2);
        if ($d1['n'] < 2 || $d2['n'] < 2) {
            return null;
        }

        $v1 = $d1['sd'] ** 2;
        $v2 = $d2['sd'] ** 2;
        $n1 = $d1['n'];
        $n2 = $d2['n'];
        $diff = $d1['mean'] - $d2['mean'];
        $alpha = 1 - $conf;

        // Varians sama (pooled)
        $dfPooled = $n1 + $n2 - 2;
        $sp2 = (($n1 - 1) * $v1 + ($n2 - 1) * $v2) / $dfPooled;
        $sePooled = sqrt($sp2 * (1 / $n1 + 1 / $n2));

        // Varians tidak sama (Welch)
        $seW = sqrt($v1 / $n1 + $v2 / $n2);
        $welchDenom = (($v1 / $n1) ** 2) / ($n1 - 1) + (($v2 / $n2) ** 2) / ($n2 - 1);

        if ($sePooled <= 0 || $seW <= 0 || $welchDenom <= 0) {
            return null; // kedua kelompok konstan: statistik t tidak terdefinisi
        }

        $dfWelch = ($seW ** 4) / $welchDenom;

        $row = function (float $se, float $df) use ($diff, $alpha) {
            $t = $diff / $se;
            $crit = self::tCritical($alpha, $df);

            return [
                't' => $t, 'df' => $df, 'p2' => self::tTwoTailedP($t, $df),
                'diff' => $diff, 'se' => $se, 'ci' => [$diff - $crit * $se, $diff + $crit * $se],
            ];
        };

        return [
            'g1' => $d1,
            'g2' => $d2,
            'levene' => $this->levene([$x1, $x2]),
            'pooled' => $row($sePooled, $dfPooled),
            'welch' => $row($seW, $dfWelch),
            'cohen_d' => $diff / sqrt($sp2),
        ];
    }

    // ================================================================ ANOVA

    /**
     * One-Way ANOVA + uji Levene + Welch + post hoc Bonferroni.
     *
     * @param  array<string, array<int, float>>  $groups  label kelompok => nilai
     * @return array<string, mixed>|null  null bila < 2 kelompok atau derajat bebas galat ≤ 0
     */
    public function anova(array $groups, float $conf = 0.95): ?array
    {
        $groups = array_filter($groups, fn ($g) => count($g) > 0);
        $k = count($groups);
        $total = array_sum(array_map('count', $groups));
        if ($k < 2 || $total - $k <= 0) {
            return null;
        }

        $core = $this->anovaCore(array_values($groups));
        if ($core === null) {
            return null;
        }

        $alpha = 1 - $conf;
        $desc = [];
        foreach ($groups as $label => $values) {
            $d = $this->describe($values);
            $ci = null;
            if ($d['se'] !== null) {
                $crit = self::tCritical($alpha, $d['n'] - 1);
                $ci = [$d['mean'] - $crit * $d['se'], $d['mean'] + $crit * $d['se']];
            }
            $desc[] = ['label' => (string) $label] + $d + ['ci' => $ci];
        }

        // Post hoc Bonferroni memakai MS galat gabungan.
        $post = [];
        if ($k <= 10) {
            $m = $k * ($k - 1) / 2;
            $alphaAdj = $alpha / $m;
            $critAdj = self::tCritical($alphaAdj, $core['df_within']);
            for ($i = 0; $i < $k; $i++) {
                for ($j = $i + 1; $j < $k; $j++) {
                    $a = $desc[$i];
                    $b = $desc[$j];
                    $diff = $a['mean'] - $b['mean'];
                    $se = sqrt($core['ms_within'] * (1 / $a['n'] + 1 / $b['n']));
                    $p = $se > 0 ? min(1.0, self::tTwoTailedP($diff / $se, $core['df_within']) * $m) : ($diff == 0 ? 1.0 : 0.0);
                    $post[] = [
                        'i' => $a['label'], 'j' => $b['label'], 'diff' => $diff, 'se' => $se, 'p' => $p,
                        'ci' => [$diff - $critAdj * $se, $diff + $critAdj * $se],
                    ];
                }
            }
        }

        $ssTotal = $core['ss_between'] + $core['ss_within'];

        return [
            'desc' => $desc,
            'k' => $k,
            'n_total' => $total,
            'core' => $core,
            'ss_total' => $ssTotal,
            'df_total' => $total - 1,
            'levene' => $this->levene(array_values($groups)),
            'welch' => $this->welchAnova(array_values($groups)),
            'post' => $post,
            'eta2' => $ssTotal > 0 ? $core['ss_between'] / $ssTotal : null,
            'omega2' => $ssTotal + $core['ms_within'] > 0
                ? max(0.0, ($core['ss_between'] - ($k - 1) * $core['ms_within']) / ($ssTotal + $core['ms_within']))
                : null,
        ];
    }

    /**
     * @param  array<int, array<int, float>>  $groups
     * @return array{ss_between: float, ss_within: float, df_between: int, df_within: int, ms_between: float, ms_within: float, f: ?float, p: ?float}|null
     */
    private function anovaCore(array $groups): ?array
    {
        $k = count($groups);
        $n = 0;
        $sum = 0.0;
        foreach ($groups as $g) {
            $n += count($g);
            $sum += array_sum($g);
        }
        if ($k < 2 || $n - $k <= 0) {
            return null;
        }

        $grand = $sum / $n;
        $ssb = 0.0;
        $ssw = 0.0;
        foreach ($groups as $g) {
            $m = array_sum($g) / count($g);
            $ssb += count($g) * ($m - $grand) ** 2;
            foreach ($g as $x) {
                $ssw += ($x - $m) ** 2;
            }
        }

        $dfb = $k - 1;
        $dfw = $n - $k;
        $msb = $ssb / $dfb;
        $msw = $ssw / $dfw;

        $f = null;
        $p = null;
        if ($msw > 0) {
            $f = $msb / $msw;
            $p = self::fUpperP($f, $dfb, $dfw);
        } elseif ($msb > 0) {
            $p = 0.0; // semua kelompok konstan tetapi rata-ratanya berbeda
        }

        return [
            'ss_between' => $ssb, 'ss_within' => $ssw, 'df_between' => $dfb, 'df_within' => $dfw,
            'ms_between' => $msb, 'ms_within' => $msw, 'f' => $f, 'p' => $p,
        ];
    }

    /**
     * Uji Levene (berbasis rata-rata, seperti "Based on Mean" di SPSS).
     *
     * @param  array<int, array<int, float>>  $groups
     * @return array{f: float, df1: int, df2: int, p: float}|null
     */
    public function levene(array $groups): ?array
    {
        $dev = [];
        foreach ($groups as $g) {
            if ($g === []) {
                continue;
            }
            $m = array_sum($g) / count($g);
            $dev[] = array_map(fn ($x) => abs($x - $m), $g);
        }

        $core = count($dev) >= 2 ? $this->anovaCore($dev) : null;
        if ($core === null || $core['f'] === null) {
            return null;
        }

        return ['f' => $core['f'], 'df1' => $core['df_between'], 'df2' => $core['df_within'], 'p' => $core['p']];
    }

    /**
     * Uji Welch (robust terhadap varians yang tidak sama).
     *
     * @param  array<int, array<int, float>>  $groups
     * @return array{f: float, df1: int, df2: float, p: float}|null  null bila ada kelompok n < 2 atau konstan
     */
    public function welchAnova(array $groups): ?array
    {
        $k = count($groups);
        $w = [];
        $m = [];
        $nn = [];
        foreach ($groups as $g) {
            $d = $this->describe($g);
            if ($d['n'] < 2 || ! $d['sd']) {
                return null;
            }
            $w[] = $d['n'] / ($d['sd'] ** 2);
            $m[] = $d['mean'];
            $nn[] = $d['n'];
        }

        $sw = array_sum($w);
        $mw = 0.0;
        foreach ($w as $i => $wi) {
            $mw += $wi * $m[$i];
        }
        $mw /= $sw;

        $a = 0.0;
        $lambda = 0.0;
        foreach ($w as $i => $wi) {
            $a += $wi * ($m[$i] - $mw) ** 2;
            $lambda += (1 - $wi / $sw) ** 2 / ($nn[$i] - 1);
        }
        $a /= ($k - 1);
        $b = 1 + 2 * ($k - 2) / ($k * $k - 1) * $lambda;
        $f = $a / $b;
        $df2 = ($k * $k - 1) / (3 * $lambda);

        return ['f' => $f, 'df1' => $k - 1, 'df2' => $df2, 'p' => self::fUpperP($f, $k - 1, $df2)];
    }

    /**
     * @param  array<int, float>  $x
     * @param  array<int, float>  $y
     */
    private function pearson(array $x, array $y): ?float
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

        return ($sxx <= 0 || $syy <= 0) ? null : $sxy / sqrt($sxx * $syy);
    }

    // ================================================================ Distribusi

    /** Nilai-p dua sisi untuk statistik t dengan derajat bebas $df. */
    public static function tTwoTailedP(float $t, float $df): float
    {
        if (is_nan($t) || $df <= 0) {
            return 1.0;
        }
        if (is_infinite($t)) {
            return 0.0;
        }

        return min(1.0, max(0.0, self::betai($df / 2, 0.5, $df / ($df + $t * $t))));
    }

    /** Nilai-p sisi atas untuk statistik F. */
    public static function fUpperP(float $f, float $df1, float $df2): float
    {
        if (is_nan($f) || $f <= 0) {
            return 1.0;
        }
        if (is_infinite($f)) {
            return 0.0;
        }

        return min(1.0, max(0.0, self::betai($df2 / 2, $df1 / 2, $df2 / ($df2 + $df1 * $f))));
    }

    /** Nilai kritis t dua sisi: t sehingga P(|T| > t) = $alpha. */
    public static function tCritical(float $alpha, float $df): float
    {
        $lo = 0.0;
        $hi = 1.0;
        while (self::tTwoTailedP($hi, $df) > $alpha && $hi < 1e8) {
            $hi *= 2;
        }
        for ($i = 0; $i < 100; $i++) {
            $mid = ($lo + $hi) / 2;
            if (self::tTwoTailedP($mid, $df) > $alpha) {
                $lo = $mid;
            } else {
                $hi = $mid;
            }
        }

        return ($lo + $hi) / 2;
    }

    /** Fungsi beta tak-lengkap teregularisasi I_x(a, b). */
    public static function betai(float $a, float $b, float $x): float
    {
        if ($x <= 0) {
            return 0.0;
        }
        if ($x >= 1) {
            return 1.0;
        }

        $front = exp(self::lgamma($a + $b) - self::lgamma($a) - self::lgamma($b) + $a * log($x) + $b * log(1 - $x));

        return $x < ($a + 1) / ($a + $b + 2)
            ? $front * self::betaContinuedFraction($a, $b, $x) / $a
            : 1 - $front * self::betaContinuedFraction($b, $a, 1 - $x) / $b;
    }

    private static function betaContinuedFraction(float $a, float $b, float $x): float
    {
        $tiny = 1e-300;
        $qab = $a + $b;
        $qap = $a + 1;
        $qam = $a - 1;
        $c = 1.0;
        $d = 1 - $qab * $x / $qap;
        $d = abs($d) < $tiny ? $tiny : $d;
        $d = 1 / $d;
        $h = $d;

        for ($m = 1; $m <= 500; $m++) {
            $m2 = 2 * $m;

            $aa = $m * ($b - $m) * $x / (($qam + $m2) * ($a + $m2));
            $d = 1 + $aa * $d;
            $d = abs($d) < $tiny ? $tiny : $d;
            $c = 1 + $aa / $c;
            $c = abs($c) < $tiny ? $tiny : $c;
            $d = 1 / $d;
            $h *= $d * $c;

            $aa = -($a + $m) * ($qab + $m) * $x / (($a + $m2) * ($qap + $m2));
            $d = 1 + $aa * $d;
            $d = abs($d) < $tiny ? $tiny : $d;
            $c = 1 + $aa / $c;
            $c = abs($c) < $tiny ? $tiny : $c;
            $d = 1 / $d;
            $delta = $d * $c;
            $h *= $delta;

            if (abs($delta - 1) < 3e-16) {
                break;
            }
        }

        return $h;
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
}
