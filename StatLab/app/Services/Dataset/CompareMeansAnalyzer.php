<?php

namespace App\Services\Dataset;

use Illuminate\Support\Collection;

/**
 * Menyusun menu "Compare Means" di dashboard analisis dari kolom + baris (yang sudah terfilter) + query string.
 *
 * Parameter query (semua berawalan cm_):
 *   cm_run / cm_prev        uji yang dijalankan: means | one | independent | paired | anova (cm_run = tombol yang baru ditekan)
 *   cm_conf                 tingkat kepercayaan: 90 | 95 | 99
 *   cm_one_var, cm_one_mu
 *   cm_ind_var, cm_ind_group, cm_ind_g1, cm_ind_g2
 *   cm_pair_a, cm_pair_b
 *   cm_anova_var, cm_anova_group
 *   cm_means_dep[], cm_means_ind[], cm_means_l2, cm_means_stats[], cm_means_anova, cm_means_lin
 *
 * Hasil berupa daftar tabel generik (judul, header, baris) sehingga view dan ekspor Excel memakai data yang sama.
 */
final class CompareMeansAnalyzer
{
    public const TESTS = [
        'means' => 'Means',
        'one' => 'One-Sample T Test',
        'independent' => 'Independent-Samples T Test',
        'paired' => 'Paired-Samples T Test',
        'anova' => 'One-Way ANOVA',
    ];

    public const CONFIDENCE_LEVELS = [90, 95, 99];

    /** Cell Statistics di dialog Means (urutan sama seperti kolom di tabel Report). */
    public const MEANS_STATS = [
        'mean' => 'Mean',
        'n' => 'N',
        'sd' => 'Std. Deviation',
        'median' => 'Median',
        'gmedian' => 'Grouped Median',
        'se' => 'Std. Error of Mean',
        'sum' => 'Sum',
        'min' => 'Minimum',
        'max' => 'Maximum',
        'range' => 'Range',
        'first' => 'First',
        'last' => 'Last',
        'var' => 'Variance',
        'kurt' => 'Kurtosis',
        'sekurt' => 'Std. Error of Kurtosis',
        'skew' => 'Skewness',
        'seskew' => 'Std. Error of Skewness',
        'psum' => '% of Total Sum',
        'pn' => '% of Total N',
        'psumin' => '% of Sum in',
        'pnin' => '% of N in',
        'gmean' => 'Geometric Mean',
        'hmean' => 'Harmonic Mean',
    ];

    /** Pilihan bawaan SPSS: Mean, Number of Cases, Standard Deviation. */
    public const MEANS_DEFAULT_STATS = ['mean', 'n', 'sd'];

    /** Batas jumlah kategori variabel independen di Means dan jumlah tabel sekali jalan. */
    private const MEANS_MAX_CATEGORIES = 30;

    private const MEANS_MAX_TABLES = 24;

    /** Variabel pengelompok: jumlah kategori yang masuk akal untuk dibandingkan. */
    private const GROUP_MIN = 2;

    private const GROUP_MAX = 20;

    public function __construct(
        private readonly CompareMeansCalculator $calc,
        private readonly ResultExplainer $explain = new ResultExplainer,
    ) {}

    /**
     * @param  Collection<int, \App\Models\DatasetColumn>  $columns
     * @param  array<int, array<int, string|null>>  $rows  baris yang lolos filter
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function build(Collection $columns, array $rows, array $query): array
    {
        $numeric = $columns
            ->filter(fn ($c) => $c->assigned_type === 'numeric' && $c->variable_role !== 'none')
            ->values();

        $groupable = $this->groupableColumns($columns, $rows);
        $factors = $this->groupableColumns($columns, $rows, self::MEANS_MAX_CATEGORIES, self::MEANS_MAX_CATEGORIES, true);

        $conf = (int) ($query['cm_conf'] ?? 95);
        $conf = in_array($conf, self::CONFIDENCE_LEVELS, true) ? $conf : 95;

        $selected = $this->selection($query, $numeric, $groupable, $factors);

        $run = (string) ($query['cm_run'] ?? $query['cm_prev'] ?? '');
        $run = array_key_exists($run, self::TESTS) ? $run : null;

        $result = null;
        $error = null;
        if ($run !== null) {
            try {
                $result = match ($run) {
                    'means' => $this->runMeans($rows, $columns, $numeric, $factors, $selected, $conf),
                    'one' => $this->runOneSample($rows, $numeric, $selected, $conf),
                    'independent' => $this->runIndependent($rows, $columns, $numeric, $groupable, $selected, $conf),
                    'paired' => $this->runPaired($rows, $numeric, $selected, $conf),
                    'anova' => $this->runAnova($rows, $columns, $numeric, $groupable, $selected, $conf),
                };
            } catch (CompareMeansInputException $e) {
                $error = $e->getMessage();
            }
        }

        return [
            'tests' => self::TESTS,
            'tab' => $run ?? 'means',
            'ran' => $run,
            'conf' => $conf,
            'confLevels' => self::CONFIDENCE_LEVELS,
            'numeric' => $numeric,
            'groupable' => $groupable,
            'factors' => $factors,
            'meansStats' => self::MEANS_STATS,
            'selected' => $selected,
            'result' => $result,
            'error' => $error,
        ];
    }

    // ------------------------------------------------------------------ Pilihan

    /**
     * Kolom yang bisa jadi pengelompok: kategorik, atau numerik (non-ID) dengan sedikit nilai unik (mis. angkatan).
     * Nilai tiap kolom dihitung dari baris terfilter, diurutkan dari yang terbanyak.
     *
     * @return array<int, array{id: int, name: string, values: array<int, array{value: string, count: int}>}>
     */
    private function groupableColumns(Collection $columns, array $rows, int $maxCategories = self::GROUP_MAX, int $maxNumericUnique = 10, bool $byValue = false): array
    {
        $result = [];
        foreach ($columns as $column) {
            $eligible = $column->assigned_type === 'categorical'
                || ($column->assigned_type === 'numeric' && $column->variable_role !== 'none');
            if (! $eligible) {
                continue;
            }

            $counts = [];
            foreach ($rows as $row) {
                $label = $this->groupLabel($row[$column->position - 1] ?? null, $column);
                if ($label !== null) {
                    $counts[$label] = ($counts[$label] ?? 0) + 1;
                }
            }

            if (count($counts) < self::GROUP_MIN || count($counts) > $maxCategories) {
                continue;
            }

            // Kolom numerik dengan banyak nilai unik (mis. IPK, jam belajar) bukan pengelompok yang berguna.
            if ($column->assigned_type === 'numeric' && count($counts) > $maxNumericUnique) {
                continue;
            }

            if ($column->assigned_type === 'numeric') {
                uksort($counts, fn ($a, $b) => (float) $a <=> (float) $b);
            } elseif ($byValue) {
                // Means (SPSS) mengurutkan kategori menurut nilainya, bukan menurut jumlah.
                uksort($counts, fn ($a, $b) => strcmp((string) $a, (string) $b));
            } else {
                arsort($counts);
            }

            $values = [];
            foreach ($counts as $value => $count) {
                $values[] = ['value' => (string) $value, 'count' => $count];
            }

            $result[$column->id] = [
                'id' => $column->id,
                'name' => $column->column_name,
                'numeric' => $column->assigned_type === 'numeric',
                'values' => $values,
            ];
        }

        return $result;
    }

