<?php

namespace App\Services\Dataset;

use Illuminate\Support\Collection;

/**
 * Menyusun menu "Loglinear" di dashboard analisis dari kolom + baris (yang sudah terfilter) + query string.
 *
 * Parameter query (semua berawalan lo_):
 *   lo_run / lo_prev   analisis yang dijalankan: general | logit | selection (lo_run = tombol yang baru ditekan)
 *   lo_conf            tingkat kepercayaan: 90 | 95 | 99 (α untuk uji dan batas penghapusan efek)
 *   lo_ge_vars[]       faktor (id kolom kategorik) untuk General Loglinear; lo_ge_model = saturated | main | two | three
 *   lo_lg_dep          variabel dependen Logit; lo_lg_ind[] = faktor independen; lo_lg_model = independence | main | saturated
 *   lo_ms_vars[]       faktor untuk Model Selection (eliminasi mundur hierarkis)
 *
 * Hasil berupa daftar tabel generik (judul, header, baris) — bentuk yang sama dengan Correlate —
 * sehingga view dan ekspor Excel memakai data yang sama.
 */
final class LoglinearAnalyzer
{
    public const TESTS = [
        'general' => 'General Loglinear',
        'logit' => 'Logit Loglinear',
        'selection' => 'Model Selection Loglinear',
    ];

    public const GENERAL_MODELS = [
        'saturated' => 'Jenuh (semua interaksi)',
        'main' => 'Efek utama saja (independensi)',
        'two' => 'Interaksi sampai 2 arah',
        'three' => 'Interaksi sampai 3 arah',
    ];

    public const LOGIT_MODELS = [
        'main' => 'Efek utama (dependen × tiap independen)',
        'independence' => 'Tanpa efek (dependen tidak terpengaruh independen)',
        'saturated' => 'Jenuh (dependen × semua kombinasi independen)',
    ];

    public const CONFIDENCE_LEVELS = [90, 95, 99];

    private const MAX_FACTORS = 4;

    private const MAX_LEVELS = 20;

    private const MAX_CELLS = 300;

    private const MIN_CASES = 5;

    private const MAX_STEPS = 10;

    public function __construct(
        private readonly LoglinearCalculator $calc,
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
        [$factors, $levelCounts, $skipped] = $this->eligibleFactors($columns, $rows);

        $conf = (int) ($query['lo_conf'] ?? 95);
        $conf = in_array($conf, self::CONFIDENCE_LEVELS, true) ? $conf : 95;

        $run = (string) ($query['lo_run'] ?? $query['lo_prev'] ?? '');
        $run = array_key_exists($run, self::TESTS) ? $run : null;

        $selected = $this->selection($query, $factors, $run !== null);

        $result = null;
        $error = null;
        if ($run !== null) {
            try {
                $result = match ($run) {
                    'general' => $this->runGeneral($rows, $factors, $selected, $conf),
                    'logit' => $this->runLogit($rows, $factors, $selected, $conf),
                    'selection' => $this->runSelection($rows, $factors, $selected, $conf),
                };
            } catch (LoglinearInputException $e) {
                $error = $e->getMessage();
            }
        }

        return [
            'tests' => self::TESTS,
            'tab' => $run ?? 'general',
            'ran' => $run,
            'conf' => $conf,
            'confLevels' => self::CONFIDENCE_LEVELS,
            'generalModels' => self::GENERAL_MODELS,
            'logitModels' => self::LOGIT_MODELS,
            'factors' => $factors,
            'levelCounts' => $levelCounts,
            'skipped' => $skipped,
            'maxFactors' => self::MAX_FACTORS,
            'maxLevels' => self::MAX_LEVELS,
            'selected' => $selected,
            'result' => $result,
            'error' => $error,
        ];
    }

    // ------------------------------------------------------------------ Pilihan

    /**
     * Faktor yang boleh dipakai: kolom kategorik (bukan pengenal) dengan 2–MAX_LEVELS kategori.
     *
     * @return array{0: Collection<int, \App\Models\DatasetColumn>, 1: array<int, int>, 2: array<int, string>}
     */
    private function eligibleFactors(Collection $columns, array $rows): array
    {
        $eligible = collect();
        $levelCounts = [];
        $skipped = [];

        foreach ($columns->filter(fn ($c) => $c->assigned_type === 'categorical' && $c->variable_role !== 'none') as $column) {
            $seen = [];
            foreach ($rows as $row) {
                $cell = $row[$column->position - 1] ?? null;
                if (! ColumnProfiler::isMissing($cell)) {
                    $seen[trim((string) $cell)] = true;
                    if (count($seen) > self::MAX_LEVELS) {
                        break;
                    }
                }
            }

            $count = count($seen);
            if ($count > self::MAX_LEVELS) {
                $skipped[] = $column->column_name;
            } elseif ($count >= 2) {
                $eligible->push($column);
                $levelCounts[(int) $column->id] = $count;
            }
        }

        return [$eligible->values(), $levelCounts, $skipped];
    }

