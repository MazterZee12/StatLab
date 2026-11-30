<?php

namespace App\Services\Dataset;

/**
 * Alat hitung murni untuk General Linear Model: aljabar matriks kecil dan fungsi distribusi.
 *
 * Distribusi t, F, dan chi-square memakai fungsi yang sudah ada di CompareMeansCalculator / LoglinearCalculator.
 * Di sini ditambahkan yang belum ada: kuantil F, distribusi F non-sentral (Observed Power SPSS),
 * serta distribusi studentized range (post hoc Tukey) mengikuti algoritma Copenhaver & Holland (1988).
 */
final class GlmMath
{
    // ================================================================ Matriks

    /**
     * @param  array<int, array<int, float>>  $a
     * @param  array<int, array<int, float>>  $b
     * @return array<int, array<int, float>>
     */
    public static function mul(array $a, array $b): array
    {
        $n = count($a);
        $m = count($b);
        $p = $m > 0 ? count($b[0]) : 0;
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $row = array_fill(0, $p, 0.0);
            for ($k = 0; $k < $m; $k++) {
                $aik = $a[$i][$k];
                if ($aik == 0.0) {
                    continue;
                }
                $bk = $b[$k];
                for ($j = 0; $j < $p; $j++) {
                    $row[$j] += $aik * $bk[$j];
                }
            }
            $out[] = $row;
        }