    private function groupLabel(mixed $cell, $column): ?string
    {
        if (ColumnProfiler::isMissing($cell)) {
            return null;
        }

        if ($column->assigned_type === 'numeric') {
            $n = ColumnProfiler::toNumber($cell);

            return $n === null ? null : StatisticsCalculator::format($n, 4);
        }

        return trim((string) $cell);
    }

    /**
     * @return array<string, mixed>
     */
    private function selection(array $query, Collection $numeric, array $groupable, array $factors = []): array
    {
        $preferred = $numeric->reject(fn ($c) => ColumnProfiler::looksLikeIdentifierName($c->column_name))->values();
        $pool = $preferred->isNotEmpty() ? $preferred : $numeric;

        $numId = function (string $key, int $default) use ($query, $numeric, $pool) {
            $given = $numeric->firstWhere('id', (int) ($query[$key] ?? 0));

            return ($given ?? $pool->get($default) ?? $pool->first())?->id;
        };
        $groupId = function (string $key) use ($query, $groupable) {
            $given = (int) ($query[$key] ?? 0);

            return isset($groupable[$given]) ? $given : (array_key_first($groupable));
        };
        $groupValue = function (?int $groupId, string $key, int $default) use ($query, $groupable) {
            if ($groupId === null) {
                return null;
            }
            $values = array_column($groupable[$groupId]['values'], 'value');
            $given = isset($query[$key]) && is_scalar($query[$key]) ? (string) $query[$key] : null;

            return in_array($given, $values, true) ? $given : ($values[$default] ?? null);
        };

        $indGroup = $groupId('cm_ind_group');

        // Means: daftar variabel (kotak centang). Bila belum pernah dijalankan, pilihan awal = variabel pertama.
        $ranMeans = (string) ($query['cm_run'] ?? $query['cm_prev'] ?? '') === 'means';
        $ids = fn (string $key) => array_values(array_unique(array_map('intval', array_filter(
            (array) ($query[$key] ?? []), 'is_scalar'
        ))));
        $meansDep = array_values(array_filter($ids('cm_means_dep'), fn ($id) => $numeric->contains('id', $id)));
        $meansInd = array_values(array_filter($ids('cm_means_ind'), fn ($id) => isset($factors[$id])));
        if (! $ranMeans) {
            $meansDep = $meansDep ?: array_filter([$pool->first()?->id]);
            $meansInd = $meansInd ?: array_filter([array_key_first($factors)]);
        }
        $l2 = (int) ($query['cm_means_l2'] ?? 0);
        $statKeys = array_values(array_filter(
            (array) ($query['cm_means_stats'] ?? []),
            fn ($k) => is_string($k) && array_key_exists($k, self::MEANS_STATS)
        ));
        $statKeys = array_values(array_filter(array_keys(self::MEANS_STATS), fn ($k) => in_array($k, $statKeys, true)));

        return [
            'one_var' => $numId('cm_one_var', 0),
            'one_mu' => isset($query['cm_one_mu']) && is_scalar($query['cm_one_mu']) ? trim((string) $query['cm_one_mu']) : '0',
            'ind_var' => $numId('cm_ind_var', 0),
            'ind_group' => $indGroup,
            'ind_g1' => $groupValue($indGroup, 'cm_ind_g1', 0),
            'ind_g2' => $groupValue($indGroup, 'cm_ind_g2', 1),
            'pair_a' => $numId('cm_pair_a', 0),
            'pair_b' => $numId('cm_pair_b', 1),
            'anova_var' => $numId('cm_anova_var', 0),
            'anova_group' => $groupId('cm_anova_group'),
            'means_dep' => array_values($meansDep),
            'means_ind' => array_values($meansInd),
            'means_l2' => isset($factors[$l2]) ? $l2 : null,
            'means_stats' => $statKeys !== [] ? $statKeys : self::MEANS_DEFAULT_STATS,
            'means_anova' => ! empty($query['cm_means_anova']),
            'means_lin' => ! empty($query['cm_means_anova']) && ! empty($query['cm_means_lin']),
        ];
    }