    /** @return array<string, mixed> */
    private function selection(array $query, Collection $factors, bool $ran): array
    {
        $ids = $factors->pluck('id')->map(fn ($id) => (int) $id)->all();

        $many = function (string $key, array $default) use ($query, $ids, $ran): array {
            if (! array_key_exists($key, $query)) {
                return $ran ? [] : $default;
            }
            $raw = is_array($query[$key]) ? $query[$key] : [$query[$key]];
            $given = array_map('intval', array_filter($raw, 'is_scalar'));

            return array_values(array_filter($ids, fn ($id) => in_array($id, $given, true)));
        };

        $given = isset($query['lo_lg_dep']) && is_scalar($query['lo_lg_dep']) ? (int) $query['lo_lg_dep'] : 0;
        $dep = $factors->firstWhere('id', $given)?->id ?? ($ids[0] ?? null);

        $geModel = (string) ($query['lo_ge_model'] ?? 'saturated');
        $lgModel = (string) ($query['lo_lg_model'] ?? 'main');

        return [
            'ge_vars' => $many('lo_ge_vars', array_slice($ids, 0, 2)),
            'ge_model' => array_key_exists($geModel, self::GENERAL_MODELS) ? $geModel : 'saturated',
            'lg_dep' => $dep,
            'lg_ind' => $many('lo_lg_ind', array_slice($ids, 1, 1)),
            'lg_model' => array_key_exists($lgModel, self::LOGIT_MODELS) ? $lgModel : 'main',
            'ms_vars' => $many('lo_ms_vars', array_slice($ids, 0, min(3, count($ids)))),
        ];
    }

    // ------------------------------------------------------------------ General

    private function runGeneral(array $rows, Collection $factors, array $sel, int $conf): array
    {
        $vars = $this->pick($factors, $sel['ge_vars']);
        $this->requireCount($vars, 2, self::MAX_FACTORS, 'faktor');

        $prep = $this->prepare($rows, $vars);
        $names = $prep['names'];
        $k = count($vars);

        [$classes, $label, $saturated] = $this->generalClasses($sel['ge_model'], $k);

        $fit = $this->fitModel($prep, $classes, $saturated);

        $tables = array_merge(
            $this->dataTables($prep, array_fill(0, $k, 'Faktor')),
            [$this->modelTable($label, $classes, $names, $fit['params'], $fit['df'])],
            [$this->gofTable($fit['g2'], $fit['x2'], $fit['df'])],
            [$this->cellTable($prep, $fit)],
            [$this->parameterTable($prep, $fit, $conf)],
        );

        $alpha = 1 - $conf / 100;
        $conclusion = $this->fitConclusion($fit, $classes, $names, $alpha, $conf);

        if ($saturated) {
            $significant = $this->significantParameters($prep, $fit, $alpha);
            $conclusion .= $significant === []
                ? ' Tidak ada parameter yang signifikan secara individual (uji Wald).'
                : ' Parameter yang signifikan (uji Wald): '.implode('; ', array_slice($significant, 0, 4)).(count($significant) > 4 ? '; …' : '').'.';
        }

        $notes = [
            $saturated
                ? 'Model jenuh mencocokkan setiap sel dengan sempurna (G² = 0, df = 0) sehingga tidak ada uji kecocokan; yang diuji adalah parameter (efek) di dalamnya.'
                : 'H0: model sesuai dengan data. Sig. ≥ α berarti model cocok; Sig. < α berarti model tidak cocok (ada efek yang belum tertangkap).',
            'Model hierarkis: efek tingkat bawah dari setiap interaksi otomatis ikut. Estimasi memakai regresi Poisson (log-link); kategori terakhir tiap faktor menjadi acuan (parameter = 0).',
            'Nilai harapan = frekuensi yang diprediksi model. Residual terstandar/terkoreksi di luar ±'.$this->n(CorrelateCalculator::zCritical($alpha), 2).' menandai sel yang paling tidak cocok dengan model.',
        ];
        if ($fit['delta'] > 0) {
            $notes[] = 'Ada sel berfrekuensi 0, sehingga 0,5 ditambahkan ke setiap sel pada model jenuh (seperti SPSS) agar parameter terdefinisi; frekuensi harapan di tabel sudah termasuk tambahan ini.';
        }
        $notes = array_merge($notes, $this->casesNote($prep));

        $explanation = $this->explain->loglinearGeneral(
            $this->modelText($classes, $names), $saturated, $names, (float) $fit['g2'], (float) $fit['x2'], (int) $fit['df'],
            LoglinearCalculator::chiSquareUpperP($fit['g2'], $fit['df']), (int) $fit['params'], $prep['cells'], $prep['valid'],
            count(array_filter($prep['counts'], fn ($c) => $c === 0)), $saturated ? $this->significantParameters($prep, $fit, $alpha) : [], $conf,
        );

        return $this->result('general', $tables, $conclusion, $notes, $explanation);
    }

    /** @return array{0: array<int, array<int, int>>, 1: string, 2: bool} */
    private function generalClasses(string $model, int $k): array
    {
        $all = range(0, $k - 1);
        $order = ['main' => 1, 'two' => 2, 'three' => 3][$model] ?? $k;

        if ($order >= $k) {
            return [[$all], self::GENERAL_MODELS['saturated'], true];
        }

        return [LoglinearCalculator::combinations($all, $order), self::GENERAL_MODELS[$model], false];
    }

    // ------------------------------------------------------------------ Logit

