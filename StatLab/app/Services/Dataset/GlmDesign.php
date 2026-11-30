<?php

namespace App\Services\Dataset;

/**
 * Susunan model General Linear Model: suku (term) dan kolom matriks desain.
 *
 * Urutan suku sama seperti tabel Tests of Between-Subjects Effects di SPSS:
 *   Intercept, kovariat (urut sesuai pilihan), efek utama faktor, lalu interaksi (2 faktor, 3 faktor, ...).
 *
 * Pengkodean:
 *   effect (sum-to-zero)  : dipakai untuk semua uji. Kolom faktor level j = 1 bila level j, −1 bila level terakhir, 0 lainnya.
 *                           Dengan kode ini, mengeluarkan kolom sebuah suku dari model sama dengan hipotesis Type III
 *                           (rata-rata sel tak-berbobot) pada desain faktorial tanpa sel kosong.
 *   dummy (reference cell): hanya untuk tabel Parameter Estimates; level terakhir menjadi pembanding (parameternya 0), seperti SPSS.
 */
final class GlmDesign
{
    public const MODELS = [
        'full' => 'Full factorial',
        'main' => 'Main effects',
        'twoway' => 'Main effects + 2-way interactions',
    ];

    /**
     * @var array<int, array{key: string, kind: string, factors: array<int, int>, cov: ?int, cols: array<int, int>}>
     */
    public array $terms = [];

    /** Jumlah kolom desain (termasuk intercept). */
    public int $m = 1;

    /** @var array<int, array<int, array<int, array{0: int, 1: int}>>>  untuk tiap suku: daftar kolom, tiap kolom = daftar [faktor, indeks kontras] */
    private array $specs = [];

    /**
     * @param  array<int, int>  $levels  jumlah level tiap faktor
     */
    public function __construct(public readonly array $levels, public readonly int $nCov, public readonly string $model = 'full')
    {
        $f = count($levels);
        $this->terms[] = ['key' => 'intercept', 'kind' => 'intercept', 'factors' => [], 'cov' => null, 'cols' => [0]];
        $this->specs[] = [[]];
        $col = 1;

        for ($c = 0; $c < $nCov; $c++) {
            $this->terms[] = ['key' => "cov:{$c}", 'kind' => 'cov', 'factors' => [], 'cov' => $c, 'cols' => [$col]];
            $this->specs[] = [[]];
            $col++;
        }

        $maxSize = match ($model) {
            'main' => min(1, $f),
            'twoway' => min(2, $f),
            default => $f,
        };
        for ($size = 1; $size <= $maxSize; $size++) {
            foreach (self::combinations(range(0, $f - 1), $size) as $subset) {
                $columns = [[]];
                foreach ($subset as $factor) {
                    $next = [];
                    foreach ($columns as $existing) {
                        for ($j = 0; $j < $levels[$factor] - 1; $j++) {
                            $next[] = array_merge($existing, [[$factor, $j]]);
                        }
                    }
                    $columns = $next;
                }
                $cols = [];
                foreach ($columns as $_) {
                    $cols[] = $col++;
                }
                $this->terms[] = ['key' => 'f:'.implode(',', $subset), 'kind' => 'factor', 'factors' => $subset, 'cov' => null, 'cols' => $cols];
                $this->specs[] = $columns;
            }
        }
        $this->m = $col;
    }

    /**
     * Baris desain satu kasus (atau satu sel dengan kovariat bernilai $covs).
     *
     * @param  array<int, int>  $codes  indeks level (0-based) tiap faktor
     * @param  array<int, float>  $covs  nilai kovariat
     * @return array<int, float>
     */
    public function row(array $codes, array $covs, bool $effect = true): array
    {
        $x = array_fill(0, $this->m, 0.0);
        $x[0] = 1.0;
        foreach ($this->terms as $t => $term) {
            if ($term['kind'] === 'cov') {
                $x[$term['cols'][0]] = (float) ($covs[$term['cov']] ?? 0.0);
            } elseif ($term['kind'] === 'factor') {
                foreach ($this->specs[$t] as $i => $spec) {
                    $v = 1.0;
                    foreach ($spec as [$factor, $j]) {
                        $level = $codes[$factor];
                        if ($level === $j) {
                            $c = 1.0;
                        } elseif ($effect && $level === $this->levels[$factor] - 1) {
                            $c = -1.0;
                        } else {
                            $c = 0.0;
                        }
                        $v *= $c;
                        if ($v == 0.0) {
                            break;
                        }
                    }
                    $x[$term['cols'][$i]] = $v;
                }
            }
        }

        return $x;
    }

    /** Kolom (indeks faktor, indeks kontras) pembentuk kolom ke-$i dari suku $t. */
    public function spec(int $t, int $i): array
    {
        return $this->specs[$t][$i];
    }

    /** Indeks suku faktor dengan himpunan faktor tertentu, atau null. */
    public function factorTerm(array $subset): ?int
    {
        foreach ($this->terms as $t => $term) {
            if ($term['kind'] === 'factor' && $term['factors'] === $subset) {
                return $t;
            }
        }

        return null;
    }

    /**
     * Indeks suku yang "memuat" suku $t (termasuk dirinya): dipakai Type II.
     *
     * @return array<int, int>
     */
    public function containing(int $t): array
    {
        $term = $this->terms[$t];
        $out = [];
        foreach ($this->terms as $u => $other) {
            if ($u === $t) {
                $out[] = $u;
            } elseif ($term['kind'] === 'factor' && $other['kind'] === 'factor' && array_diff($term['factors'], $other['factors']) === []) {
                $out[] = $u;
            }
        }

        return $out;
    }

    /** Semua kombinasi level ($levelsOf = jumlah level tiap anggota), urutan: faktor pertama paling lambat berubah. */
    public static function cartesian(array $levelsOf): array
    {
        $out = [[]];
        foreach ($levelsOf as $count) {
            $next = [];
            foreach ($out as $prefix) {
                for ($i = 0; $i < $count; $i++) {
                    $next[] = array_merge($prefix, [$i]);
                }
            }
            $out = $next;
        }

        return $out;
    }

    /** @return array<int, array<int, int>> */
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
}
