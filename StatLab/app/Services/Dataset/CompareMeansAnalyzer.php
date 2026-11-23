<?php

namespace App\Services\Dataset;

use Illuminate\Support\Collection;

/**
 * Menyusun menu "Compare Means" di dashboard analisis dari kolom + baris (yang sudah terfilter) + query string.
 *
 * Parameter query (semua berawalan cm_):
 *   cm_run / cm_prev        uji yang dijalankan: one | independent | paired | anova (cm_run = tombol yang baru ditekan)
 *   cm_conf                 tingkat kepercayaan: 90 | 95 | 99
 *   cm_one_var, cm_one_mu
 *   cm_ind_var, cm_ind_group, cm_ind_g1, cm_ind_g2
 *   cm_pair_a, cm_pair_b
 *   cm_anova_var, cm_anova_group
 *
 * Hasil berupa daftar tabel generik (judul, header, baris) sehingga view dan ekspor Excel memakai data yang sama.
 */
final class CompareMeansAnalyzer
{
    public const TESTS = [
        'one' => 'One-Sample T Test',
        'independent' => 'Independent-Samples T Test',
        'paired' => 'Paired-Samples T Test',
        'anova' => 'One-Way ANOVA',
    ];

    public const CONFIDENCE_LEVELS = [90, 95, 99];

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

        $conf = (int) ($query['cm_conf'] ?? 95);
        $conf = in_array($conf, self::CONFIDENCE_LEVELS, true) ? $conf : 95;

        $selected = $this->selection($query, $numeric, $groupable);

        $run = (string) ($query['cm_run'] ?? $query['cm_prev'] ?? '');
        $run = array_key_exists($run, self::TESTS) ? $run : null;

        $result = null;
        $error = null;
        if ($run !== null) {
            try {
                $result = match ($run) {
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
            'tab' => $run ?? 'one',
            'ran' => $run,
            'conf' => $conf,
            'confLevels' => self::CONFIDENCE_LEVELS,
            'numeric' => $numeric,
            'groupable' => $groupable,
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
    private function groupableColumns(Collection $columns, array $rows): array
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

            if (count($counts) < self::GROUP_MIN || count($counts) > self::GROUP_MAX) {
                continue;
            }

            // Kolom numerik dengan banyak nilai unik (mis. IPK, jam belajar) bukan pengelompok yang berguna.
            if ($column->assigned_type === 'numeric' && count($counts) > 10) {
                continue;
            }

            if ($column->assigned_type === 'numeric') {
                uksort($counts, fn ($a, $b) => (float) $a <=> (float) $b);
            } else {
                arsort($counts);
            }

            $values = [];
            foreach ($counts as $value => $count) {
                $values[] = ['value' => (string) $value, 'count' => $count];
            }

            $result[$column->id] = ['id' => $column->id, 'name' => $column->column_name, 'values' => $values];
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
    private function selection(array $query, Collection $numeric, array $groupable): array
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
        ];
    }

    // ------------------------------------------------------------------ Uji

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