    // ------------------------------------------------------------------ Uji

    /**
     * Analyze > Compare Means > Means (SPSS 22): ringkasan statistik variabel dependen pada tiap kategori variabel
     * independen (Layer 1, opsional Layer 2), beserta ANOVA/Eta dan uji linearitas untuk lapisan pertama.
     * Baris yang kosong pada salah satu variabel dalam sebuah tabel dikeluarkan dari tabel itu (Case Processing Summary).
     *
     * @param  array<int, array<string, mixed>>  $factors
     */
    private function runMeans(array $rows, Collection $columns, Collection $numeric, array $factors, array $sel, int $conf): array
    {
        $deps = $numeric->filter(fn ($c) => in_array($c->id, $sel['means_dep'], true))->values();
        if ($deps->isEmpty()) {
            throw new CompareMeansInputException('Pilih minimal satu variabel numerik pada Dependent List.');
        }
        if ($factors === []) {
            throw new CompareMeansInputException('Belum ada variabel independen: dibutuhkan variabel kategorik (atau angka dengan sedikit nilai, mis. angkatan) yang memiliki 2–'.self::MEANS_MAX_CATEGORIES.' kategori.');
        }
        $inds = array_values(array_filter($sel['means_ind'], fn ($id) => isset($factors[$id])));
        if ($inds === []) {
            throw new CompareMeansInputException('Pilih minimal satu variabel pada Independent List (Layer 1).');
        }

        $l2Id = $sel['means_l2'];
        $statKeys = $sel['means_stats'] !== [] ? $sel['means_stats'] : self::MEANS_DEFAULT_STATS;
        $wantAnova = (bool) $sel['means_anova'];
        $wantLin = $wantAnova && (bool) $sel['means_lin'];

        $combos = [];
        foreach ($deps as $dep) {
            foreach ($inds as $indId) {
                if ($indId === $dep->id || $l2Id === $dep->id || $l2Id === $indId) {
                    continue; // variabel yang sama tidak dipakai dua kali dalam satu tabel
                }
                $combos[] = [$dep, $indId];
            }
        }
        if ($combos === []) {
            throw new CompareMeansInputException('Variabel dependen, independen, dan lapisan kedua harus berbeda satu sama lain.');
        }
        if (count($combos) > self::MEANS_MAX_TABLES) {
            throw new CompareMeansInputException('Terlalu banyak kombinasi ('.count($combos).' tabel). Kurangi variabel hingga paling banyak '.self::MEANS_MAX_TABLES.' kombinasi dependen × independen.');
        }

        $total = count($rows);
        $alphaText = $this->alphaText($conf);
        $alpha = 1 - $conf / 100;
        $statHeaders = fn (string $outer) => array_map(
            fn ($k) => in_array($k, ['psumin', 'pnin'], true) ? self::MEANS_STATS[$k].' '.$outer : self::MEANS_STATS[$k],
            $statKeys
        );

        $summaryRows = [];
        $reportTables = [];
        $notes = [];
        $pairs = [];
        $explanation = [];

        foreach ($combos as [$dep, $indId]) {
            $meta = $factors[$indId];
            $ind = $columns->firstWhere('id', $indId);
            $l2 = $l2Id !== null ? $columns->firstWhere('id', $l2Id) : null;
            $l2Meta = $l2Id !== null ? $factors[$l2Id] : null;
            $pairName = $dep->column_name.' * '.$ind->column_name.($l2 ? ' * '.$l2->column_name : '');

            // Kumpulkan baris yang lengkap pada semua variabel tabel ini.
            $all = [];
            $byL1 = array_fill_keys(array_column($meta['values'], 'value'), []);
            $xOf = [];
            $byL1L2 = [];
            foreach ($rows as $row) {
                $y = $this->number($row[$dep->position - 1] ?? null);
                $a = $this->groupLabel($row[$ind->position - 1] ?? null, $ind);
                $b = $l2 ? $this->groupLabel($row[$l2->position - 1] ?? null, $l2) : null;
                if ($y === null || $a === null || ($l2 && $b === null) || ! array_key_exists($a, $byL1)) {
                    continue;
                }
                $all[] = $y;
                $byL1[$a][] = $y;
                if ($meta['numeric'] && ! isset($xOf[$a])) {
                    $xOf[$a] = ColumnProfiler::toNumber($row[$ind->position - 1] ?? null);
                }
                if ($l2) {
                    $byL1L2[$a][$b][] = $y;
                }
            }
            $included = count($all);
            $byL1 = array_filter($byL1, fn ($v) => $v !== []);

            $summaryRows[] = [
                $pairName,
                $included, $total > 0 ? $included / $total * 100 : null,
                $total - $included, $total > 0 ? ($total - $included) / $total * 100 : null,
                $total, $total > 0 ? 100.0 : null,
            ];

            if ($included === 0) {
                $notes[] = "Tidak ada baris yang lengkap untuk {$pairName}, tabelnya tidak ditampilkan.";

                continue;
            }

            // ---- Tabel Report
            $totalStats = $this->calc->cellStats($all);
            $cells = function (array $y, array $stats, ?array $outer) use ($statKeys, $totalStats): array {
                $line = [];
                foreach ($statKeys as $key) {
                    $line[] = match ($key) {
                        'psum' => $totalStats['sum'] ? $stats['sum'] / $totalStats['sum'] * 100 : null,
                        'pn' => $stats['n'] / $totalStats['n'] * 100,
                        'psumin' => ($outer ?? $totalStats)['sum'] ? $stats['sum'] / ($outer ?? $totalStats)['sum'] * 100 : null,
                        'pnin' => $stats['n'] / ($outer ?? $totalStats)['n'] * 100,
                        default => $stats[$key],
                    };
                }

                return $line;
            };

            $reportRows = [];
            if (! $l2) {
                foreach ($byL1 as $label => $y) {
                    $reportRows[] = array_merge([(string) $label], $cells($y, $this->calc->cellStats($y), null));
                }
                $reportRows[] = array_merge(['Total'], $cells($all, $totalStats, null));
                $headers = array_merge([$ind->column_name], $statHeaders($ind->column_name));
            } else {
                $l2Order = array_column($l2Meta['values'], 'value');
                foreach ($byL1 as $a => $yAll) {
                    $outerStats = $this->calc->cellStats($yAll);
                    $first = true;
                    foreach ($l2Order as $bLabel) {
                        $y = $byL1L2[$a][$bLabel] ?? [];
                        if ($y === []) {
                            continue;
                        }
                        $reportRows[] = array_merge([$first ? (string) $a : '', (string) $bLabel], $cells($y, $this->calc->cellStats($y), $outerStats));
                        $first = false;
                    }
                    $reportRows[] = array_merge([$first ? (string) $a : '', 'Total'], $cells($yAll, $outerStats, null));
                }
                $reportRows[] = array_merge(['Total', ''], $cells($all, $totalStats, null));
                $headers = array_merge([$ind->column_name, $l2->column_name], $statHeaders($ind->column_name));
            }
            $reportTables[] = ['title' => "Report ({$pairName})", 'headers' => $headers, 'rows' => $reportRows];

            // ---- ANOVA, Eta, linearitas (lapisan pertama)
            $anova = null;
            $linNote = false;
            if ($wantAnova) {
                $x = null;
                if ($wantLin) {
                    if ($meta['numeric'] && count(array_filter($xOf, fn ($v) => $v !== null)) === count($byL1)) {
                        $x = array_map('floatval', array_intersect_key($xOf, $byL1));
                    } else {
                        $linNote = true;
                    }
                }
                $anova = $this->calc->meansAnova($byL1, $x);

                if ($anova === null) {
                    $notes[] = "ANOVA untuk {$pairName} tidak dapat dihitung (butuh minimal 2 kategori berisi data dan jumlah data lebih banyak dari jumlah kategori).";
                } else {
                    $c = $anova['core'];
                    $lin = $anova['lin'];
                    $arows = [
                        ['Between Groups (Combined)', $c['ss_between'], $c['df_between'], $c['ms_between'], $c['f'], $c['p']],
                    ];
                    if ($lin !== null) {
                        $arows[] = ['Between Groups – Linearity', $lin['ss_lin'], $lin['df_lin'], $lin['ms_lin'], $lin['f_lin'], $lin['p_lin']];
                        $arows[] = ['Between Groups – Deviation from Linearity', $lin['ss_dev'], $lin['df_dev'], $lin['ms_dev'], $lin['f_dev'], $lin['p_dev']];
                    }
                    $arows[] = ['Within Groups', $c['ss_within'], $c['df_within'], $c['ms_within'], null, null];
                    $arows[] = ['Total', $anova['ss_total'], $anova['df_total'], null, null, null];
                    $reportTables[] = [
                        'title' => "ANOVA Table ({$pairName})",
                        'headers' => ['', 'Sum of Squares', 'df', 'Mean Square', 'F', 'Sig.'],
                        'rows' => $arows,
                        'pcols' => [5],
                    ];

                    $reportTables[] = $lin !== null
                        ? [
                            'title' => "Measures of Association ({$pairName})",
                            'headers' => ['', 'R', 'R Squared', 'Eta', 'Eta Squared'],
                            'rows' => [[$pairName, $lin['r'], $lin['r2'], $anova['eta'], $anova['eta2']]],
                        ]
                        : [
                            'title' => "Measures of Association ({$pairName})",
                            'headers' => ['', 'Eta', 'Eta Squared'],
                            'rows' => [[$pairName, $anova['eta'], $anova['eta2']]],
                        ];
                }
                if ($linNote) {
                    $notes[] = "Uji linearitas dilewati untuk {$pairName}: {$ind->column_name} harus berupa variabel numerik.";
                }
            }

            $groups = [];
            foreach ($byL1 as $label => $y) {
                $st = $this->calc->cellStats($y);
                $groups[] = ['label' => (string) $label, 'n' => $st['n'], 'mean' => $st['mean'], 'sd' => $st['sd']];
            }
            $info = [
                'dep' => $dep->column_name, 'ind' => $ind->column_name, 'l2' => $l2?->column_name,
                'total' => $total, 'included' => $included, 'excluded' => $total - $included,
                'groups' => $groups, 'anova' => $anova, 'anovaAsked' => $wantAnova,
                'linAsked' => $wantLin, 'numericInd' => $meta['numeric'], 'stats' => $statKeys,
            ];
            $pairs[] = $info;

            $sections = $this->explain->means($info, $conf);
            if (count($combos) > 1) {
                $sections = array_map(function ($sec) use ($pairName) {
                    $sec['title'] = $pairName.' — '.$sec['title'];

                    return $sec;
                }, $sections);
            }
            $explanation = array_merge($explanation, $sections);
        }

        if ($pairs === []) {
            throw new CompareMeansInputException('Tidak ada baris yang lengkap pada variabel yang dipilih.');
        }

        // ---- Kesimpulan
        $verdicts = [];
        foreach ($pairs as $pr) {
            $withMean = array_values(array_filter($pr['groups'], fn ($g) => $g['mean'] !== null));
            usort($withMean, fn ($a, $b) => $b['mean'] <=> $a['mean']);
            $high = $withMean[0] ?? null;
            $low = $withMean[count($withMean) - 1] ?? null;
            $range = $high && $low && $high !== $low
                ? "rata-rata {$pr['dep']} tertinggi pada {$pr['ind']} = {$high['label']} (".$this->n($high['mean']).") dan terendah pada {$low['label']} (".$this->n($low['mean']).')'
                : null;

            if ($pr['anova'] !== null && $pr['anova']['core']['p'] !== null) {
                $p = $pr['anova']['core']['p'];
                $pText = $p < 0.001 ? 'p < 0.001' : 'p = '.number_format($p, 3, '.', '');
                $verdicts[] = "{$pr['dep']} menurut {$pr['ind']}: F = ".$this->n($pr['anova']['core']['f'], 3).", {$pText}, "
                    .($p < $alpha ? 'H0 ditolak, rata-rata berbeda signifikan antar kategori' : 'H0 tidak ditolak, rata-rata tidak berbeda signifikan antar kategori')
                    .($pr['anova']['eta2'] !== null ? ' (η² = '.$this->n($pr['anova']['eta2'], 3).')' : '');
            } elseif ($range !== null) {
                $verdicts[] = "{$pr['dep']} menurut {$pr['ind']}: {$range}";
            }
        }
        $anyAnova = $wantAnova && array_filter($pairs, fn ($pr) => $pr['anova'] !== null) !== [];
        $conclusion = $anyAnova
            ? "Pada tingkat kepercayaan {$conf}% (α = {$alphaText}), ".implode('; ', $verdicts).'.'
            : 'Statistik ringkas per kategori: '.implode('; ', $verdicts).'.';

        // ---- Catatan
        $head = [
            'Means menampilkan statistik ringkas variabel dependen pada tiap kategori variabel independen; kategori diurutkan menurut nilainya, seperti di SPSS.',
            'Baris yang kosong pada salah satu variabel di sebuah tabel dikeluarkan dari tabel itu (lihat Case Processing Summary).',
        ];
        if ($wantAnova) {
            $head[] = 'H0 ANOVA: rata-rata variabel dependen sama di semua kategori lapisan pertama. Eta = √(Sum of Squares Between ÷ Total). Mengasumsikan data tiap kategori kira-kira normal dan varians antar kategori mirip.';
        }
        if ($wantLin) {
            $head[] = 'Linearity memakai nilai angka variabel independen sebagai x: Sum of Squares Linearity = Sxy² ÷ Sxx, Deviation from Linearity = Between Groups − Linearity, R Squared = Linearity ÷ Total.';
        }
        if ($l2Id !== null) {
            $head[] = 'ANOVA dan Eta hanya dihitung untuk lapisan pertama, seperti di SPSS.';
        }
        if (array_intersect(['skew', 'seskew', 'kurt', 'sekurt'], $statKeys) !== []) {
            $head[] = 'Skewness dan kurtosis memakai rumus sampel SPSS (G1 dan G2); butuh minimal 3 data untuk skewness dan 4 data untuk kurtosis.';
        }
        if (in_array('gmedian', $statKeys, true)) {
            $head[] = 'Grouped Median menganggap tiap nilai sebagai titik tengah kelas dengan lebar sama dengan selisih terkecil antar nilai unik.';
        }
        if (array_intersect(['gmean', 'hmean'], $statKeys) !== []) {
            $head[] = 'Geometric Mean hanya dihitung bila semua nilai > 0 dan Harmonic Mean bila tidak ada nilai 0; selain itu tampil "-".';
        }

        $tables = array_merge([[
            'title' => 'Case Processing Summary',
            'headers' => ['', 'Included N', 'Included Percent', 'Excluded N', 'Excluded Percent', 'Total N', 'Total Percent'],
            'rows' => $summaryRows,
        ]], $reportTables);

        return $this->result('means', $tables, $conclusion, array_merge($head, $notes), $explanation);
    }