    private function runLogit(array $rows, Collection $factors, array $sel, int $conf): array
    {
        $dep = $factors->firstWhere('id', $sel['lg_dep']) ?? throw new LoglinearInputException('Pilih variabel dependen.');
        $inds = $this->pick($factors, $sel['lg_ind']);
        $this->requireCount($inds, 1, self::MAX_FACTORS - 1, 'faktor independen');
        foreach ($inds as $c) {
            if ($c->id === $dep->id) {
                throw new LoglinearInputException("Variabel dependen tidak boleh sekaligus menjadi faktor independen (\"{$c->column_name}\").");
            }
        }

        $vars = array_merge([$dep], $inds);
        $prep = $this->prepare($rows, $vars);
        $names = $prep['names'];
        $k = count($vars);
        $indexes = range(1, $k - 1);

        // Faktor independen selalu masuk model dengan semua interaksinya (marginal independen ditetapkan oleh desain).
        $classes = match ($sel['lg_model']) {
            'independence' => [[0], $indexes],
            'saturated' => [array_merge([0], $indexes)],
            default => array_merge(array_map(fn ($i) => [0, $i], $indexes), [$indexes]),
        };
        $classes = LoglinearCalculator::maximal($classes);
        $saturated = count($classes) === 1 && count($classes[0]) === $k;
        $label = $saturated ? self::LOGIT_MODELS['saturated'] : self::LOGIT_MODELS[$sel['lg_model']];

        $fit = $this->fitModel($prep, $classes, $saturated);
        $alpha = 1 - $conf / 100;

        // Uji tiap efek yang melibatkan dependen: bandingkan model dengan vs tanpa efek itu.
        $effectRows = [];
        $significant = [];
        $tests = $this->deletionTests(
            $prep['counts'], $prep['levels'], $classes, [$indexes],
            fn (array $class) => in_array(0, $class, true) && count($class) >= 2,
        );
        foreach ($tests as $t) {
            $effectRows[] = [$this->className($t['class'], $names), $t['dg2'], $t['ddf'], $t['p']];
            if ($t['p'] !== null && $t['p'] < $alpha) {
                $significant[] = $t;
            }
        }

        $tables = array_merge(
            $this->dataTables($prep, array_merge(['Dependen'], array_fill(0, $k - 1, 'Independen'))),
            [$this->modelTable($label, $classes, $names, $fit['params'], $fit['df'])],
            [$this->gofTable($fit['g2'], $fit['x2'], $fit['df'])],
        );
        if ($effectRows !== []) {
            $tables[] = [
                'title' => 'Uji efek terhadap dependen (hapus efek, Likelihood Ratio)',
                'headers' => ['Efek', 'Δ Chi-square (LR)', 'df', 'Sig.'],
                'rows' => $effectRows,
                'pcols' => [3],
            ];
        }
        $tables[] = $this->cellTable($prep, $fit, range(1, $k - 1));
        $tables[] = $this->parameterTable($prep, $fit, $conf, fn (array $factorsOfColumn) => in_array(0, $factorsOfColumn, true), true);

        $depName = $dep->column_name;
        $conclusion = $this->fitConclusion($fit, $classes, $names, $alpha, $conf);
        if ($effectRows !== []) {
            $conclusion .= $significant === []
                ? " Tidak ada efek independen yang berpengaruh signifikan terhadap {$depName}."
                : ' Efek yang berpengaruh signifikan terhadap '.$depName.': '
                    .implode('; ', array_map(fn ($t) => $this->className($t['class'], $names).' (ΔG² = '.$this->n($t['dg2'], 2).', '.$this->pText($t['p']).')', $significant)).'.';
        } elseif ($sel['lg_model'] === 'independence') {
            $conclusion .= " Model ini mengasumsikan {$depName} tidak dipengaruhi faktor independen; bandingkan dengan model \"Efek utama\" untuk mengujinya.";
        }

        $notes = [
            "Logit loglinear memodelkan peluang kategori {$depName} dalam tiap kombinasi faktor independen. Interaksi antar faktor independen selalu ada di model (marginal independen ditetapkan oleh data), sehingga hanya efek yang melibatkan {$depName} yang bermakna.",
            'Exp(B) pada efek yang melibatkan dependen adalah rasio odds (odds ratio) kategori dependen tersebut dibanding kategori acuan (terakhir), relatif terhadap kategori acuan faktor independen. Exp(B) > 1 berarti odds lebih besar.',
            'Persentase dihitung di dalam tiap kombinasi faktor independen (jumlah per kombinasi = 100%).',
            'H0 pada uji kecocokan: model sesuai dengan data. Sig. ≥ α berarti model cocok. Kategori terakhir tiap faktor menjadi acuan.',
        ];
        if ($fit['delta'] > 0) {
            $notes[] = 'Ada sel berfrekuensi 0, sehingga 0,5 ditambahkan ke setiap sel pada model jenuh (seperti SPSS); frekuensi harapan di tabel sudah termasuk tambahan ini.';
        }
        $notes = array_merge($notes, $this->casesNote($prep));

        $explanation = $this->explain->loglinearLogit(
            $depName, array_map(fn ($c) => $c->column_name, $inds), $label, (float) $fit['g2'], (int) $fit['df'],
            LoglinearCalculator::chiSquareUpperP($fit['g2'], $fit['df']),
            array_map(fn ($t) => ['effect' => $this->className($t['class'], $names), 'dg2' => (float) $t['dg2'], 'p' => $t['p']], $tests),
            (string) $sel['lg_model'], $prep['valid'], $prep['cells'], $conf,
        );

        return $this->result('logit', $tables, $conclusion, $notes, $explanation);
    }

