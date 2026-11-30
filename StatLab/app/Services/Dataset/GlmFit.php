<?php

namespace App\Services\Dataset;

/**
 * Menyesuaikan model linear multivariat  Y = X B + galat  (Y: n × K, K = 1 untuk model univariat)
 * dan menghitung matriks jumlah kuadrat & hasil kali silang (SSCP) hipotesis tiap suku.
 *
 * Cara kerja (sama dengan operator sweep di SPSS/SAS): kita hanya menyimpan matriks statistik cukup
 *   A = [ XᵀX  XᵀY ]
 *       [ YᵀX  YᵀY ]
 * lalu "menyapu" kolom-kolom model yang dipilih. Setelah penyapuan blok kanan-bawah menjadi SSCP galat E,
 * blok kanan-atas menjadi estimasi B, dan blok kiri-atas menjadi −(XᵀX)⁻¹. Model bagian (tanpa satu suku)
 * cukup disapu dari A yang sama sehingga data tidak perlu dibaca ulang.
 *
 * Kovariat dipusatkan (dikurangi rata-ratanya) hanya demi kestabilan numerik. Hasilnya dikembalikan ke
 * bentuk tak-terpusat (Intercept dievaluasi pada kovariat = 0, persis seperti SPSS) lewat kombinasi linear L.
 */
final class GlmFit
{
    private const PIVOT_TOLERANCE = 1e-9;

    public readonly int $n;

    public readonly int $k;

    /** @var array<int, float> */
    public readonly array $covMeans;

    /** @var array<int, array<int, float>> */
    private array $a0;

    private int $s;

    /** @var ?array{a: array<int, array<int, float>>, pivots: array<int, int>, rank: int} */
    private ?array $full = null;

    /**
     * @param  array<int, array<int, int>>  $codes  baris = kasus, kolom = indeks level tiap faktor
     * @param  array<int, array<int, float>>  $covs  baris = kasus, kolom = nilai kovariat
     * @param  array<int, array<int, float>>  $y  baris = kasus, kolom = variabel dependen
     */
    public function __construct(public readonly GlmDesign $design, array $codes, array $covs, array $y, bool $effect = true)
    {
        $this->n = count($y);
        $this->k = $y === [] ? 0 : count($y[0]);
        $m = $design->m;
        $this->s = $m + $this->k;

        $nCov = $design->nCov;
        $means = array_fill(0, $nCov, 0.0);
        foreach ($covs as $row) {
            foreach ($row as $c => $v) {
                $means[$c] += $v;
            }
        }
        foreach ($means as $c => $sum) {
            $means[$c] = $this->n > 0 ? $sum / $this->n : 0.0;
        }
        $this->covMeans = $means;

        $s = $this->s;
        $a = array_fill(0, $s, array_fill(0, $s, 0.0));
        foreach ($y as $i => $yi) {
            $centered = [];
            foreach ($means as $c => $mean) {
                $centered[$c] = $covs[$i][$c] - $mean;
            }
            $v = $design->row($codes[$i], $centered, $effect);
            foreach ($yi as $value) {
                $v[] = (float) $value;
            }
            $nz = [];
            foreach ($v as $j => $value) {
                if ($value != 0.0) {
                    $nz[] = $j;
                }
            }
            foreach ($nz as $p => $r) {
                $vr = $v[$r];
                for ($q = $p; $q < count($nz); $q++) {
                    $c = $nz[$q];
                    $a[$r][$c] += $vr * $v[$c];
                }
            }
        }
        for ($r = 0; $r < $s; $r++) {
            for ($c = 0; $c < $r; $c++) {
                $a[$r][$c] = $a[$c][$r];
            }
        }
        $this->a0 = $a;
    }

    // ================================================================ Sweep