    private function runOneSample(array $rows, Collection $numeric, array $sel, int $conf): array
    {
        $column = $numeric->firstWhere('id', $sel['one_var']) ?? throw new CompareMeansInputException('Pilih variabel numerik untuk diuji.');

        if ($sel['one_mu'] === '') {
            throw new CompareMeansInputException('Isi nilai uji (test value) lebih dulu.');
        }
        $mu = ColumnProfiler::toNumber($sel['one_mu']) ?? throw new CompareMeansInputException('Nilai uji harus berupa angka, misalnya 70 atau 3,5.');

        $x = $this->numbers($rows, $column);
        $r = $this->calc->oneSample($x, $mu, $conf / 100);
        if ($r === null) {
            throw new CompareMeansInputException("Variabel \"{$column->column_name}\" membutuhkan minimal 2 data yang bervariasi (n = ".count($x).').');
        }

        $d = $r['desc'];
        $mu0 = StatisticsCalculator::format($mu, 4);

        return $this->result('one', [
            [
                'title' => 'One-Sample Statistics',
                'headers' => ['Variabel', 'N', 'Mean', 'Std. Deviation', 'Std. Error Mean'],
                'rows' => [[$column->column_name, $d['n'], $d['mean'], $d['sd'], $d['se']]],
            ],
            [
                'title' => "One-Sample Test (Test Value = {$mu0})",
                'headers' => ['Variabel', 't', 'df', 'Sig. (1-tailed)', 'Sig. (2-tailed)', 'Mean Difference', "{$conf}% CI Lower", "{$conf}% CI Upper", "Cohen's d"],
                'rows' => [[$column->column_name, $r['t'], $r['df'], $r['p1'], $r['p2'], $r['diff'], $r['ci'][0], $r['ci'][1], $r['cohen_d']]],
                'pcols' => [3, 4],
            ],
        ], $this->conclusion(
            $r['p2'], $conf,
            "rata-rata {$column->column_name} (".$this->n($d['mean']).") berbeda signifikan dari nilai uji {$mu0}",
            "rata-rata {$column->column_name} (".$this->n($d['mean']).") tidak berbeda signifikan dari nilai uji {$mu0}",
        ), [
            "H0: rata-rata populasi {$column->column_name} = {$mu0}. H1: rata-rata ≠ {$mu0} (dua sisi).",
            'Uji mengasumsikan data berdistribusi kira-kira normal; pada sampel kecil periksa histogramnya.',
        ], $this->explain->oneSample($column->column_name, $mu, $r, $conf));
    }