    // ------------------------------------------------------------------ Model Selection

    private function runSelection(array $rows, Collection $factors, array $sel, int $conf): array
    {
        $vars = $this->pick($factors, $sel['ms_vars']);
        $this->requireCount($vars, 2, self::MAX_FACTORS, 'faktor');

        $prep = $this->prepare($rows, $vars);
        $names = $prep['names'];
        $k = count($vars);
        $alpha = 1 - $conf / 100;
        $counts = $prep['counts'];
        $levels = $prep['levels'];
        $cells = $prep['cells'];

        // 1) Uji efek K-arah dan yang lebih tinggi (model orde ≤ K−1 melawan model jenuh).
        $order = [];
        for ($j = 0; $j <= $k; $j++) {
            $classes = $j === 0 ? [] : LoglinearCalculator::combinations(range(0, $k - 1), $j);
            $mu = $this->calc->ipf($counts, $levels, $classes);
            $stat = $this->calc->gof($counts, $mu);
            $order[$j] = $stat + ['df' => $cells - LoglinearCalculator::paramCount($classes, $levels)];
        }

        $higherRows = [];
        $kwayRows = [];
        for ($j = 1; $j <= $k; $j++) {
            $lo = $order[$j - 1];
            $hi = $order[$j];
            $higherRows[] = [$j, $lo['df'], $lo['g2'], LoglinearCalculator::chiSquareUpperP($lo['g2'], $lo['df']), $lo['x2'], LoglinearCalculator::chiSquareUpperP($lo['x2'], $lo['df'])];
            $dg = max(0.0, $lo['g2'] - $hi['g2']);
            $dx = max(0.0, $lo['x2'] - $hi['x2']);
            $dd = $lo['df'] - $hi['df'];
            $kwayRows[] = [$j, $dd, $dg, LoglinearCalculator::chiSquareUpperP($dg, $dd), $dx, LoglinearCalculator::chiSquareUpperP($dx, $dd)];
        }

        // 2) Eliminasi mundur: mulai dari model jenuh, hapus efek dengan Sig. terbesar selama ≥ α.
        $classes = [range(0, $k - 1)];
        $modelRows = [];
        $stepRows = [];
        $removed = [];
        $addModel = function (int $step, array $classes) use (&$modelRows, $counts, $levels, $cells, $names): array {
            $stat = $this->calc->gof($counts, $this->calc->ipf($counts, $levels, $classes));
            $df = $cells - LoglinearCalculator::paramCount($classes, $levels);
            $modelRows[] = [$step, $this->modelText($classes, $names), $stat['g2'], $df, LoglinearCalculator::chiSquareUpperP($stat['g2'], $df)];

            return $stat + ['df' => $df];
        };
        $addModel(0, $classes);

        $step = 0;
        $stopReason = 'selesai';
        while ($classes !== []) {
            if ($step >= self::MAX_STEPS) {
                $stopReason = 'batas';
                break;
            }

            $tests = $this->deletionTests($counts, $levels, $classes, [], fn () => true);
            if ($tests === []) {
                break;
            }

            $best = null;
            foreach ($tests as $i => $t) {
                if ($best === null || $t['p'] > $tests[$best]['p']) {
                    $best = $i;
                }
            }

            $step++;
            $delete = $tests[$best]['p'] >= $alpha;
            foreach ($tests as $i => $t) {
                $decision = ($i === $best && $delete) ? 'Dihapus' : ($t['p'] < $alpha ? 'Signifikan, dipertahankan' : 'Tidak signifikan');
                $stepRows[] = [$step, $this->className($t['class'], $names), $t['dg2'], $t['ddf'], $t['p'], $decision];
            }

            if (! $delete) {
                $stopReason = 'selesai';
                break;
            }

            $removed[] = $this->className($tests[$best]['class'], $names);
            $classes = $tests[$best]['classes'];
            $addModel($step, $classes);
        }

        // 3) Model akhir.
        $final = $this->fitFinal($prep, $classes);
        $finalText = $this->modelText($classes, $names);

        $tables = array_merge(
            $this->dataTables($prep, array_fill(0, $k, 'Faktor')),
            [
                [
                    'title' => 'K-Way and Higher-Order Effects (efek orde K ke atas sama dengan nol)',
                    'headers' => ['K', 'df', 'Likelihood Ratio χ²', 'Sig.', 'Pearson χ²', 'Sig.'],
                    'rows' => $higherRows,
                    'pcols' => [3, 5],
                ],
                [
                    'title' => 'K-Way Effects (efek orde K saja sama dengan nol)',
                    'headers' => ['K', 'df', 'Likelihood Ratio χ²', 'Sig.', 'Pearson χ²', 'Sig.'],
                    'rows' => $kwayRows,
                    'pcols' => [3, 5],
                ],
                [
                    'title' => 'Model tiap langkah eliminasi mundur',
                    'headers' => ['Langkah', 'Generating class', 'Likelihood Ratio χ²', 'df', 'Sig.'],
                    'rows' => $modelRows,
                    'pfmt' => [4],
                ],
            ],
        );
        if ($stepRows !== []) {
            $tables[] = [
                'title' => 'Uji penghapusan efek per langkah (Partial Association)',
                'headers' => ['Langkah', 'Efek diuji', 'Δ Chi-square (LR)', 'df', 'Sig.', 'Keputusan'],
                'rows' => $stepRows,
                'pcols' => [4],
            ];
        }

        $tables[] = $this->modelTable('Model akhir (hasil eliminasi mundur)', $classes, $names, $final['params'], $final['df']);
        $tables[] = $this->gofTable($final['g2'], $final['x2'], $final['df']);
        $tables[] = $this->cellTable($prep, $final);
        if ($final['beta'] !== null) {
            $tables[] = $this->parameterTable($prep, $final, $conf);
        }

        $finalP = LoglinearCalculator::chiSquareUpperP($final['g2'], $final['df']);
        $head = "Dengan eliminasi mundur pada α = {$this->alphaText($conf)}, ";
        if ($removed === []) {
            $conclusion = $head."tidak ada efek yang dapat dihapus karena semua efek signifikan, sehingga model jenuh ({$finalText}) dipertahankan.";
        } else {
            $conclusion = $head.count($removed).' efek dihapus ('.implode(', ', $removed).") dan model akhir adalah {$finalText}"
                .($finalP === null
                    ? ' (model jenuh).'
                    : ' (G² = '.$this->n($final['g2'], 2).', df = '.$final['df'].', '.$this->pText($finalP).'; model '.($finalP >= $alpha ? 'cocok' : 'masih kurang cocok').' dengan data).');
        }

        $notes = [
            'Eliminasi mundur hierarkis: mulai dari model jenuh (interaksi tertinggi), lalu di tiap langkah efek dengan Sig. terbesar dihapus bila Sig. ≥ α; proses berhenti saat semua efek yang tersisa signifikan.',
            'Efek diuji lewat perubahan Likelihood Ratio χ² (ΔG²) antara model sebelum dan sesudah efek dihapus. Efek tingkat bawah tidak dapat dihapus selama masih termuat dalam interaksi yang dipertahankan.',
            'Tabel K-way membantu melihat orde interaksi apa yang diperlukan: "K-Way and Higher-Order" menguji apakah efek orde K ke atas semuanya nol; "K-Way" menguji orde K saja.',
            'Untuk model akhir, H0 pada uji kecocokan: model sesuai dengan data (Sig. ≥ α berarti cocok).',
        ];
        if ($stopReason === 'batas') {
            $notes[] = 'Proses dihentikan pada batas '.self::MAX_STEPS.' langkah; mungkin masih ada efek yang dapat dihapus.';
        }
        if ($final['beta'] === null) {
            $notes[] = 'Parameter model akhir tidak dapat diestimasi (ada kombinasi kategori yang tidak pernah muncul), sehingga tabel parameter tidak ditampilkan.';
        }
        $notes = array_merge($notes, $this->casesNote($prep));

        $kwayInfo = [];
        foreach ($kwayRows as $kr) {
            $kwayInfo[] = ['k' => (int) $kr[0], 'p' => $kr[3]];
        }
        $explanation = $this->explain->loglinearSelection(
            $names, $removed, $finalText, $finalP, (float) $final['g2'], (int) $final['df'], $kwayInfo,
            $step, $stopReason === 'batas', $prep['valid'], $prep['cells'], $conf,
        );

        return $this->result('selection', $tables, $conclusion, $notes, $explanation);
    }