    /**
     * @param  array<int, int>  $cols  kolom desain yang disapu
     * @return array{a: array<int, array<int, float>>, pivots: array<int, int>, rank: int}
     */
    private function sweep(array $cols): array
    {
        sort($cols);
        $a = $this->a0;
        $s = $this->s;
        $pivots = [];

        foreach ($cols as $p) {
            $d = $a[$p][$p];
            if ($d <= self::PIVOT_TOLERANCE * $this->a0[$p][$p] || $d <= 0) {
                continue; // kolom bergantung linear pada kolom sebelumnya
            }
            $row = $a[$p];
            for ($i = 0; $i < $s; $i++) {
                if ($i === $p) {
                    continue;
                }
                $f = $row[$i] / $d;
                if ($f == 0.0) {
                    continue;
                }
                $ai = &$a[$i];
                for ($j = 0; $j < $s; $j++) {
                    if ($j !== $p) {
                        $ai[$j] -= $f * $row[$j];
                    }
                }
                unset($ai);
            }
            for ($j = 0; $j < $s; $j++) {
                if ($j !== $p) {
                    $a[$p][$j] = $row[$j] / $d;
                    $a[$j][$p] = $row[$j] / $d;
                }
            }
            $a[$p][$p] = -1 / $d;
            $pivots[] = $p;
        }

        return ['a' => $a, 'pivots' => $pivots, 'rank' => count($pivots)];
    }

    /**
     * SSCP galat dan rank untuk model yang hanya berisi kolom $cols.
     *
     * @param  array<int, int>  $cols
     * @return array{e: array<int, array<int, float>>, rank: int}
     */
    public function residual(array $cols): array
    {
        $r = $this->sweep($cols);

        return ['e' => $this->block($r['a'], $this->design->m, $this->design->m), 'rank' => $r['rank']];
    }

    /** Hasil penyapuan model penuh (disimpan agar tidak dihitung berulang). */
    private function full(): array
    {
        return $this->full ??= $this->sweep(range(0, $this->design->m - 1));
    }

    public function isFullRank(): bool
    {
        return $this->full()['rank'] === $this->design->m;
    }

    public function rank(): int
    {
        return $this->full()['rank'];
    }

    /** Derajat bebas galat model penuh. */
    public function dfe(): int
    {
        return $this->n - $this->rank();
    }

    /** @return array<int, array<int, float>> SSCP galat model penuh */
    public function errorSscp(): array
    {
        return $this->block($this->full()['a'], $this->design->m, $this->design->m);
    }

    /** SSCP total terkoreksi (model hanya berisi intercept). */
    public function correctedTotal(): array
    {
        return $this->residual([0])['e'];
    }

    /** SSCP total tak-terkoreksi (YᵀY). */
    public function uncorrectedTotal(): array
    {
        return $this->block($this->a0, $this->design->m, $this->design->m);
    }

    /** Estimasi koefisien B (m × K) pada kovariat terpusat; kolom yang bergantung bernilai 0. */
    public function coefficients(): array
    {
        $a = $this->full()['a'];
        $m = $this->design->m;
        $out = [];
        for ($j = 0; $j < $m; $j++) {
            $row = [];
            for ($c = 0; $c < $this->k; $c++) {
                $row[] = in_array($j, $this->full()['pivots'], true) ? $a[$j][$m + $c] : 0.0;
            }
            $out[] = $row;
        }

        return $out;
    }

    /** (XᵀX)⁻¹ (m × m) pada kovariat terpusat. */
    public function inverseXtX(): array
    {
        $a = $this->full()['a'];
        $m = $this->design->m;
        $out = [];
        for ($i = 0; $i < $m; $i++) {
            $row = [];
            for ($j = 0; $j < $m; $j++) {
                $row[] = -$a[$i][$j];
            }
            $out[] = $row;
        }

        return $out;
    }

    // ================================================================ Hipotesis