    private function runIndependent(array $rows, Collection $columns, Collection $numeric, array $groupable, array $sel, int $conf): array
    {
        $dep = $numeric->firstWhere('id', $sel['ind_var']) ?? throw new CompareMeansInputException('Pilih variabel numerik yang dibandingkan.');
        $group = $this->groupColumn($sel['ind_group'], $columns, $groupable, $dep);

        [$g1, $g2] = [$sel['ind_g1'], $sel['ind_g2']];
        if ($g1 === null || $g2 === null || $g1 === $g2) {
            throw new CompareMeansInputException('Pilih dua kelompok yang berbeda untuk dibandingkan.');
        }

        $split = $this->splitByGroup($rows, $dep, $group['column'], [$g1, $g2]);
        $r = $this->calc->independent($split[$g1], $split[$g2], $conf / 100);
        if ($r === null) {
            throw new CompareMeansInputException(
                'Kedua kelompok masing-masing butuh minimal 2 data dan tidak boleh konstan '
                .'(n kelompok "'.$g1.'" = '.count($split[$g1]).', kelompok "'.$g2.'" = '.count($split[$g2]).').'
            );
        }

        $lev = $r['levene'];
        $useWelch = $lev !== null && $lev['p'] < (1 - $conf / 100);
        $main = $useWelch ? $r['welch'] : $r['pooled'];
        $label = $useWelch ? 'varians tidak sama (Welch)' : 'varians sama';

        $tRow = fn (string $name, array $x) => [$name, $x['t'], $x['df'], $x['p2'], $x['diff'], $x['se'], $x['ci'][0], $x['ci'][1]];

        $tables = [
            [
                'title' => 'Group Statistics',
                'headers' => [$group['column']->column_name, 'N', 'Mean', 'Std. Deviation', 'Std. Error Mean'],
                'rows' => [
                    [$g1, $r['g1']['n'], $r['g1']['mean'], $r['g1']['sd'], $r['g1']['se']],
                    [$g2, $r['g2']['n'], $r['g2']['mean'], $r['g2']['sd'], $r['g2']['se']],
                ],
            ],
        ];
        if ($lev !== null) {
            $tables[] = [
                'title' => "Levene's Test for Equality of Variances",
                'headers' => ['F', 'df1', 'df2', 'Sig.'],
                'rows' => [[$lev['f'], $lev['df1'], $lev['df2'], $lev['p']]],
                'pcols' => [3],
            ];
        }
        $tables[] = [
            'title' => "Independent Samples Test ({$dep->column_name})",
            'headers' => ['', 't', 'df', 'Sig. (2-tailed)', 'Mean Difference', 'Std. Error Difference', "{$conf}% CI Lower", "{$conf}% CI Upper"],
            'rows' => [$tRow('Equal variances assumed', $r['pooled']), $tRow('Equal variances not assumed', $r['welch'])],
            'pcols' => [3],
        ];
        $tables[] = [
            'title' => 'Effect size',
            'headers' => ["Cohen's d"],
            'rows' => [[$r['cohen_d']]],
        ];

        $cmp = "rata-rata {$dep->column_name} kelompok {$g1} (".$this->n($r['g1']['mean']).") dan {$g2} (".$this->n($r['g2']['mean']).')';

        return $this->result('independent', $tables, $this->conclusion(
            $main['p2'], $conf,
            "{$cmp} berbeda signifikan",
            "{$cmp} tidak berbeda signifikan",
            "memakai baris {$label}",
        ), [
            "H0: rata-rata {$dep->column_name} sama pada kelompok {$g1} dan {$g2}. H1: rata-rata berbeda (dua sisi). Selisih = {$g1} − {$g2}.",
            $lev === null
                ? 'Uji Levene tidak dapat dihitung; baris "varians sama" dipakai sebagai acuan.'
                : 'Baris yang dipakai ditentukan oleh uji Levene: bila Sig. Levene < '.$this->alphaText($conf).', pakai "Equal variances not assumed"; bila tidak, pakai "Equal variances assumed".',
        ], $this->explain->independent($dep->column_name, $group['column']->column_name, $g1, $g2, $r, $conf, $useWelch));
    }