    // ------------------------------------------------------------------ Penghapusan efek (Partial Association)

    /**
     * Menguji tiap generating class: hapus kelas itu (diganti himpunan bagian orde −1) dan lihat naiknya G².
     *
     * @param  array<int, int>  $counts
     * @param  array<int, array<int, int>>  $classes
     * @param  array<int, array<int, int>>  $protect  kelas yang selalu dipertahankan (marginal tetap)
     * @return array<int, array{class: array<int, int>, classes: array<int, array<int, int>>, dg2: float, ddf: int, p: ?float}>
     */
    private function deletionTests(array $counts, array $levels, array $classes, array $protect, callable $filter): array
    {
        $cells = count($counts);
        $classes = LoglinearCalculator::maximal($classes);
        $baseStat = $this->calc->gof($counts, $this->calc->ipf($counts, $levels, $classes));
        $baseDf = $cells - LoglinearCalculator::paramCount($classes, $levels);

        $out = [];
        foreach ($classes as $i => $class) {
            if (! $filter($class)) {
                continue;
            }

            $next = $protect;
            foreach ($classes as $j => $other) {
                if ($j !== $i) {
                    $next[] = $other;
                }
            }
            if (count($class) > 1) {
                foreach (LoglinearCalculator::combinations($class, count($class) - 1) as $subset) {
                    $next[] = $subset;
                }
            }
            $next = LoglinearCalculator::maximal($next);

            $df = $cells - LoglinearCalculator::paramCount($next, $levels);
            $ddf = $df - $baseDf;
            if ($ddf <= 0) {
                continue;
            }

            $stat = $this->calc->gof($counts, $this->calc->ipf($counts, $levels, $next));
            $dg = max(0.0, $stat['g2'] - $baseStat['g2']);
            $out[] = [
                'class' => $class,
                'classes' => $next,
                'dg2' => $dg,
                'ddf' => $ddf,
                'p' => LoglinearCalculator::chiSquareUpperP($dg, $ddf),
            ];
        }

        return $out;
    }