        return $out;
    }

    /** @param  array<int, array<int, float>>  $a */
    public static function transpose(array $a): array
    {
        if ($a === []) {
            return [];
        }
        $out = [];
        foreach (array_keys($a[0]) as $j) {
            $out[$j] = array_column($a, $j);
        }

        return $out;
    }

    public static function identity(int $n): array
    {
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $row = array_fill(0, $n, 0.0);
            $row[$i] = 1.0;
            $out[] = $row;
        }

        return $out;
    }

    public static function trace(array $a): float
    {
        $t = 0.0;
        foreach ($a as $i => $row) {
            $t += $row[$i];
        }

        return $t;
    }

    /**
     * Faktor Cholesky bawah L (A = L Lᵀ). Null bila A tidak positif-pasti.
     *
     * @param  array<int, array<int, float>>  $a
     * @return ?array<int, array<int, float>>
     */
    public static function cholesky(array $a): ?array
    {
        $n = count($a);
        $l = array_fill(0, $n, array_fill(0, $n, 0.0));
        $scale = 0.0;
        for ($i = 0; $i < $n; $i++) {
            $scale = max($scale, abs($a[$i][$i]));
        }
        for ($i = 0; $i < $n; $i++) {
            for ($j = 0; $j <= $i; $j++) {
                $sum = $a[$i][$j];
                for ($k = 0; $k < $j; $k++) {
                    $sum -= $l[$i][$k] * $l[$j][$k];
                }
                if ($i === $j) {
                    if ($sum <= 1e-12 * max($scale, 1e-300)) {
                        return null;
                    }
                    $l[$i][$j] = sqrt($sum);
                } else {
                    $l[$i][$j] = $sum / $l[$j][$j];
                }
            }
        }

        return $l;
    }

    /** log|A| untuk matriks simetris positif-pasti; null bila bukan positif-pasti. */
    public static function logDet(array $a): ?float
    {
        $l = self::cholesky($a);
        if ($l === null) {
            return null;
        }
        $s = 0.0;
        foreach ($l as $i => $row) {
            $s += log($row[$i]);
        }

        return 2 * $s;
    }

    /**
     * Invers matriks simetris positif-pasti lewat Cholesky. Null bila singular.
     *
     * @return ?array<int, array<int, float>>
     */
    public static function invertSym(array $a): ?array
    {
        $l = self::cholesky($a);
        if ($l === null) {
            return null;
        }
        $n = count($a);
        // Invers L (segitiga bawah)
        $li = array_fill(0, $n, array_fill(0, $n, 0.0));
        for ($i = 0; $i < $n; $i++) {
            $li[$i][$i] = 1 / $l[$i][$i];
            for ($j = 0; $j < $i; $j++) {
                $s = 0.0;
                for ($k = $j; $k < $i; $k++) {
                    $s += $l[$i][$k] * $li[$k][$j];
                }
                $li[$i][$j] = -$s / $l[$i][$i];
            }
        }
        // A⁻¹ = L⁻ᵀ L⁻¹
        $inv = array_fill(0, $n, array_fill(0, $n, 0.0));
        for ($i = 0; $i < $n; $i++) {
            for ($j = 0; $j <= $i; $j++) {
                $s = 0.0;
                for ($k = $i; $k < $n; $k++) {
                    $s += $li[$k][$i] * $li[$k][$j];
                }
                $inv[$i][$j] = $s;
                $inv[$j][$i] = $s;
            }
        }

        return $inv;
    }

    /**
     * Nilai eigen matriks simetris (Jacobi), terurut menurun.
     *
     * @param  array<int, array<int, float>>  $a
     * @return array<int, float>
     */
    public static function eigenvaluesSym(array $a): array
    {
        $n = count($a);
        for ($sweep = 0; $sweep < 100; $sweep++) {
            $off = 0.0;
            for ($i = 0; $i < $n; $i++) {
                for ($j = $i + 1; $j < $n; $j++) {
                    $off += $a[$i][$j] * $a[$i][$j];
                }
            }
            if ($off < 1e-30) {
                break;
            }
            for ($p = 0; $p < $n - 1; $p++) {
                for ($q = $p + 1; $q < $n; $q++) {
                    if (abs($a[$p][$q]) < 1e-300) {
                        continue;
                    }
                    $theta = ($a[$q][$q] - $a[$p][$p]) / (2 * $a[$p][$q]);
                    $t = ($theta >= 0 ? 1 : -1) / (abs($theta) + sqrt($theta * $theta + 1));
                    $c = 1 / sqrt($t * $t + 1);
                    $s = $t * $c;
                    for ($k = 0; $k < $n; $k++) {
                        $akp = $a[$k][$p];
                        $akq = $a[$k][$q];
                        $a[$k][$p] = $c * $akp - $s * $akq;
                        $a[$k][$q] = $s * $akp + $c * $akq;
                    }
                    for ($k = 0; $k < $n; $k++) {
                        $apk = $a[$p][$k];
                        $aqk = $a[$q][$k];
                        $a[$p][$k] = $c * $apk - $s * $aqk;
                        $a[$q][$k] = $s * $apk + $c * $aqk;
                    }
                }
            }
        }
        $values = [];
        for ($i = 0; $i < $n; $i++) {
            $values[] = $a[$i][$i];
        }
        rsort($values);

        return $values;
    }

    /**
     * Nilai eigen E⁻¹H (E positif-pasti, H semi-positif), terurut menurun dan tidak negatif.
     * Dihitung lewat L⁻¹ H L⁻ᵀ dengan E = L Lᵀ supaya matriksnya simetris.
     *
     * @return ?array<int, float>  null bila E singular
     */
    public static function hypothesisEigenvalues(array $h, array $e): ?array
    {
        $l = self::cholesky($e);
        if ($l === null) {
            return null;
        }
        $n = count($e);
        // X = L⁻¹ H (substitusi maju), lalu M = X L⁻ᵀ = (L⁻¹ Xᵀ)ᵀ
        $solve = function (array $b) use ($l, $n): array {
            $x = [];
            for ($i = 0; $i < $n; $i++) {
                $row = $b[$i];
                for ($k = 0; $k < $i; $k++) {
                    $f = $l[$i][$k];
                    if ($f != 0.0) {
                        foreach ($row as $j => $_) {
                            $row[$j] -= $f * $x[$k][$j];
                        }
                    }
                }
                foreach ($row as $j => $_) {
                    $row[$j] /= $l[$i][$i];
                }
                $x[$i] = $row;
            }

            return $x;
        };
        $x = $solve($h);
        $m = self::transpose($solve(self::transpose($x)));
        // simetriskan untuk membuang galat pembulatan
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                $v = ($m[$i][$j] + $m[$j][$i]) / 2;
                $m[$i][$j] = $v;
                $m[$j][$i] = $v;
            }
        }

        return array_map(fn ($v) => max(0.0, $v), self::eigenvaluesSym($m));
    }

    // ================================================================ Distribusi: t, F, chi-square

    /** Nilai kritis F sisi atas: f sehingga P(F > f) = $alpha. */
    public static function fCritical(float $alpha, float $df1, float $df2): float
    {
        $lo = 0.0;
        $hi = 1.0;
        while (CompareMeansCalculator::fUpperP($hi, $df1, $df2) > $alpha && $hi < 1e12) {
            $hi *= 2;
        }
        for ($i = 0; $i < 200; $i++) {
            $mid = ($lo + $hi) / 2;
            if (CompareMeansCalculator::fUpperP($mid, $df1, $df2) > $alpha) {
                $lo = $mid;
            } else {
                $hi = $mid;
            }
        }

        return ($lo + $hi) / 2;
    }

    /**
     * Observed Power SPSS: P(F' > F kritis) dengan F' berdistribusi F non-sentral (λ = df1 × F amatan).
     * P(F' ≤ f) = Σ Poisson(j; λ/2) · I_x(df1/2 + j, df2/2), x = df1 f / (df1 f + df2).
     */
    public static function observedPower(float $df1, float $df2, float $lambda, float $alpha): float
    {
        if ($df1 <= 0 || $df2 <= 0 || $lambda < 0 || is_nan($lambda)) {
            return 0.0;
        }
        $fCrit = self::fCritical($alpha, $df1, $df2);
        $x = $df1 * $fCrit / ($df1 * $fCrit + $df2);
        $half = $lambda / 2;
        if ($half <= 0) {
            return $alpha;
        }
        if ($half > 4000) {
            return 1.0;
        }

        $logW = -$half;           // log bobot Poisson j = 0
        $cdf = 0.0;
        $jMax = (int) ($half + 12 * sqrt($half) + 60);
        for ($j = 0; $j <= $jMax; $j++) {
            if ($j > 0) {
                $logW += log($half) - log($j);
            }
            $w = exp($logW);
            if ($w > 1e-300) {
                $cdf += $w * CompareMeansCalculator::betai($df1 / 2 + $j, $df2 / 2, $x);
            }
            if ($j > $half && $w < 1e-18) {
                break;
            }
        }

        return min(1.0, max(0.0, 1 - $cdf));
    }

    // ================================================================ Distribusi: studentized range (Tukey)

    /** Fungsi sebaran normal baku P(Z ≤ x). */
    public static function normalCdf(float $x): float
    {
        $p = CorrelateCalculator::normalTwoTailedP($x); // P(|Z| > |x|)

        return $x >= 0 ? 1 - $p / 2 : $p / 2;
    }

    /**
     * Titik dan bobot Gauss–Legendre sisi positif untuk n titik genap (dihitung dengan iterasi Newton).
     *
     * @return array{0: array<int, float>, 1: array<int, float>}
     */
    private static function legendre(int $n): array
    {
        static $cache = [];
        if (isset($cache[$n])) {
            return $cache[$n];
        }
        $x = [];
        $w = [];
        for ($i = 0; $i < intdiv($n, 2); $i++) {
            $z = cos(M_PI * ($i + 0.75) / ($n + 0.5));
            for ($it = 0; $it < 100; $it++) {
                $p1 = 1.0;
                $p2 = 0.0;
                for ($j = 1; $j <= $n; $j++) {
                    $p3 = $p2;
                    $p2 = $p1;
                    $p1 = ((2 * $j - 1) * $z * $p2 - ($j - 1) * $p3) / $j;
                }
                $pp = $n * ($z * $p1 - $p2) / ($z * $z - 1);
                $dz = $p1 / $pp;
                $z -= $dz;
                if (abs($dz) < 1e-15) {
                    break;
                }
            }
            $x[] = $z;
            $w[] = 2 / ((1 - $z * $z) * $pp * $pp);
        }

        return $cache[$n] = [$x, $w];
    }

    /** Peluang range terstudentkan untuk df tak hingga (bagian dalam integral Hartley). */
    private static function wprob(float $w, float $rr, float $cc): float
    {
        [$xleg, $aleg] = self::legendre(12);
        $nleg = 12;
        $ihalf = 6;
        $c1 = -30.0;
        $c2 = -50.0;
        $c3 = 60.0;
        $bb = 8.0;
        $wlar = 3.0;

        $qsqz = $w * 0.5;
        if ($qsqz >= $bb) {
            return 1.0;
        }

        $prW = 2 * self::normalCdf($qsqz) - 1;
        $prW = $prW >= exp($c2 / $cc) ? $prW ** $cc : 0.0;

        $wincr = $w > $wlar ? 2 : 3;
        $blb = $qsqz;
        $binc = ($bb - $qsqz) / $wincr;
        $bub = $blb + $binc;
        $einsum = 0.0;
        $cc1 = $cc - 1.0;

        for ($wi = 1; $wi <= $wincr; $wi++) {
            $elsum = 0.0;
            $a = 0.5 * ($bub + $blb);
            $b = 0.5 * ($bub - $blb);

            for ($jj = 1; $jj <= $nleg; $jj++) {
                if ($ihalf < $jj) {
                    $j = ($nleg - $jj) + 1;
                    $xx = $xleg[$j - 1];
                } else {
                    $j = $jj;
                    $xx = -$xleg[$j - 1];
                }
                $c = $b * $xx;
                $ac = $a + $c;
                $qexpo = $ac * $ac;
                if ($qexpo > $c3) {
                    break;
                }
                $pplus = 2 * self::normalCdf($ac);
                $pminus = 2 * self::normalCdf($ac - $w);
                $rinsum = ($pplus * 0.5) - ($pminus * 0.5);
                if ($rinsum >= exp($c1 / $cc1)) {
                    $rinsum = ($aleg[$j - 1] * exp(-(0.5 * $qexpo))) * ($rinsum ** $cc1);
                    $elsum += $rinsum;
                }
            }
            $elsum *= ((2.0 * $b) * $cc) / sqrt(2 * M_PI);
            $einsum += $elsum;
            $blb = $bub;
            $bub += $binc;
        }

        $prW += $einsum;
        if ($prW <= exp($c1 / $rr)) {
            return 0.0;
        }
        $prW = $prW ** $rr;

        return $prW >= 1.0 ? 1.0 : $prW;
    }

    /** P(Q ≤ q) untuk range terstudentkan dari $k rata-rata dengan $df derajat bebas galat. */
    public static function ptukey(float $q, float $k, float $df): float
    {
        if ($q <= 0) {
            return 0.0;
        }
        if ($df < 2 || $k < 2) {
            return NAN;
        }
        if (is_infinite($q)) {
            return 1.0;
        }
        if ($df > 25000) {
            return self::wprob($q, 1.0, $k);
        }

        [$xlegq, $alegq] = self::legendre(16);
        $nlegq = 16;
        $ihalfq = 8;
        $eps1 = -30.0;
        $eps2 = 1.0e-14;

        $f2 = $df * 0.5;
        $f2lf = (($f2 * log($df)) - ($df * M_LN2)) - self::lgamma($f2);
        $f21 = $f2 - 1.0;
        $ff4 = $df * 0.25;
        $ulen = match (true) {
            $df <= 100 => 1.0,
            $df <= 800 => 0.5,
            $df <= 5000 => 0.25,
            default => 0.125,
        };
        $f2lf += log($ulen);

        $ans = 0.0;
        $otsum = 0.0;
        for ($i = 1; $i <= 50; $i++) {
            $otsum = 0.0;
            $twa1 = (2 * $i - 1) * $ulen;

            for ($jj = 1; $jj <= $nlegq; $jj++) {
                if ($ihalfq < $jj) {
                    $j = $jj - $ihalfq - 1;
                    $t1 = ($f2lf + ($f21 * log($twa1 + ($xlegq[$j] * $ulen)))) - ($xlegq[$j] * $ulen + $twa1) * $ff4;
                } else {
                    $j = $jj - 1;
                    $t1 = ($f2lf + ($f21 * log($twa1 - ($xlegq[$j] * $ulen)))) + ($xlegq[$j] * $ulen - $twa1) * $ff4;
                }

                if ($t1 >= $eps1) {
                    $qsqz = $ihalfq < $jj
                        ? $q * sqrt(($xlegq[$j] * $ulen + $twa1) * 0.5)
                        : $q * sqrt((-($xlegq[$j] * $ulen) + $twa1) * 0.5);
                    $wprb = self::wprob($qsqz, 1.0, $k);
                    $otsum += ($wprb * $alegq[$j]) * exp($t1);
                }
            }

            if ($i * $ulen >= 1.0 && $otsum <= $eps2) {
                break;
            }
            $ans += $otsum;
        }

        return min(1.0, $ans);
    }

    /** Kuantil range terstudentkan: q sehingga P(Q ≤ q) = $p. */
    public static function qtukey(float $p, float $k, float $df): float
    {
        $lo = 0.0;
        $hi = 2.0;
        while (self::ptukey($hi, $k, $df) < $p && $hi < 1e4) {
            $lo = $hi;
            $hi *= 2;
        }
        for ($i = 0; $i < 60; $i++) {
            $mid = ($lo + $hi) / 2;
            if (self::ptukey($mid, $k, $df) < $p) {
                $lo = $mid;
            } else {
                $hi = $mid;
            }
            if ($hi - $lo < 1e-10 * $hi) {
                break;
            }
        }

        return ($lo + $hi) / 2;
    }

    /** Logaritma fungsi gamma (Lanczos). */
    public static function lgamma(float $x): float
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