    private function runPaired(array $rows, Collection $numeric, array $sel, int $conf): array
    {
        $a = $numeric->firstWhere('id', $sel['pair_a']) ?? throw new CompareMeansInputException('Pilih variabel pertama.');
        $b = $numeric->firstWhere('id', $sel['pair_b']) ?? throw new CompareMeansInputException('Pilih variabel kedua.');
        if ($a->id === $b->id) {
            throw new CompareMeansInputException('Pilih dua variabel yang berbeda untuk dipasangkan.');
        }

        // Hanya baris yang kedua nilainya terisi (listwise), sehingga pasangan tidak bergeser.
        $xa = [];
        $xb = [];
        foreach ($rows as $row) {
            $va = $this->number($row[$a->position - 1] ?? null);
            $vb = $this->number($row[$b->position - 1] ?? null);
            if ($va !== null && $vb !== null) {
                $xa[] = $va;
                $xb[] = $vb;
            }
        }

        $r = $this->calc->paired($xa, $xb, $conf / 100);
        if ($r === null) {
            throw new CompareMeansInputException('Butuh minimal 2 pasangan data lengkap dengan selisih yang bervariasi (pasangan lengkap saat ini: '.count($xa).').');
        }

        $pair = "{$a->column_name} − {$b->column_name}";
        $dd = $r['diff'];

        return $this->result('paired', [
            [
                'title' => 'Paired Samples Statistics',
                'headers' => ['Variabel', 'N', 'Mean', 'Std. Deviation', 'Std. Error Mean'],
                'rows' => [
                    [$a->column_name, $r['a']['n'], $r['a']['mean'], $r['a']['sd'], $r['a']['se']],
                    [$b->column_name, $r['b']['n'], $r['b']['mean'], $r['b']['sd'], $r['b']['se']],
                ],
            ],
            [
                'title' => 'Paired Samples Correlations',
                'headers' => ['Pasangan', 'N', 'Correlation', 'Sig.'],
                'rows' => [[$pair, $r['a']['n'], $r['r'], $r['r_p']]],
                'pcols' => [3],
            ],
            [
                'title' => 'Paired Samples Test',
                'headers' => ['Pasangan', 'Mean', 'Std. Deviation', 'Std. Error Mean', "{$conf}% CI Lower", "{$conf}% CI Upper", 't', 'df', 'Sig. (2-tailed)', "Cohen's dz"],
                'rows' => [[$pair, $dd['mean'], $dd['sd'], $dd['se'], $r['ci'][0], $r['ci'][1], $r['t'], $r['df'], $r['p2'], $r['cohen_dz']]],
                'pcols' => [8],
            ],
        ], $this->conclusion(
            $r['p2'], $conf,
            "rata-rata {$a->column_name} (".$this->n($r['a']['mean']).") dan {$b->column_name} (".$this->n($r['b']['mean']).') berbeda signifikan',
            "rata-rata {$a->column_name} (".$this->n($r['a']['mean']).") dan {$b->column_name} (".$this->n($r['b']['mean']).') tidak berbeda signifikan',
        ), [
            "H0: rata-rata selisih ({$pair}) = 0. H1: rata-rata selisih ≠ 0 (dua sisi).",
            'Hanya baris dengan kedua nilai terisi yang dihitung ('.number_format(count($xa)).' dari '.number_format(count($rows)).' baris).',
            'Uji mengasumsikan selisih pasangan berdistribusi kira-kira normal.',
        ], $this->explain->paired($a->column_name, $b->column_name, $r, $conf));
    }