    // ------------------------------------------------------------------ Data & model

    /**
     * Tabel kontingensi dari baris yang SEMUA faktornya terisi (listwise).
     *
     * @param  array<int, object>  $vars
     * @return array{names: array<int, string>, labels: array<int, array<int, string>>, levels: array<int, int>, counts: array<int, int>, cells: int, valid: int, total: int}
     */
    private function prepare(array $rows, array $vars): array
    {
        $k = count($vars);
        $cases = [];
        $seen = array_fill(0, $k, []);
        foreach ($rows as $row) {
            $vector = [];
            foreach ($vars as $v) {
                $cell = $row[$v->position - 1] ?? null;
                if (ColumnProfiler::isMissing($cell)) {
                    continue 2;
                }
                $vector[] = trim((string) $cell);
            }
            $cases[] = $vector;
            foreach ($vector as $i => $text) {
                $seen[$i][$text] = true;
            }
        }

        $valid = count($cases);
        if ($valid < self::MIN_CASES) {
            throw new LoglinearInputException('Butuh minimal '.self::MIN_CASES.' baris dengan semua variabel terisi (baris lengkap saat ini: '.$valid.').');
        }

        $labels = [];
        $levels = [];
        $index = [];
        $names = [];
        foreach ($vars as $i => $v) {
            $names[] = $v->column_name;
            $list = array_map('strval', array_keys($seen[$i]));
            usort($list, fn ($a, $b) => strnatcasecmp($a, $b));

            if (count($list) < 2) {
                throw new LoglinearInputException("Variabel \"{$v->column_name}\" hanya punya 1 kategori pada baris yang lengkap, sehingga tidak bisa dianalisis.");
            }
            if (count($list) > self::MAX_LEVELS) {
                throw new LoglinearInputException("Variabel \"{$v->column_name}\" punya ".count($list).' kategori; maksimum '.self::MAX_LEVELS.'.');
            }

            $labels[] = $list;
            $levels[] = count($list);
            $index[] = array_flip($list);
        }

        $cells = array_product($levels);
        if ($cells > self::MAX_CELLS) {
            throw new LoglinearInputException("Kombinasi faktor menghasilkan {$cells} sel (maksimum ".self::MAX_CELLS.'). Pilih lebih sedikit faktor atau faktor dengan kategori lebih sedikit.');
        }

        $counts = array_fill(0, $cells, 0);
        foreach ($cases as $vector) {
            $cell = 0;
            foreach ($vector as $i => $text) {
                $cell = $cell * $levels[$i] + $index[$i][$text];
            }
            $counts[$cell]++;
        }

        return [
            'names' => $names,
            'labels' => $labels,
            'levels' => $levels,
            'counts' => $counts,
            'cells' => $cells,
            'valid' => $valid,
            'total' => count($rows),
        ];
    }

    /**
     * Kecocokan lengkap (parameter, residual). Model jenuh dengan sel kosong diberi tambahan 0,5 per sel.
     *
     * @return array<string, mixed>
     */
    private function fitModel(array $prep, array $classes, bool $saturated): array
    {
        $delta = ($saturated && in_array(0, $prep['counts'], true)) ? 0.5 : 0.0;
        $fit = $this->calc->fit($prep['counts'], $prep['levels'], $classes, $delta);

        if ($fit === null) {
            throw new LoglinearInputException('Model tidak dapat diestimasi: ada kombinasi kategori yang tidak pernah muncul (frekuensi marginal 0). Pilih model yang lebih sederhana atau kurangi jumlah faktor.');
        }

        return $fit + ['delta' => $delta];
    }

    /**
     * Model akhir Model Selection: kecocokan lengkap bila bisa; bila tidak, hanya nilai harapan dari IPF.
     *
     * @return array<string, mixed>
     */
    private function fitFinal(array $prep, array $classes): array
    {
        $saturated = count($classes) === 1 && count($classes[0]) === count($prep['levels']);
        $delta = ($saturated && in_array(0, $prep['counts'], true)) ? 0.5 : 0.0;
        $fit = $this->calc->fit($prep['counts'], $prep['levels'], $classes, $delta);
        if ($fit !== null) {
            return $fit + ['delta' => $delta];
        }

        $mu = $this->calc->ipf($prep['counts'], $prep['levels'], $classes);
        $stat = $this->calc->gof($prep['counts'], $mu);
        $params = LoglinearCalculator::paramCount($classes, $prep['levels']);

        return [
            'mu' => $mu,
            'g2' => $stat['g2'],
            'x2' => $stat['x2'],
            'df' => $prep['cells'] - $params,
            'params' => $params,
            'columns' => [],
            'beta' => null,
            'se' => null,
            'hat' => null,
            'delta' => 0.0,
        ];
    }

    // ------------------------------------------------------------------ Tabel