    /**
     * SSCP hipotesis H (K × K) dan derajat bebas suku $t menurut jenis jumlah kuadrat.
     *
     *   Type III : suku dikeluarkan dari model penuh (pengkodean sum-to-zero), Intercept lewat kontras L pada kovariat = 0.
     *   Type II  : suku disesuaikan terhadap semua suku yang tidak memuatnya.
     *   Type I   : berurutan; tiap suku disesuaikan terhadap suku-suku sebelumnya saja.
     *
     * @return array{h: array<int, array<int, float>>, df: int}
     */
    public function test(int $t, int $type): array
    {
        $terms = $this->design->terms;
        $all = array_keys($terms);
        $cols = fn (array $ids) => array_merge([], ...array_map(fn ($i) => $terms[$i]['cols'], $ids));

        if ($t === 0) {
            if ($type === 3) {
                return $this->interceptTypeIII();
            }
            $incl = $this->residual([0]);

            return ['h' => $this->subtract($this->uncorrectedTotal(), $incl['e']), 'df' => 1];
        }

        if ($type === 1) {
            $before = range(0, $t - 1);
            $red = $this->residual($cols($before));
            $incl = $this->residual($cols(array_merge($before, [$t])));
        } elseif ($type === 2) {
            $rest = array_values(array_diff($all, $this->design->containing($t)));
            $red = $this->residual($cols($rest));
            $incl = $this->residual($cols(array_merge($rest, [$t])));
        } else {
            $red = $this->residual($cols(array_values(array_diff($all, [$t]))));
            $incl = ['e' => $this->errorSscp(), 'rank' => $this->rank()];
        }

        return ['h' => $this->subtract($red['e'], $incl['e']), 'df' => $incl['rank'] - $red['rank']];
    }

    /** Model terkoreksi: semua suku selain Intercept. */
    public function modelTest(): array
    {
        return ['h' => $this->subtract($this->correctedTotal(), $this->errorSscp()), 'df' => $this->rank() - 1];
    }

    /**
     * Intercept Type III: H0 "rata-rata tak-berbobot semua sel = 0 pada kovariat = 0".
     * Kovariat dipusatkan, jadi kontrasnya L = e₀ − Σ x̄_c e_c.
     */
    private function interceptTypeIII(): array
    {
        [$est, $v] = $this->estimate($this->interceptContrast());
        $h = [];
        foreach ($est as $i => $ei) {
            foreach ($est as $j => $ej) {
                $h[$i][$j] = $v > 0 ? $ei * $ej / $v : 0.0;
            }
        }

        return ['h' => $h, 'df' => 1];
    }

    /** @return array<int, float> */
    public function interceptContrast(): array
    {
        $l = array_fill(0, $this->design->m, 0.0);
        $l[0] = 1.0;
        foreach ($this->covMeans as $c => $mean) {
            $l[1 + $c] = -$mean;
        }

        return $l;
    }

    /**
     * Estimasi kombinasi linear L·B untuk tiap variabel dependen dan faktor variansnya L (XᵀX)⁻¹ Lᵀ.
     *
     * @param  array<int, float>  $l  koefisien tiap kolom desain
     * @return array{0: array<int, float>, 1: float}
     */
    public function estimate(array $l): array
    {
        $b = $this->coefficients();
        $vinv = $this->inverseXtX();
        $m = $this->design->m;

        $est = array_fill(0, $this->k, 0.0);
        for ($j = 0; $j < $m; $j++) {
            if ($l[$j] == 0.0) {
                continue;
            }
            for ($c = 0; $c < $this->k; $c++) {
                $est[$c] += $l[$j] * $b[$j][$c];
            }
        }
        $v = 0.0;
        for ($i = 0; $i < $m; $i++) {
            if ($l[$i] == 0.0) {
                continue;
            }
            for ($j = 0; $j < $m; $j++) {
                $v += $l[$i] * $vinv[$i][$j] * $l[$j];
            }
        }

        return [$est, $v];
    }

    // ================================================================ Bantu

    private function block(array $a, int $offset, int $size): array
    {
        $out = [];
        for ($i = 0; $i < $this->k; $i++) {
            $row = [];
            for ($j = 0; $j < $this->k; $j++) {
                $row[] = $a[$offset + $i][$offset + $j];
            }
            $out[] = $row;
        }

        return $out;
    }

    private function subtract(array $a, array $b): array
    {
        $out = [];
        foreach ($a as $i => $row) {
            foreach ($row as $j => $v) {
                $diff = $v - $b[$i][$j];
                // diagonal = jumlah kuadrat, tidak boleh negatif akibat galat pembulatan
                $out[$i][$j] = $i === $j ? max(0.0, $diff) : $diff;
            }
        }

        return $out;
    }
}