    private function runAnova(array $rows, Collection $columns, Collection $numeric, array $groupable, array $sel, int $conf): array
    {
        $dep = $numeric->firstWhere('id', $sel['anova_var']) ?? throw new CompareMeansInputException('Pilih variabel numerik (dependent).');
        $group = $this->groupColumn($sel['anova_group'], $columns, $groupable, $dep);

        $labels = array_column($group['meta']['values'], 'value');
        $split = $this->splitByGroup($rows, $dep, $group['column'], $labels);
        $split = array_filter($split, fn ($v) => count($v) > 0);

        $r = $this->calc->anova($split, $conf / 100);
        if ($r === null) {
            throw new CompareMeansInputException('Butuh minimal 2 kelompok dengan data, dan jumlah data harus lebih banyak dari jumlah kelompok.');
        }

        $c = $r['core'];
        $alphaText = $this->alphaText($conf);
        $lev = $r['levene'];
        $welch = $r['welch'];

        $tables = [
            [
                'title' => "Descriptives ({$dep->column_name})",
                'headers' => [$group['column']->column_name, 'N', 'Mean', 'Std. Deviation', 'Std. Error', "{$conf}% CI Lower", "{$conf}% CI Upper", 'Min', 'Max'],
                'rows' => array_merge(
                    array_map(fn ($d) => [$d['label'], $d['n'], $d['mean'], $d['sd'], $d['se'], $d['ci'][0] ?? null, $d['ci'][1] ?? null, $d['min'], $d['max']], $r['desc']),
                    [['Total', $r['n_total'], null, null, null, null, null, null, null]],
                ),
            ],
        ];
        if ($lev !== null) {
            $tables[] = [
                'title' => 'Test of Homogeneity of Variances (Levene, based on mean)',
                'headers' => ['Levene Statistic', 'df1', 'df2', 'Sig.'],
                'rows' => [[$lev['f'], $lev['df1'], $lev['df2'], $lev['p']]],
                'pcols' => [3],
            ];
        }
        $tables[] = [
            'title' => 'ANOVA',
            'headers' => ['', 'Sum of Squares', 'df', 'Mean Square', 'F', 'Sig.'],
            'rows' => [
                ['Between Groups', $c['ss_between'], $c['df_between'], $c['ms_between'], $c['f'], $c['p']],
                ['Within Groups', $c['ss_within'], $c['df_within'], $c['ms_within'], null, null],
                ['Total', $r['ss_total'], $r['df_total'], null, null, null],
            ],
            'pcols' => [5],
        ];
        if ($welch !== null) {
            $tables[] = [
                'title' => 'Robust Test of Equality of Means (Welch)',
                'headers' => ['Statistic', 'df1', 'df2', 'Sig.'],
                'rows' => [[$welch['f'], $welch['df1'], $welch['df2'], $welch['p']]],
                'pcols' => [3],
            ];
        }
        $tables[] = [
            'title' => 'Effect size',
            'headers' => ['Eta squared (η²)', 'Omega squared (ω²)'],
            'rows' => [[$r['eta2'], $r['omega2']]],
        ];
        if ($r['post'] !== []) {
            $tables[] = [
                'title' => "Multiple Comparisons (Bonferroni) — {$dep->column_name}",
                'headers' => ['(I) '.$group['column']->column_name, '(J)', 'Mean Difference (I−J)', 'Std. Error', 'Sig.', "{$conf}% CI Lower", "{$conf}% CI Upper"],
                'rows' => array_map(fn ($p) => [$p['i'], $p['j'], $p['diff'], $p['se'], $p['p'], $p['ci'][0], $p['ci'][1]], $r['post']),
                'pcols' => [4],
            ];
        }

        $notes = [
            "H0: rata-rata {$dep->column_name} sama pada semua kelompok {$group['column']->column_name}. H1: minimal satu pasang kelompok berbeda.",
            'Uji mengasumsikan data tiap kelompok kira-kira normal dan varians antarkelompok sama. '
            .($lev !== null && $lev['p'] < (1 - $conf / 100)
                ? "Uji Levene signifikan (Sig. < {$alphaText}) sehingga varians tidak homogen — rujuk uji Welch."
                : 'Bila uji Levene tidak signifikan, asumsi varians sama terpenuhi.'),
        ];
        if ($r['post'] === []) {
            $notes[] = 'Post hoc tidak ditampilkan karena jumlah kelompok lebih dari 10.';
        }

        $extra = $c['p'] !== null ? 'η² = '.$this->n($r['eta2'], 3) : null;
        $conclusion = $this->conclusion(
            $c['p'] ?? 1.0, $conf,
            "rata-rata {$dep->column_name} berbeda signifikan di antara {$r['k']} kelompok {$group['column']->column_name}",
            "rata-rata {$dep->column_name} tidak berbeda signifikan di antara {$r['k']} kelompok {$group['column']->column_name}",
            $extra,
        );
        if (($c['p'] ?? 1.0) < (1 - $conf / 100) && $r['post'] !== []) {
            $conclusion .= ' Lihat tabel Multiple Comparisons untuk mengetahui pasangan kelompok yang berbeda.';
        }

        return $this->result('anova', $tables, $conclusion, $notes, $this->explain->anova($dep->column_name, $group['column']->column_name, $r, $conf));
    }