    /**
     * @param  array<int, string>  $roles
     * @return array<int, array<string, mixed>>
     */
    private function dataTables(array $prep, array $roles): array
    {
        $zero = count(array_filter($prep['counts'], fn ($c) => $c === 0));
        $factorRows = [];
        foreach ($prep['names'] as $i => $name) {
            $factorRows[] = [$name, $roles[$i], $prep['levels'][$i], implode(', ', $prep['labels'][$i])];
        }

        return [
            [
                'title' => 'Data Information',
                'headers' => ['Keterangan', 'Jumlah'],
                'rows' => [
                    ['Kasus valid (semua variabel terisi)', $prep['valid']],
                    ['Kasus dikeluarkan (ada sel kosong)', $prep['total'] - $prep['valid']],
                    ['Total baris', $prep['total']],
                    ['Jumlah sel tabel', $prep['cells']],
                    ['Sel dengan frekuensi 0', $zero],
                ],
            ],
            [
                'title' => 'Faktor dan kategori (kategori terakhir = acuan)',
                'headers' => ['Variabel', 'Peran', 'Jumlah kategori', 'Kategori'],
                'rows' => $factorRows,
            ],
        ];
    }

    private function modelTable(string $label, array $classes, array $names, int $params, int $df): array
    {
        return [
            'title' => 'Model yang dicocokkan',
            'headers' => ['Model', 'Generating class', 'Jumlah parameter', 'df'],
            'rows' => [[$label, $this->modelText($classes, $names), $params, $df]],
        ];
    }

    private function gofTable(float $g2, float $x2, int $df): array
    {
        return [
            'title' => 'Goodness-of-Fit Tests',
            'headers' => ['Uji', 'Chi-square', 'df', 'Sig.'],
            'rows' => [
                ['Likelihood Ratio', $g2, $df, LoglinearCalculator::chiSquareUpperP($g2, $df)],
                ['Pearson Chi-Square', $x2, $df, LoglinearCalculator::chiSquareUpperP($x2, $df)],
            ],
            'pfmt' => [3], // Sig. kecil di sini berarti model TIDAK cocok, jadi tidak disorot sebagai "signifikan"
        ];
    }

    /**
     * Frekuensi teramati, harapan, dan residual tiap sel. Dengan $groupFactors (Logit), persentase
     * dihitung dalam tiap kombinasi faktor tersebut.
     *
     * @param  array<int, int>|null  $groupFactors
     */
    private function cellTable(array $prep, array $fit, ?array $groupFactors = null): array
    {
        $mu = $fit['mu'];
        $hat = $fit['hat'];
        $levels = $prep['levels'];

        $groupObs = [];
        $groupFit = [];
        if ($groupFactors !== null) {
            foreach ($prep['counts'] as $c => $o) {
                $key = $this->groupKey($c, $levels, $groupFactors);
                $groupObs[$key] = ($groupObs[$key] ?? 0) + $o;
                $groupFit[$key] = ($groupFit[$key] ?? 0.0) + $mu[$c];
            }
        }

        $headers = $prep['names'];
        $headers[] = 'Observed';
        $headers[] = 'Expected';
        if ($groupFactors !== null) {
            $headers[] = '% Observed';
            $headers[] = '% Expected';
        } else {
            $headers[] = 'Residual';
        }
        $headers[] = 'Std. Residual';
        $headers[] = 'Adj. Residual';
        if ($groupFactors === null) {
            $headers[] = 'Deviance Residual';
        }

        $rows = [];
        foreach ($prep['counts'] as $c => $o) {
            $coords = LoglinearCalculator::coords($c, $levels);
            $row = [];
            foreach ($coords as $f => $l) {
                $row[] = $prep['labels'][$f][$l];
            }

            $m = $mu[$c];
            $res = $o - $m;
            $std = $m > 0 ? $res / sqrt($m) : null;
            $adj = ($hat !== null && $m > 0 && 1 - $hat[$c] > 1e-8) ? $res / sqrt($m * (1 - $hat[$c])) : null;

            $row[] = $o;
            $row[] = $m;
            if ($groupFactors !== null) {
                $key = $this->groupKey($c, $levels, $groupFactors);
                $row[] = $groupObs[$key] > 0 ? 100 * $o / $groupObs[$key] : null;
                $row[] = $groupFit[$key] > 0 ? 100 * $m / $groupFit[$key] : null;
            } else {
                $row[] = $res;
            }
            $row[] = $std;
            $row[] = $adj;
            if ($groupFactors === null) {
                $dev = 2 * (($o > 0 && $m > 0 ? $o * log($o / $m) : 0.0) - ($o - $m));
                $row[] = ($res >= 0 ? 1 : -1) * sqrt(max(0.0, $dev));
            }
            $rows[] = $row;
        }

        return [
            'title' => 'Cell Counts and Residuals',
            'headers' => $headers,
            'rows' => $rows,
        ];
    }

    /**
     * @param  (callable(array<int, int>): bool)|null  $only  hanya kolom yang faktornya lolos filter
     */
    private function parameterTable(array $prep, array $fit, int $conf, ?callable $only = null, bool $odds = false): array
    {
        $alpha = 1 - $conf / 100;
        $zCrit = CorrelateCalculator::zCritical($alpha);

        $headers = ['Parameter', 'Estimate', 'Std. Error', 'z', 'Sig.', "{$conf}% CI Lower", "{$conf}% CI Upper"];
        if ($odds) {
            array_push($headers, 'Exp(B)', "Exp(B) {$conf}% Lower", "Exp(B) {$conf}% Upper");
        }

        $rows = [];
        foreach ($fit['columns'] as $j => $col) {
            if ($only !== null && ! $only($col['factors'])) {
                continue;
            }

            $b = $fit['beta'][$j];
            $se = $fit['se'][$j];
            $z = $se > 0 ? $b / $se : null;
            $lo = $se > 0 ? $b - $zCrit * $se : null;
            $hi = $se > 0 ? $b + $zCrit * $se : null;

            $row = [
                $this->parameterLabel($col, $prep),
                $b,
                $se > 0 ? $se : null,
                $z,
                $z === null ? null : CorrelateCalculator::normalTwoTailedP($z),
                $lo,
                $hi,
            ];
            if ($odds) {
                $row[] = $this->safeExp($b);
                $row[] = $lo === null ? null : $this->safeExp($lo);
                $row[] = $hi === null ? null : $this->safeExp($hi);
            }
            $rows[] = $row;
        }

        return [
            'title' => $odds ? 'Parameter Estimates (efek terhadap dependen)' : 'Parameter Estimates',
            'headers' => $headers,
            'rows' => $rows,
            'pcols' => [4],
        ];
    }