    // ------------------------------------------------------------------ Bantu

    /**
     * @param  Collection<int, \App\Models\DatasetColumn>  $columns
     * @return array{column: \App\Models\DatasetColumn, meta: array}
     */
    private function groupColumn(?int $id, Collection $columns, array $groupable, object $dep): array
    {
        if ($groupable === []) {
            throw new CompareMeansInputException('Belum ada variabel pengelompok: dibutuhkan variabel kategorik (atau angka dengan sedikit nilai, mis. angkatan) yang memiliki 2–'.self::GROUP_MAX.' kategori.');
        }
        $meta = $groupable[$id] ?? throw new CompareMeansInputException('Pilih variabel pengelompok.');
        if ($meta['id'] === $dep->id) {
            throw new CompareMeansInputException('Variabel pengelompok tidak boleh sama dengan variabel yang dibandingkan.');
        }

        return ['column' => $columns->firstWhere('id', $meta['id']), 'meta' => $meta];
    }

    /**
     * Membagi nilai variabel dependen menurut kelompok. Baris dengan nilai kosong (dependen atau kelompok) dilewati.
     *
     * @param  array<int, string>  $labels
     * @return array<string, array<int, float>>
     */
    private function splitByGroup(array $rows, object $dep, object $group, array $labels): array
    {
        $out = array_fill_keys($labels, []);
        foreach ($rows as $row) {
            $label = $this->groupLabel($row[$group->position - 1] ?? null, $group);
            if ($label === null || ! array_key_exists($label, $out)) {
                continue;
            }
            $value = $this->number($row[$dep->position - 1] ?? null);
            if ($value !== null) {
                $out[$label][] = $value;
            }
        }

        return $out;
    }

    /** @return array<int, float> */
    private function numbers(array $rows, object $column): array
    {
        $values = [];
        foreach ($rows as $row) {
            $n = $this->number($row[$column->position - 1] ?? null);
            if ($n !== null) {
                $values[] = $n;
            }
        }

        return $values;
    }

    private function number(mixed $cell): ?float
    {
        return ColumnProfiler::isMissing($cell) ? null : ColumnProfiler::toNumber($cell);
    }

    /** @param  array<int, array<string, mixed>>  $tables */
    private function result(string $test, array $tables, string $conclusion, array $notes, array $explanation = []): array
    {
        return [
            'test' => $test,
            'title' => self::TESTS[$test],
            'tables' => $tables,
            'conclusion' => $conclusion,
            'notes' => $notes,
            'explanation' => $explanation,
        ];
    }

    /** Kalimat kesimpulan berdasarkan nilai-p dua sisi. */
    private function conclusion(float $p, int $conf, string $significant, string $notSignificant, ?string $extra = null): string
    {
        $alpha = 1 - $conf / 100;
        $sig = $p < $alpha;
        $pText = $p < 0.001 ? 'p < 0.001' : 'p = '.number_format($p, 3, '.', '');

        $text = "Pada tingkat kepercayaan {$conf}% (α = ".$this->alphaText($conf)."), {$pText}"
            .($sig ? ' < α, maka H0 ditolak: ' : ' ≥ α, maka H0 tidak ditolak: ')
            .($sig ? $significant : $notSignificant).'.';

        return $extra ? rtrim($text, '.')." ({$extra}).": $text;
    }

    private function alphaText(int $conf): string
    {
        return rtrim(rtrim(number_format(1 - $conf / 100, 2, '.', ''), '0'), '.');
    }

    private function n(?float $v, int $d = 2): string
    {
        return StatisticsCalculator::format($v, $d);
    }
}