    /** @param  array{factors: array<int, int>, levels: array<int, int>}  $col */
    private function parameterLabel(array $col, array $prep): string
    {
        if ($col['factors'] === []) {
            return 'Konstanta';
        }

        $parts = [];
        foreach ($col['factors'] as $i => $f) {
            $parts[] = '['.$prep['names'][$f].' = '.$prep['labels'][$f][$col['levels'][$i]].']';
        }

        return implode(' * ', $parts);
    }

    /** @return array<int, string> parameter signifikan (kecuali konstanta), mis. "[A = x] (p = 0.012)" */
    private function significantParameters(array $prep, array $fit, float $alpha): array
    {
        $out = [];
        foreach ($fit['columns'] as $j => $col) {
            if ($col['factors'] === [] || ! ($fit['se'][$j] > 0)) {
                continue;
            }
            $p = CorrelateCalculator::normalTwoTailedP($fit['beta'][$j] / $fit['se'][$j]);
            if ($p < $alpha) {
                $out[] = $this->parameterLabel($col, $prep).' ('.$this->pText($p).')';
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------ Kesimpulan & bantu

    private function fitConclusion(array $fit, array $classes, array $names, float $alpha, int $conf): string
    {
        $text = $this->modelText($classes, $names);
        $head = "Pada tingkat kepercayaan {$conf}% (α = {$this->alphaText($conf)}), model {$text} ";

        $p = LoglinearCalculator::chiSquareUpperP($fit['g2'], $fit['df']);
        if ($p === null) {
            return $head.'adalah model jenuh: mencocokkan semua sel dengan sempurna (G² = 0, df = 0).';
        }

        $stat = 'G² = '.$this->n($fit['g2'], 2).', df = '.$fit['df'].', '.$this->pText($p);

        return $p >= $alpha
            ? $head."cocok dengan data ({$stat} ≥ α, H0 tidak ditolak)."
            : $head."tidak cocok dengan data ({$stat}; Sig. < α, H0 ditolak), artinya ada efek penting yang belum masuk ke model.";
    }

    /** @return array<int, string> */
    private function casesNote(array $prep): array
    {
        $notes = [];
        if ($prep['valid'] < $prep['total']) {
            $notes[] = number_format($prep['total'] - $prep['valid']).' dari '.number_format($prep['total']).' baris dikeluarkan karena ada sel kosong pada variabel terpilih (listwise).';
        }
        $expectedSmall = $prep['valid'] / $prep['cells'];
        if ($expectedSmall < 1) {
            $notes[] = 'Rata-rata frekuensi per sel kurang dari 1 ('.$this->n($expectedSmall, 2).'): data jarang (sparse) sehingga pendekatan chi-square kurang akurat. Pertimbangkan menggabung kategori.';
        }

        return $notes;
    }

    /**
     * @param  array<int, object>  $vars
     * @param  array<int, int>  $ids
     * @return array<int, object>
     */
    private function pick(Collection $factors, array $ids): array
    {
        return $factors->filter(fn ($c) => in_array((int) $c->id, $ids, true))->values()->all();
    }

    private function requireCount(array $vars, int $min, int $max, string $what): void
    {
        if (count($vars) < $min) {
            throw new LoglinearInputException("Pilih minimal {$min} {$what} (variabel kategorik).");
        }
        if (count($vars) > $max) {
            throw new LoglinearInputException("Pilih paling banyak {$max} {$what}.");
        }
    }

    /** @param  array<int, int>  $factors */
    private function groupKey(int $cell, array $levels, array $factors): string
    {
        $coords = LoglinearCalculator::coords($cell, $levels);

        return implode('-', array_map(fn ($f) => $coords[$f], $factors));
    }

    /** @param  array<int, int>  $class */
    private function className(array $class, array $names): string
    {
        return implode(' * ', array_map(fn ($f) => $names[$f], $class));
    }

    /** @param  array<int, array<int, int>>  $classes */
    private function modelText(array $classes, array $names): string
    {
        if ($classes === []) {
            return '(konstanta saja)';
        }

        return implode(', ', array_map(fn ($class) => $this->className($class, $names), LoglinearCalculator::maximal($classes)));
    }

    private function safeExp(float $v): ?float
    {
        return abs($v) > 600 ? null : exp($v);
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

    private function pText(?float $p): string
    {
        if ($p === null) {
            return 'p tidak tersedia';
        }

        return $p < 0.001 ? 'p < 0.001' : 'p = '.number_format($p, 3, '.', '');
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
