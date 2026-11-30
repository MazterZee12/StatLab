<?php

namespace App\Services\Dataset;

use Illuminate\Support\Collection;

/**
 * Menyusun menu "General Linear Model" di dashboard analisis: Univariate, Multivariate, dan Repeated Measures
 * (Define Factor(s)), dari kolom + baris (yang sudah terfilter) + query string.
 *
 * Parameter query (semua berawalan gl_):
 *   gl_run / gl_prev         uji yang dijalankan: univariate | multivariate | repeated
 *   gl_conf                  tingkat kepercayaan: 90 | 95 | 99
 *   gl_un_*  (Univariate)    dep, fix[], cov[], model, ss, opts[], post, adj
 *   gl_mv_*  (Multivariate)  dep[], fix[], cov[], model, ss, opts[], post, adj
 *   gl_rm_*  (Repeated)      f1_name, f1_lv, f2_name, f2_lv, slots[], btw[], cov[], model, opts[], adj
 *
 * Rumus mengikuti SPSS: jumlah kuadrat Type III (bawaan), Type I, atau Type II; uji multivariat Pillai/Wilks/
 * Hotelling/Roy; Mauchly + epsilon Greenhouse-Geisser/Huynh-Feldt/Lower-bound; Levene; Box's M; post hoc.
 * Hasil berupa daftar tabel generik (judul, header, baris) sehingga view, Excel, dan Word memakai data yang sama.
 */
final class GlmAnalyzer
{
    public const TESTS = [
        'univariate' => 'GLM Univariate',
        'multivariate' => 'GLM Multivariate',
        'repeated' => 'GLM Repeated Measures',
    ];

    public const CONFIDENCE_LEVELS = [90, 95, 99];

    public const SS_TYPES = [3 => 'Type III', 2 => 'Type II', 1 => 'Type I'];

    /** Pilihan "Options…" tiap dialog. */
    public const OPTIONS = [
        'desc' => 'Descriptive statistics',
        'eta' => 'Estimates of effect size',
        'power' => 'Observed power',
        'param' => 'Parameter estimates',
        'homog' => 'Homogeneity tests',
        'sscp' => 'Residual SSCP matrix',
        'emm' => 'Estimated marginal means',
        'cmp' => 'Compare main effects',
    ];

    /** Opsi yang tersedia per jenis uji. */
    public const OPTIONS_BY_TEST = [
        'univariate' => ['desc', 'eta', 'power', 'param', 'homog', 'emm', 'cmp'],
        'multivariate' => ['desc', 'eta', 'power', 'param', 'homog', 'sscp', 'emm', 'cmp'],
        'repeated' => ['desc', 'eta', 'power', 'homog', 'emm', 'cmp'],
    ];

    public const DEFAULT_OPTIONS = ['desc', 'eta', 'homog'];

    private const MAX_LEVELS = 15;

    private const MAX_CELLS = 300;

    private const MAX_PARAMS = 120;

    public const RM_MAX_SLOTS = 12;

    /** Variabel numerik dengan sedikit nilai unik (mis. angkatan) boleh dipakai sebagai faktor. */
    private const MAX_NUMERIC_UNIQUE = 10;

    public function __construct(
        private readonly GlmCalculator $calc = new GlmCalculator,
        private readonly CompareMeansCalculator $cmc = new CompareMeansCalculator,
        private readonly GlmExplainer $explain = new GlmExplainer,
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
        $factors = $this->factorColumns($columns, $rows);

        $conf = (int) ($query['gl_conf'] ?? 95);
        $conf = in_array($conf, self::CONFIDENCE_LEVELS, true) ? $conf : 95;

        $selected = $this->selection($query, $numeric, $factors);

        $run = (string) ($query['gl_run'] ?? $query['gl_prev'] ?? '');
        $run = array_key_exists($run, self::TESTS) ? $run : null;

        $result = null;
        $error = null;
        if ($run !== null) {
            try {
                $result = match ($run) {
                    'univariate' => $this->runBetween(false, $rows, $columns, $numeric, $factors, $selected['un'], $conf),
                    'multivariate' => $this->runBetween(true, $rows, $columns, $numeric, $factors, $selected['mv'], $conf),
                    'repeated' => $this->runRepeated($rows, $columns, $numeric, $factors, $selected['rm'], $conf),
                };
            } catch (GlmInputException $e) {
                $error = $e->getMessage();
            }
        }

        return [
            'tests' => self::TESTS,
            'tab' => $run ?? 'univariate',
            'ran' => $run,
            'conf' => $conf,
            'confLevels' => self::CONFIDENCE_LEVELS,
            'numeric' => $numeric,
            'factors' => $factors,
            'selected' => $selected,
            'options' => self::OPTIONS,
            'optionsByTest' => self::OPTIONS_BY_TEST,
            'ssTypes' => self::SS_TYPES,
            'models' => GlmDesign::MODELS,
            'postHoc' => GlmCalculator::POSTHOC,
            'adjustments' => GlmCalculator::ADJUSTMENTS,
            'rmMaxSlots' => self::RM_MAX_SLOTS,
            'result' => $result,
            'error' => $error,
        ];
    }

    // ================================================================== Pilihan

    /**
     * Kolom yang bisa jadi faktor: kategorik, atau numerik (non-ID) dengan sedikit nilai unik. Level diurutkan menurut nilainya.
     *
     * @return array<int, array{id: int, name: string, numeric: bool, values: array<int, array{value: string, count: int}>}>
     */
    private function factorColumns(Collection $columns, array $rows): array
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
            if (count($counts) < 2 || count($counts) > self::MAX_LEVELS) {
                continue;
            }
            if ($column->assigned_type === 'numeric' && count($counts) > self::MAX_NUMERIC_UNIQUE) {
                continue;
            }

            $this->sortLevels($counts, $column->assigned_type === 'numeric');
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

    /** @param  array<string|int, mixed>  $levels  kunci = label level */
    private function sortLevels(array &$levels, bool $numeric): void
    {
        uksort($levels, $numeric
            ? fn ($a, $b) => (float) $a <=> (float) $b
            : fn ($a, $b) => strcmp((string) $a, (string) $b));
    }

    private function groupLabel(mixed $cell, object $column): ?string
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
     * Pilihan tiap dialog. Bila form belum pernah dikirim (gl_conf belum ada) dipakai nilai awal;
     * setelah itu kotak yang tidak dicentang memang kosong.
     *
     * @return array{un: array<string, mixed>, mv: array<string, mixed>, rm: array<string, mixed>}
     */
    private function selection(array $query, Collection $numeric, array $factors): array
    {
        $submitted = isset($query['gl_conf']);
        $preferred = $numeric->reject(fn ($c) => ColumnProfiler::looksLikeIdentifierName($c->column_name))->values();
        $pool = $preferred->isNotEmpty() ? $preferred : $numeric;
        $poolIds = $pool->pluck('id')->map(fn ($i) => (int) $i)->all();
        $numIds = $numeric->pluck('id')->map(fn ($i) => (int) $i)->all();
        $factorIds = array_map('intval', array_keys($factors));

        $ids = fn (string $key) => array_values(array_unique(array_map('intval', array_filter((array) ($query[$key] ?? []), 'is_scalar'))));
        $subset = fn (string $key, array $allowed) => array_values(array_filter($ids($key), fn ($i) => in_array($i, $allowed, true)));
        $one = function (string $key, array $allowed, ?int $default) use ($query, $submitted) {
            $given = (int) ($query[$key] ?? 0);

            return in_array($given, $allowed, true) ? $given : ($submitted ? ($allowed[0] ?? null) : $default);
        };
        $keyOf = fn (string $key, array $allowed, string $default) => in_array((string) ($query[$key] ?? ''), $allowed, true) ? (string) $query[$key] : $default;
        $options = function (string $prefix, string $test) use ($query, $submitted) {
            $allowed = self::OPTIONS_BY_TEST[$test];
            if (! $submitted) {
                return array_values(array_intersect(self::DEFAULT_OPTIONS, $allowed));
            }
            $given = array_filter((array) ($query[$prefix.'_opts'] ?? []), 'is_string');

            return array_values(array_filter($allowed, fn ($k) => in_array($k, $given, true)));
        };
        $ssType = function (string $key) use ($query) {
            $t = (int) ($query[$key] ?? 3);

            return array_key_exists($t, self::SS_TYPES) ? $t : 3;
        };

        $selectedBetween = function (string $prefix, string $test, bool $multi) use ($subset, $keyOf, $options, $ssType, $submitted, $poolIds, $numIds, $factorIds, $one) {
            $dep = $multi
                ? ($submitted ? $subset($prefix.'_dep', $numIds) : array_slice($poolIds, 0, 2))
                : array_filter([$one($prefix.'_dep', $numIds, $poolIds[0] ?? null)]);
            $dep = array_values($dep);
            $fix = $submitted ? $subset($prefix.'_fix', $factorIds) : array_slice(array_values(array_diff($factorIds, $dep)), 0, 1);
            $cov = $subset($prefix.'_cov', $numIds);

            return [
                'dep' => $dep,
                'fix' => $fix,
                'cov' => $cov,
                'model' => $keyOf($prefix.'_model', array_keys(GlmDesign::MODELS), 'full'),
                'ss' => $ssType($prefix.'_ss'),
                'opts' => $options($prefix, $test),
                'post' => $keyOf($prefix.'_post', array_keys(GlmCalculator::POSTHOC), 'none'),
                'adj' => $keyOf($prefix.'_adj', array_keys(GlmCalculator::ADJUSTMENTS), 'lsd'),
            ];
        };

        // ---- Repeated Measures: definisi faktor dalam-subjek
        $name = function (string $key, string $default) use ($query) {
            $text = trim(preg_replace('/[^\p{L}\p{N}_ ]/u', '', (string) ($query[$key] ?? '')));
            $text = mb_substr($text, 0, 20);

            return $text === '' ? $default : $text;
        };
        $lv1 = (int) ($query['gl_rm_f1_lv'] ?? 0);
        $lv1 = $lv1 >= 2 && $lv1 <= 12 ? $lv1 : min(3, max(2, count($poolIds)));
        $lv2 = (int) ($query['gl_rm_f2_lv'] ?? 0);
        $lv2 = $lv2 >= 2 && $lv2 <= 6 ? $lv2 : 0;
        $slotCount = $lv1 * max(1, $lv2);

        $slots = array_values(array_filter($ids('gl_rm_slots'), fn ($i) => in_array($i, $numIds, true)));
        if (! $submitted || count($slots) !== $slotCount) {
            // lengkapi/ potong supaya jumlahnya pas: pilihan pengguna dipertahankan, sisanya diisi variabel berikutnya
            $fill = array_values(array_diff($poolIds, $slots));
            $slots = array_slice(array_merge($slots, $fill, array_values(array_diff($numIds, $poolIds))), 0, $slotCount);
        }
        $btw = $subset('gl_rm_btw', $factorIds);
        if (! $submitted) {
            $btw = [];
        }

        $rm = [
            'f1_name' => $name('gl_rm_f1_name', 'faktor1'),
            'f1_lv' => $lv1,
            'f2_name' => $name('gl_rm_f2_name', 'faktor2'),
            'f2_lv' => $lv2,
            'slots' => $slots,
            'btw' => $btw,
            'cov' => $subset('gl_rm_cov', $numIds),
            'model' => $keyOf('gl_rm_model', array_keys(GlmDesign::MODELS), 'full'),
            'opts' => $options('gl_rm', 'repeated'),
            'adj' => $keyOf('gl_rm_adj', array_keys(GlmCalculator::ADJUSTMENTS), 'lsd'),
        ];

        return [
            'un' => $selectedBetween('gl_un', 'univariate', false),
            'mv' => $selectedBetween('gl_mv', 'multivariate', true),
            'rm' => $rm,
        ];
    }

    // ================================================================== Persiapan data

    /**
     * Mengambil kasus yang lengkap (listwise) pada semua variabel dan mengubah faktor menjadi indeks level.
     *
     * @param  array<int, object>  $yCols
     * @param  array<int, object>  $fixCols
     * @param  array<int, object>  $covCols
     * @return array{codes: array<int, array<int, int>>, covs: array<int, array<int, float>>, y: array<int, array<int, float>>, n: int, total: int, levelLabels: array<int, array<int, string>>}
     */
    private function prepare(array $rows, array $yCols, array $fixCols, array $covCols): array
    {
        $labels = [];
        $covs = [];
        $y = [];
        foreach ($rows as $row) {
            $yi = [];
            foreach ($yCols as $c) {
                $v = $this->number($row[$c->position - 1] ?? null);
                if ($v === null) {
                    continue 2;
                }
                $yi[] = $v;
            }
            $ci = [];
            foreach ($covCols as $c) {
                $v = $this->number($row[$c->position - 1] ?? null);
                if ($v === null) {
                    continue 2;
                }
                $ci[] = $v;
            }
            $li = [];
            foreach ($fixCols as $c) {
                $l = $this->groupLabel($row[$c->position - 1] ?? null, $c);
                if ($l === null) {
                    continue 2;
                }
                $li[] = $l;
            }
            $y[] = $yi;
            $covs[] = $ci;
            $labels[] = $li;
        }

        $n = count($y);
        if ($n < 3) {
            throw new GlmInputException('Data lengkap pada variabel yang dipilih terlalu sedikit (n = '.$n.'). Baris yang kosong pada salah satu variabel dikeluarkan.');
        }

        $levelLabels = [];
        $maps = [];
        foreach ($fixCols as $f => $col) {
            $set = [];
            foreach ($labels as $li) {
                $set[$li[$f]] = true;
            }
            $this->sortLevels($set, $col->assigned_type === 'numeric');
            $levelLabels[$f] = array_map('strval', array_keys($set));
            if (count($levelLabels[$f]) < 2) {
                throw new GlmInputException("Faktor \"{$col->column_name}\" hanya memiliki satu kategori pada data yang lengkap, jadi tidak bisa dipakai sebagai faktor.");
            }
            $maps[$f] = array_flip($levelLabels[$f]);
        }

        $codes = [];
        foreach ($labels as $li) {
            $c = [];
            foreach ($li as $f => $label) {
                $c[] = $maps[$f][$label];
            }
            $codes[] = $c;
        }

        return ['codes' => $codes, 'covs' => $covs, 'y' => $y, 'n' => $n, 'total' => count($rows), 'levelLabels' => $levelLabels];
    }

    private function number(mixed $cell): ?float
    {
        return ColumnProfiler::isMissing($cell) ? null : ColumnProfiler::toNumber($cell);
    }

    /** @param  array<int, int>  $ids */
    private function columnsFor(Collection $columns, array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            $c = $columns->firstWhere('id', $id);
            if ($c !== null) {
                $out[] = $c;
            }
        }

        return $out;
    }

    private function alphaText(int $conf): string
    {
        return rtrim(rtrim(number_format(1 - $conf / 100, 2, '.', ''), '0'), '.');
    }

    private function n(?float $v, int $d = 2): string
    {
        return StatisticsCalculator::format($v, $d);
    }

    private function pText(?float $p): string
    {
        if ($p === null) {
            return 'p tidak tersedia';
        }

        return $p < 0.001 ? 'p < 0.001' : 'p = '.number_format($p, 3, '.', '');
    }

    /** @param  array<string, mixed>  $result */
    private function result(string $test, array $tables, string $conclusion, array $notes, array $explanation): array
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

    // ================================================================== Univariate & Multivariate

    /**
     * Analyze > General Linear Model > Univariate / Multivariate.
     *
     * @param  array<string, mixed>  $sel
     */
    private function runBetween(bool $multi, array $rows, Collection $columns, Collection $numeric, array $factors, array $sel, int $conf): array
    {
        $depIds = $sel['dep'];
        $fixIds = $sel['fix'];
        $covIds = $sel['cov'];

        if ($numeric->isEmpty()) {
            throw new GlmInputException('Belum ada variabel numerik untuk dijadikan variabel dependen.');
        }
        if ($multi && count($depIds) < 2) {
            throw new GlmInputException('GLM Multivariate membutuhkan minimal dua variabel numerik pada Dependent Variables.');
        }
        if (! $multi && count($depIds) !== 1) {
            throw new GlmInputException('Pilih satu variabel numerik sebagai Dependent Variable.');
        }
        if ($fixIds === [] && $covIds === []) {
            throw new GlmInputException('Pilih minimal satu faktor (Fixed Factor) atau satu kovariat (Covariate).');
        }
        $all = array_merge($depIds, $fixIds, $covIds);
        if (count($all) !== count(array_unique($all))) {
            throw new GlmInputException('Satu variabel hanya boleh dipakai pada satu peran (dependen, faktor, atau kovariat).');
        }

        $yCols = $this->columnsFor($columns, $depIds);
        $fixCols = $this->columnsFor($columns, $fixIds);
        $covCols = $this->columnsFor($columns, $covIds);
        $P = $this->prepare($rows, $yCols, $fixCols, $covCols);

        $levels = array_map('count', $P['levelLabels']);
        $design = new GlmDesign($levels, count($covCols), $sel['model']);
        if ($design->m > self::MAX_PARAMS) {
            throw new GlmInputException('Model terlalu besar ('.$design->m.' parameter). Kurangi jumlah faktor/kategori atau pilih model "Main effects".');
        }
        if ($P['n'] <= $design->m) {
            throw new GlmInputException('Jumlah data lengkap ('.$P['n'].') harus lebih banyak daripada jumlah parameter model ('.$design->m.').');
        }

        $fit = new GlmFit($design, $P['codes'], $P['covs'], $P['y']);
        if (! $fit->isFullRank()) {
            throw new GlmInputException('Model tidak dapat diestimasi: ada kombinasi kategori faktor yang tidak memiliki data (sel kosong) atau kovariat yang saling bergantung linear. Pilih model "Main effects" atau kurangi faktor.');
        }
        $dfe = $fit->dfe();
        if ($dfe < 1) {
            throw new GlmInputException('Derajat bebas galat 0: tambah data atau sederhanakan model.');
        }

        $type = (int) $sel['ss'];
        $alpha = 1 - $conf / 100;
        $opts = array_flip($sel['opts']);
        $depNames = array_map(fn ($c) => $c->column_name, $yCols);
        $factorNames = array_map(fn ($c) => $c->column_name, $fixCols);
        $covNames = array_map(fn ($c) => $c->column_name, $covCols);
        $labels = $this->termLabels($design, $factorNames, $covNames);
        $E = $fit->errorSscp();
        $K = count($depNames);
        $ctx = [
            'multi' => $multi, 'P' => $P, 'design' => $design, 'fit' => $fit, 'dfe' => $dfe, 'E' => $E, 'type' => $type, 'alpha' => $alpha,
            'conf' => $conf, 'opts' => $opts, 'depNames' => $depNames, 'factorNames' => $factorNames, 'covNames' => $covNames,
            'labels' => $labels, 'levels' => $levels, 'sel' => $sel, 'fixCols' => $fixCols,
        ];

        $tests = [];
        foreach (array_keys($design->terms) as $t) {
            $tests[$t] = $fit->test($t, $type);
        }
        $ctx['tests'] = $tests;

        $tables = [];
        $notes = [];

        // ---- Between-Subjects Factors
        if ($fixCols !== []) {
            $fr = [];
            foreach ($fixCols as $f => $col) {
                foreach ($P['levelLabels'][$f] as $li => $label) {
                    $count = 0;
                    foreach ($P['codes'] as $code) {
                        $count += $code[$f] === $li ? 1 : 0;
                    }
                    $fr[] = [$li === 0 ? $col->column_name : '', $label, $count];
                }
            }
            $tables[] = ['title' => 'Between-Subjects Factors', 'headers' => ['Faktor', 'Level', 'N'], 'rows' => $fr];
        }

        // ---- Descriptive Statistics
        if (isset($opts['desc'])) {
            foreach ($depNames as $k => $name) {
                $tables[] = [
                    'title' => "Descriptive Statistics (Dependent Variable: {$name})",
                    'headers' => array_merge($factorNames === [] ? ['Total'] : $factorNames, ['Mean', 'Std. Deviation', 'N']),
                    'rows' => $this->descriptiveRows($P, $k),
                ];
            }
        }

        // ---- Box's M (Multivariate) dan Levene
        $box = null;
        $levene = [];
        if (isset($opts['homog'])) {
            if ($multi) {
                if ($covCols !== [] || $fixCols === []) {
                    $notes[] = "Box's M tidak ditampilkan: uji ini hanya dihitung bila ada faktor dan tanpa kovariat.";
                } else {
                    $box = $this->calc->boxM($this->cellVectors($P, range(0, $K - 1)));
                    if ($box === null) {
                        $notes[] = "Box's M tidak dapat dihitung: setiap sel harus berisi lebih banyak data daripada jumlah variabel dependen ({$K}) dan matriks kovariansnya tidak boleh singular.";
                    } else {
                        $tables[] = [
                            'title' => "Box's Test of Equality of Covariance Matrices",
                            'headers' => ["Box's M", 'F', 'df1', 'df2', 'Sig.'],
                            'rows' => [[$box['m'], $box['f'], $box['df1'], $box['df2'], $box['p']]],
                            'pcols' => [4],
                        ];
                    }
                }
            }
            if ($fixCols !== []) {
                foreach ($depNames as $k => $name) {
                    $levene[$k] = $this->cmc->levene($this->cellVectors($P, [$k], true));
                }
                $lrows = [];
                foreach ($levene as $k => $lv) {
                    $lrows[] = array_merge($multi ? [$depNames[$k]] : [], $lv === null ? [null, null, null, null] : [$lv['f'], $lv['df1'], $lv['df2'], $lv['p']]);
                }
                $tables[] = [
                    'title' => "Levene's Test of Equality of Error Variances",
                    'headers' => array_merge($multi ? ['Dependent Variable'] : [], ['F', 'df1', 'df2', 'Sig.']),
                    'rows' => $lrows,
                    'pcols' => [$multi ? 4 : 3],
                ];
                $notes[] = $covCols !== []
                    ? 'Uji Levene memakai selisih mutlak nilai dependen terhadap rata-rata tiap sel (berbasis rata-rata), tanpa memperhitungkan kovariat.'
                    : 'Uji Levene (berbasis rata-rata) menguji H0: varians galat variabel dependen sama di semua sel.';
            }
        }

        // ---- Multivariate Tests
        $mv = [];
        if ($multi) {
            $mvRows = [];
            foreach ($design->terms as $t => $term) {
                $stats = $this->calc->multivariate($tests[$t]['h'], $E, $tests[$t]['df'], $dfe);
                if ($stats === null) {
                    throw new GlmInputException('Matriks kovarians galat singular: variabel dependen saling bergantung linear atau terlalu berkorelasi sempurna. Hapus salah satu variabel dependen yang berlebihan.');
                }
                $mv[$t] = $stats;
                foreach ($stats as $s) {
                    $row = [$labels[$t], $s['label'], $s['value'], $s['f'] === INF ? null : $s['f'], $s['df1'], $s['df2'], $s['p']];
                    if (isset($opts['eta'])) {
                        $row[] = $s['eta2'];
                    }
                    if (isset($opts['power'])) {
                        $row[] = $s['noncent'];
                        $row[] = $s['noncent'] !== null && $s['df2'] > 0 ? GlmMath::observedPower($s['df1'], $s['df2'], $s['noncent'], $alpha) : null;
                    }
                    $row[] = ['exact' => 'Exact', 'approx' => 'Approximate', 'bound' => 'Upper bound'][$s['kind']];
                    $mvRows[] = $row;
                }
            }
            $tables[] = [
                'title' => 'Multivariate Tests',
                'headers' => array_merge(
                    ['Effect', 'Test', 'Value', 'F', 'Hypothesis df', 'Error df', 'Sig.'],
                    isset($opts['eta']) ? ['Partial Eta Squared'] : [],
                    isset($opts['power']) ? ['Noncent. Parameter', 'Observed Power'] : [],
                    ['Jenis F'],
                ),
                'rows' => $mvRows,
                'pcols' => [6],
            ];
        }

        // ---- Residual SSCP + Bartlett (Multivariate)
        $bartlett = null;
        if ($multi && isset($opts['sscp'])) {
            $cov = [];
            $cor = [];
            foreach ($E as $i => $row) {
                foreach ($row as $j => $x) {
                    $cov[$i][$j] = $x / $dfe;
                    $cor[$i][$j] = ($E[$i][$i] > 0 && $E[$j][$j] > 0) ? $x / sqrt($E[$i][$i] * $E[$j][$j]) : null;
                }
            }
            $srows = [];
            foreach (['Sum-of-Squares and Cross-Products' => $E, 'Covariance' => $cov, 'Correlation' => $cor] as $label => $m) {
                foreach ($depNames as $i => $name) {
                    $srows[] = array_merge([$i === 0 ? $label : '', $name], array_map(fn ($v) => $v, $m[$i]));
                }
            }
            $tables[] = ['title' => 'Residual SSCP Matrix', 'headers' => array_merge(['', ''], $depNames), 'rows' => $srows];

            $bartlett = $this->calc->bartlett($E, $dfe);
            if ($bartlett !== null) {
                $tables[] = [
                    'title' => "Bartlett's Test of Sphericity",
                    'headers' => ['Likelihood Ratio', 'Approx. Chi-Square', 'df', 'Sig.'],
                    'rows' => [[$bartlett['w'], $bartlett['chi'], $bartlett['df'], $bartlett['p']]],
                    'pcols' => [3],
                ];
            }
        }

        // ---- Tests of Between-Subjects Effects
        $infos = $this->betweenEffects($ctx, $tables);

        // ---- Parameter Estimates
        if (isset($opts['param'])) {
            $this->parameterTables($ctx, $tables, $infos);
        }

        // ---- Estimated Marginal Means + Compare main effects
        if (isset($opts['emm']) || isset($opts['cmp'])) {
            $this->marginalMeanTables($ctx, $tables, $infos, $notes);
        }

        // ---- Post hoc
        $this->postHocTables($ctx, $tables, $infos, $notes);

        // ---- Catatan + kesimpulan
        $typeName = self::SS_TYPES[$type];
        $notes = array_merge([
            "Jumlah kuadrat {$typeName}; model: ".mb_strtolower(GlmDesign::MODELS[$sel['model']]).'; Intercept selalu disertakan. n = '.number_format($P['n']).' dari '.number_format($P['total']).' baris (baris yang kosong pada variabel analisis dikeluarkan).',
            $type === 3
                ? 'Type III: tiap efek diuji setelah disesuaikan terhadap semua efek lain (hipotesis rata-rata sel tak-berbobot), sehingga hasilnya tidak bergantung pada urutan efek dan cocok untuk data tak seimbang.'
                : ($type === 2 ? 'Type II: tiap efek disesuaikan terhadap semua efek yang tidak memuatnya. Baris Intercept dihitung sebagai suku pertama (berurutan).' : 'Type I (berurutan): tiap efek hanya disesuaikan terhadap efek sebelumnya, jadi urutan efek memengaruhi hasil (kovariat, faktor, lalu interaksi). Baris Intercept dihitung sebagai suku pertama.'),
            "Partial Eta Squared = SS efek ÷ (SS efek + SS galat). Observed Power memakai distribusi F non-sentral (λ = df × F) pada α = {$this->alphaText($conf)}.",
        ], $notes);
        if ($covCols !== []) {
            $means = [];
            foreach ($covNames as $c => $name) {
                $means[] = $name.' = '.$this->n($fit->covMeans[$c], 3);
            }
            $notes[] = 'Kovariat dievaluasi pada nilai rata-ratanya: '.implode('; ', $means).'. Baris Intercept dan parameter Intercept dievaluasi pada kovariat = 0, seperti SPSS.';
        }

        [$conclusion, $explanation] = $multi
            ? $this->multivariateNarrative($ctx, $mv, $infos, $levene, $box, $bartlett)
            : $this->univariateNarrative($ctx, $infos[0], $levene[0] ?? null);

        return $this->result($multi ? 'multivariate' : 'univariate', $tables, $conclusion, $notes, $explanation);
    }

    /** @return array<int, string> */
    private function termLabels(GlmDesign $design, array $factorNames, array $covNames): array
    {
        $labels = [];
        foreach ($design->terms as $t => $term) {
            $labels[$t] = match ($term['kind']) {
                'intercept' => 'Intercept',
                'cov' => $covNames[$term['cov']],
                default => implode(' * ', array_map(fn ($f) => $factorNames[$f], $term['factors'])),
            };
        }

        return $labels;
    }

    /**
     * Statistik deskriptif bertingkat seperti tabel SPSS: tiap kombinasi sel, subtotal tiap tingkat, dan Total.
     *
     * @return array<int, array<int, mixed>>
     */
    private function descriptiveRows(array $P, int $k): array
    {
        $F = count($P['levelLabels']);
        $rows = [];
        $stat = function (array $idx) use ($P, $k): array {
            $v = array_map(fn ($i) => $P['y'][$i][$k], $idx);
            $d = $this->cmc->describe($v);

            return [$d['mean'], $d['sd'], $d['n']];
        };
        $walk = function (int $depth, array $idx, array $prefix) use (&$walk, &$rows, $F, $P, $stat): void {
            if ($depth === $F) {
                $rows[] = array_merge($prefix, $stat($idx));

                return;
            }
            foreach ($P['levelLabels'][$depth] as $li => $label) {
                $sub = array_values(array_filter($idx, fn ($i) => $P['codes'][$i][$depth] === $li));
                if ($sub !== []) {
                    $walk($depth + 1, $sub, array_merge($prefix, [$label]));
                }
            }
            $pad = array_merge($prefix, ['Total'], array_fill(0, $F - $depth - 1, ''));
            $rows[] = array_merge($pad, $stat($idx));
        };
        $walk(0, array_keys($P['y']), []);

        return $F === 0 ? [array_merge(['Total'], $stat(array_keys($P['y'])))] : $rows;
    }

    /**
     * Nilai tiap sel (kombinasi level semua faktor).
     * $flat = true: daftar nilai satu variabel per sel (untuk Levene); false: daftar vektor variabel (untuk Box's M).
     *
     * @param  array<int, int>  $ks  indeks variabel dependen
     * @return array<int, array<int, mixed>>
     */
    private function cellVectors(array $P, array $ks, bool $flat = false): array
    {
        $cells = [];
        foreach ($P['codes'] as $i => $code) {
            $key = implode(',', $code);
            $cells[$key][] = $flat ? $P['y'][$i][$ks[0]] : array_map(fn ($k) => $P['y'][$i][$k], $ks);
        }

        return array_values($cells);
    }

    /**
     * Tests of Between-Subjects Effects (satu tabel; blok per variabel dependen) + ringkasan R².
     *
     * @return array<int, array<string, mixed>>  info per variabel dependen (untuk penjelasan)
     */
    private function betweenEffects(array $ctx, array &$tables): array
    {
        /** @var GlmFit $fit */
        $fit = $ctx['fit'];
        $design = $ctx['design'];
        $opts = $ctx['opts'];
        $multi = $ctx['multi'];
        $dfe = $ctx['dfe'];
        $E = $ctx['E'];
        $alpha = $ctx['alpha'];
        $n = $ctx['P']['n'];
        $model = $fit->modelTest();
        $uncorr = $fit->uncorrectedTotal();
        $corr = $fit->correctedTotal();

        $rows = [];
        $r2rows = [];
        $infos = [];
        foreach ($ctx['depNames'] as $k => $dep) {
            $sse = $E[$k][$k];
            $mse = $sse / $dfe;
            $cells = function (string $label, float $ss, int $df) use ($mse, $sse, $dfe, $opts, $alpha): array {
                $ms = $ss / $df;
                $f = $mse > 0 ? $ms / $mse : null;
                $p = $f !== null ? CompareMeansCalculator::fUpperP($f, $df, $dfe) : null;
                $eta = ($ss + $sse) > 0 ? $ss / ($ss + $sse) : null;
                $noncent = $f !== null ? $df * $f : null;
                $power = $noncent !== null ? GlmMath::observedPower($df, $dfe, $noncent, $alpha) : null;
                $line = [$label, $ss, $df, $ms, $f, $p];
                if (isset($opts['eta'])) {
                    $line[] = $eta;
                }
                if (isset($opts['power'])) {
                    $line[] = $noncent;
                    $line[] = $power;
                }

                return ['line' => $line, 'ss' => $ss, 'df' => $df, 'ms' => $ms, 'f' => $f, 'p' => $p, 'eta2' => $eta, 'power' => $power];
            };
            $pad = fn (array $line) => array_merge($line, array_fill(0, (isset($opts['eta']) ? 1 : 0) + (isset($opts['power']) ? 2 : 0), null));

            $block = [];
            $mrow = $cells('Corrected Model', $model['h'][$k][$k], $model['df']);
            $block[] = $mrow['line'];
            $info = [
                'dep' => $dep, 'n' => $n, 'type' => $ctx['type'], 'model' => $ctx['sel']['model'], 'factors' => $ctx['factorNames'], 'covs' => $ctx['covNames'],
                'modelRow' => $mrow, 'terms' => [], 'intercept' => null, 'sse' => $sse, 'mse' => $mse, 'dfe' => $dfe,
                'rmse' => sqrt($mse), 'power' => isset($opts['power']), 'effect' => isset($opts['eta']),
            ];
            foreach ($design->terms as $t => $term) {
                $c = $cells($ctx['labels'][$t], $ctx['tests'][$t]['h'][$k][$k], $ctx['tests'][$t]['df']);
                $block[] = $c['line'];
                $entry = $c + ['label' => $ctx['labels'][$t], 'kind' => $term['kind'], 'nFactors' => count($term['factors'])];
                if ($t === 0) {
                    $info['intercept'] = $entry;
                } else {
                    $info['terms'][] = $entry;
                }
            }
            $block[] = $pad(['Error', $sse, $dfe, $mse, null, null]);
            $block[] = $pad(['Total', $uncorr[$k][$k], $n, null, null, null]);
            $block[] = $pad(['Corrected Total', $corr[$k][$k], $n - 1, null, null, null]);

            foreach ($block as $i => $line) {
                $rows[] = $multi ? array_merge([$i === 0 ? $dep : ''], $line) : $line;
            }

            $r2 = $corr[$k][$k] > 0 ? $model['h'][$k][$k] / $corr[$k][$k] : null;
            $adj = $r2 !== null ? 1 - (1 - $r2) * ($n - 1) / $dfe : null;
            $info['r2'] = $r2;
            $info['adjR2'] = $adj;
            $r2rows[] = array_merge($multi ? [$dep] : [], [$r2, $adj, sqrt($mse)]);
            $infos[$k] = $info;
        }

        $typeName = self::SS_TYPES[$ctx['type']];
        $tables[] = [
            'title' => 'Tests of Between-Subjects Effects'.($multi ? '' : " (Dependent Variable: {$ctx['depNames'][0]})"),
            'headers' => array_merge(
                $multi ? ['Dependent Variable'] : [],
                ['Source', "{$typeName} Sum of Squares", 'df', 'Mean Square', 'F', 'Sig.'],
                isset($opts['eta']) ? ['Partial Eta Squared'] : [],
                isset($opts['power']) ? ['Noncent. Parameter', 'Observed Power'] : [],
            ),
            'rows' => $rows,
            'pcols' => [$multi ? 6 : 5],
        ];
        $tables[] = [
            'title' => 'Model Summary (R Squared)',
            'headers' => array_merge($multi ? ['Dependent Variable'] : [], ['R Squared', 'Adjusted R Squared', 'Std. Error of the Estimate']),
            'rows' => $r2rows,
        ];

        return $infos;
    }

    /** Parameter Estimates (pengkodean reference cell: level terakhir = pembanding, seperti SPSS). */
    private function parameterTables(array $ctx, array &$tables, array &$infos): void
    {
        $design = $ctx['design'];
        $P = $ctx['P'];
        $dfe = $ctx['dfe'];
        $fd = new GlmFit($design, $P['codes'], $P['covs'], $P['y'], false);
        $b = $fd->coefficients();
        $vinv = $fd->inverseXtX();
        [$b0, $v0] = $fd->estimate($fd->interceptContrast());

        // Daftar parameter: [nama, indeks kolom | null untuk parameter redundan]
        $params = [['Intercept', 0]];
        foreach ($design->terms as $t => $term) {
            if ($term['kind'] === 'cov') {
                $params[] = [$ctx['covNames'][$term['cov']], $term['cols'][0]];
            } elseif ($term['kind'] === 'factor') {
                $counter = 0;
                foreach (GlmDesign::cartesian(array_map(fn ($f) => $ctx['levels'][$f], $term['factors'])) as $combo) {
                    $isRef = false;
                    $parts = [];
                    foreach ($term['factors'] as $i => $f) {
                        $isRef = $isRef || $combo[$i] === $ctx['levels'][$f] - 1;
                        $parts[] = '['.$ctx['factorNames'][$f].'='.$P['levelLabels'][$f][$combo[$i]].']';
                    }
                    $params[] = [implode(' * ', $parts), $isRef ? null : $term['cols'][$counter++]];
                }
            }
        }

        $tCrit = CompareMeansCalculator::tCritical($ctx['alpha'], $dfe);
        $conf = $ctx['conf'];
        $multi = $ctx['multi'];
        $rows = [];
        foreach ($ctx['depNames'] as $k => $dep) {
            $mse = $ctx['E'][$k][$k] / $dfe;
            $first = true;
            foreach ($params as [$name, $col]) {
                $lead = $multi ? [$first ? $dep : ''] : [];
                $first = false;
                if ($col === null) {
                    $rows[] = array_merge($lead, [$name, 0.0, null, null, null, null, null, null]);

                    continue;
                }
                $est = $col === 0 ? $b0[$k] : $b[$col][$k];
                $se = sqrt($mse * ($col === 0 ? $v0 : $vinv[$col][$col]));
                $t = $se > 0 ? $est / $se : null;
                $rows[] = array_merge($lead, [
                    $name, $est, $se, $t,
                    $t !== null ? CompareMeansCalculator::tTwoTailedP($t, $dfe) : null,
                    $est - $tCrit * $se, $est + $tCrit * $se,
                    $t !== null ? $t * $t / ($t * $t + $dfe) : null,
                ]);
                if ($col !== 0 && $t !== null) {
                    $infos[$k]['params'][$name] = ['b' => $est, 'p' => CompareMeansCalculator::tTwoTailedP($t, $dfe)];
                }
            }
        }
        $tables[] = [
            'title' => 'Parameter Estimates'.($multi ? '' : " (Dependent Variable: {$ctx['depNames'][0]})"),
            'headers' => array_merge($multi ? ['Dependent Variable'] : [], ['Parameter', 'B', 'Std. Error', 't', 'Sig.', "{$conf}% CI Lower", "{$conf}% CI Upper", 'Partial Eta Squared']),
            'rows' => $rows,
            'pcols' => [$multi ? 5 : 4],
        ];
    }

    /** Kontras L (baris desain) untuk rata-rata marginal: rata-rata tak-berbobot sel, kovariat pada rata-ratanya. */
    private function emmContrast(GlmDesign $d, array $levels, array $subset, array $combo): array
    {
        $F = count($levels);
        $others = array_values(array_diff($F === 0 ? [] : range(0, $F - 1), $subset));
        $combos = GlmDesign::cartesian(array_map(fn ($f) => $levels[$f], $others));
        $sum = array_fill(0, $d->m, 0.0);
        foreach ($combos as $oc) {
            $codes = array_fill(0, $F, 0);
            foreach ($subset as $i => $f) {
                $codes[$f] = $combo[$i];
            }
            foreach ($others as $i => $f) {
                $codes[$f] = $oc[$i];
            }
            foreach ($d->row($codes, array_fill(0, $d->nCov, 0.0), true) as $j => $v) {
                $sum[$j] += $v;
            }
        }

        return array_map(fn ($v) => $v / count($combos), $sum);
    }

    /** Estimated Marginal Means (Grand Mean + tiap suku faktor) dan Pairwise Comparisons untuk efek utama. */
    private function marginalMeanTables(array $ctx, array &$tables, array &$infos, array &$notes): void
    {
        /** @var GlmFit $fit */
        $fit = $ctx['fit'];
        $design = $ctx['design'];
        $P = $ctx['P'];
        $dfe = $ctx['dfe'];
        $alpha = $ctx['alpha'];
        $conf = $ctx['conf'];
        $tCrit = CompareMeansCalculator::tCritical($alpha, $dfe);
        $wantEmm = isset($ctx['opts']['emm']);
        $wantCmp = isset($ctx['opts']['cmp']);
        $adjust = $ctx['sel']['adj'];

        foreach ($ctx['depNames'] as $k => $dep) {
            $mse = $ctx['E'][$k][$k] / $dfe;
            $targets = [['Grand Mean', [], 'grand']];
            foreach ($design->terms as $t => $term) {
                if ($term['kind'] === 'factor') {
                    $targets[] = [$ctx['labels'][$t], $term['factors'], 'term'];
                }
            }

            foreach ($targets as [$label, $subset, $kind]) {
                $combos = GlmDesign::cartesian(array_map(fn ($f) => $ctx['levels'][$f], $subset));
                $means = [];
                $contrasts = [];
                $rowsE = [];
                foreach ($combos as $combo) {
                    $l = $this->emmContrast($design, $ctx['levels'], $subset, $combo);
                    [$est, $v] = $fit->estimate($l);
                    $se = sqrt($mse * $v);
                    $means[] = $est[$k];
                    $contrasts[] = $l;
                    $names = [];
                    foreach ($subset as $i => $f) {
                        $names[] = $P['levelLabels'][$f][$combo[$i]];
                    }
                    $rowsE[] = array_merge($kind === 'grand' ? [] : $names, [$est[$k], $se, $est[$k] - $tCrit * $se, $est[$k] + $tCrit * $se]);
                }
                if ($wantEmm) {
                    $tables[] = [
                        'title' => ($kind === 'grand' ? 'Grand Mean' : "Estimated Marginal Means: {$label}")." (Dependent Variable: {$dep})",
                        'headers' => array_merge($kind === 'grand' ? [] : array_map(fn ($f) => $ctx['factorNames'][$f], $subset), ['Mean', 'Std. Error', "{$conf}% CI Lower", "{$conf}% CI Upper"]),
                        'rows' => $rowsE,
                    ];
                }
                if ($kind === 'term') {
                    $infos[$k]['marginal'][$label] = array_map(fn ($c, $m) => ['label' => implode(' / ', array_map(fn ($i, $f) => $P['levelLabels'][$f][$c[$i]], array_keys($subset), $subset)), 'mean' => $m], $combos, $means);
                }

                if ($wantCmp && $kind === 'term' && count($subset) === 1) {
                    $f = $subset[0];
                    $count = count($means);
                    $diffSe = [];
                    for ($i = 0; $i < $count; $i++) {
                        for ($j = $i + 1; $j < $count; $j++) {
                            $diffL = array_map(fn ($a, $b) => $a - $b, $contrasts[$i], $contrasts[$j]);
                            [, $vd] = $fit->estimate($diffL);
                            $diffSe[$i][$j] = sqrt($mse * $vd);
                        }
                    }
                    $pairs = $this->calc->pairwise($means, $diffSe, $P['levelLabels'][$f], $dfe, $adjust, $alpha);
                    $name = $ctx['factorNames'][$f];
                    $tables[] = [
                        'title' => "Pairwise Comparisons: {$name} (Dependent Variable: {$dep})",
                        'headers' => ["(I) {$name}", "(J) {$name}", 'Mean Difference (I−J)', 'Std. Error', 'Sig.', "{$conf}% CI Lower", "{$conf}% CI Upper"],
                        'rows' => array_map(fn ($p) => [$p['i'], $p['j'], $p['diff'], $p['se'], $p['p'], $p['ci'][0], $p['ci'][1]], $pairs),
                        'pcols' => [4],
                    ];
                    $infos[$k]['pairwise'][$name] = ['method' => GlmCalculator::ADJUSTMENTS[$adjust], 'pairs' => $pairs];
                }
            }
        }

        if ($wantEmm || $wantCmp) {
            $notes[] = 'Estimated Marginal Means adalah rata-rata prediksi model: tiap sel diberi bobot sama (tidak dipengaruhi jumlah data per sel), kovariat berada pada rata-ratanya. Galat baku = √(MSE × L(XᵀX)⁻¹Lᵀ).';
        }
        if ($wantCmp) {
            $notes[] = 'Pairwise Comparisons ('.GlmCalculator::ADJUSTMENTS[$adjust].'): hanya pasangan I < J yang ditampilkan; pasangan sebaliknya hanya berbeda tanda. Sig. dan interval kepercayaan sudah disesuaikan dengan jumlah pasangan.';
        }
    }

    /** Post hoc (Multiple Comparisons) untuk faktor dengan 3 level atau lebih; tidak tersedia bila ada kovariat (seperti SPSS). */
    private function postHocTables(array $ctx, array &$tables, array &$infos, array &$notes): void
    {
        $method = $ctx['sel']['post'];
        if ($method === 'none') {
            return;
        }
        if ($ctx['covNames'] !== []) {
            $notes[] = 'Post hoc tidak dijalankan karena model memiliki kovariat (SPSS juga tidak menyediakannya). Gunakan Compare main effects pada Options.';

            return;
        }
        $P = $ctx['P'];
        $dfe = $ctx['dfe'];
        $conf = $ctx['conf'];
        $label = GlmCalculator::POSTHOC[$method];
        $skipped = [];
        $shown = false;

        foreach ($ctx['depNames'] as $k => $dep) {
            $mse = $ctx['E'][$k][$k] / $dfe;
            foreach ($ctx['factorNames'] as $f => $name) {
                $count = count($P['levelLabels'][$f]);
                if ($count < 3) {
                    $skipped[$name] = true;

                    continue;
                }
                $sum = array_fill(0, $count, 0.0);
                $cnt = array_fill(0, $count, 0);
                foreach ($P['codes'] as $i => $code) {
                    $sum[$code[$f]] += $P['y'][$i][$k];
                    $cnt[$code[$f]]++;
                }
                $groups = [];
                foreach ($P['levelLabels'][$f] as $li => $lab) {
                    if ($cnt[$li] > 0) {
                        $groups[] = ['label' => $lab, 'mean' => $sum[$li] / $cnt[$li], 'n' => $cnt[$li]];
                    }
                }
                $pairs = $this->calc->postHoc($groups, $mse, $dfe, $method, $ctx['alpha']);
                $tables[] = [
                    'title' => "Multiple Comparisons ({$label}) — {$dep} menurut {$name}",
                    'headers' => ["(I) {$name}", "(J) {$name}", 'Mean Difference (I−J)', 'Std. Error', 'Sig.', "{$conf}% CI Lower", "{$conf}% CI Upper"],
                    'rows' => array_map(fn ($p) => [$p['i'], $p['j'], $p['diff'], $p['se'], $p['p'], $p['ci'][0], $p['ci'][1]], $pairs),
                    'pcols' => [4],
                ];
                $infos[$k]['posthoc'][$name] = ['method' => $label, 'pairs' => $pairs];
                $shown = true;
            }
        }
        if ($shown) {
            $notes[] = "Post hoc {$label} memakai rata-rata amatan tiap level (digabung lintas faktor lain) dan MSE model (df = {$dfe}); galat baku = √(MSE × (1/nᵢ + 1/nⱼ)). Untuk Tukey dengan jumlah data berbeda dipakai Tukey–Kramer.";
        }
        if ($skipped !== []) {
            $notes[] = 'Post hoc tidak dijalankan untuk faktor dengan kurang dari 3 level: '.implode(', ', array_keys($skipped)).'.';
        }
    }

    // ================================================================== Kesimpulan & penjelasan (Univariate / Multivariate)

    /** Jumlah data per sel (kombinasi level semua faktor) yang berisi data. */
    private function cellSizes(array $P): array
    {
        $counts = [];
        foreach ($P['codes'] as $code) {
            $key = implode(',', $code);
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }
        $counts = $counts === [] ? [0] : array_values($counts);

        return ['min' => min($counts), 'max' => max($counts), 'count' => count($counts), 'balanced' => min($counts) === max($counts)];
    }

    /** Rata-rata amatan variabel $k pada tiap level tiap faktor. */
    private function observedMeans(array $ctx, int $k): array
    {
        $P = $ctx['P'];
        $out = [];
        foreach ($ctx['factorNames'] as $f => $name) {
            $sum = [];
            $cnt = [];
            foreach ($P['codes'] as $i => $code) {
                $sum[$code[$f]] = ($sum[$code[$f]] ?? 0.0) + $P['y'][$i][$k];
                $cnt[$code[$f]] = ($cnt[$code[$f]] ?? 0) + 1;
            }
            foreach ($P['levelLabels'][$f] as $li => $label) {
                if (($cnt[$li] ?? 0) > 0) {
                    $out[$name][] = ['label' => $label, 'mean' => $sum[$li] / $cnt[$li], 'n' => $cnt[$li]];
                }
            }
        }

        return $out;
    }

    /** @return array{0: string, 1: array<int, array<string, mixed>>} */
    private function univariateNarrative(array $ctx, array $info, ?array $levene): array
    {
        $conf = $ctx['conf'];
        $alpha = $ctx['alpha'];
        $info['levene'] = $levene;
        $info['homogAsked'] = isset($ctx['opts']['homog']) && $ctx['factorNames'] !== [];
        $info['cells'] = $this->cellSizes($ctx['P']);
        $info['observed'] = $this->observedMeans($ctx, 0);
        $info['conf'] = $conf;

        $m = $info['modelRow'];
        $sig = [];
        foreach ($info['terms'] as $t) {
            if ($t['p'] !== null && $t['p'] < $alpha) {
                $sig[] = $t['label'].' (F = '.$this->n($t['f'], 3).', '.$this->pText($t['p']).($t['eta2'] !== null ? ', η²p = '.$this->n($t['eta2'], 3) : '').')';
            }
        }
        $text = "Pada tingkat kepercayaan {$conf}% (α = {$this->alphaText($conf)}), model untuk {$info['dep']} "
            .($m['p'] !== null && $m['p'] < $alpha ? 'signifikan' : 'tidak signifikan')
            .' (F = '.$this->n($m['f'], 3).', '.$this->pText($m['p']).', R² = '.$this->n($info['r2'], 3).'). '
            .($sig === [] ? 'Tidak ada efek yang signifikan.' : 'Efek yang signifikan: '.implode('; ', $sig).'.');

        return [$text, $this->explain->univariate($info, $conf)];
    }

    /** @return array{0: string, 1: array<int, array<string, mixed>>} */
    private function multivariateNarrative(array $ctx, array $mv, array $infos, array $levene, ?array $box, ?array $bartlett): array
    {
        $conf = $ctx['conf'];
        $alpha = $ctx['alpha'];
        $terms = [];
        foreach ($ctx['design']->terms as $t => $term) {
            $terms[] = [
                'label' => $ctx['labels'][$t], 'kind' => $term['kind'], 'nFactors' => count($term['factors']), 'df' => $ctx['tests'][$t]['df'],
                'tests' => $mv[$t], 'intercept' => $t === 0,
            ];
        }
        foreach ($infos as $k => $i) {
            $infos[$k]['observed'] = $this->observedMeans($ctx, $k);
        }
        $m = [
            'deps' => $ctx['depNames'], 'n' => $ctx['P']['n'], 'dfe' => $ctx['dfe'], 'terms' => $terms, 'perDv' => array_values($infos),
            'box' => $box, 'levene' => $levene, 'bartlett' => $bartlett, 'homogAsked' => isset($ctx['opts']['homog']),
            'factors' => $ctx['factorNames'], 'covs' => $ctx['covNames'], 'type' => $ctx['type'], 'conf' => $conf,
            'cells' => $this->cellSizes($ctx['P']),
        ];

        $sig = [];
        $non = [];
        foreach ($terms as $t) {
            if ($t['intercept']) {
                continue;
            }
            $w = $t['tests'][1];
            $label = $t['label'].' (Wilks\' Λ = '.$this->n($w['value'], 3).', F = '.$this->n($w['f'], 3).', '.$this->pText($w['p']).')';
            if ($w['p'] !== null && $w['p'] < $alpha) {
                $sig[] = $label;
            } else {
                $non[] = $t['label'];
            }
        }
        $text = "Pada tingkat kepercayaan {$conf}% (α = {$this->alphaText($conf)}), berdasarkan Wilks' Lambda, efek yang berpengaruh signifikan terhadap gabungan ".implode(', ', $ctx['depNames']).': '
            .($sig === [] ? 'tidak ada.' : implode('; ', $sig).'.')
            .($non !== [] && $sig !== [] ? ' Tidak signifikan: '.implode(', ', $non).'.' : '');

        return [$text, $this->explain->multivariate($m, $conf)];
    }

    // ================================================================== Repeated Measures

    /**
     * Analyze > General Linear Model > Repeated Measures (Define Factor(s)).
     *
     * Model: Y (n × K variabel ukur berulang) diregresikan pada desain antar-subjek. Tiap efek dalam-subjek diuji dengan
     * transformasi ortonormal M (kontras polinomial untuk faktor yang diuji, rata-rata untuk faktor lain):
     *   SSCP hipotesis = M H Mᵀ, SSCP galat = M E Mᵀ; uji multivariat memakai kedua matriks ini, uji univariat memakai
     *   SS = tr(M H Mᵀ), df = r × df hipotesis (r = jumlah baris M), dengan koreksi epsilon untuk sphericity.
     *
     * @param  array<string, mixed>  $sel
     */
    private function runRepeated(array $rows, Collection $columns, Collection $numeric, array $factors, array $sel, int $conf): array
    {
        $wf = [['name' => $sel['f1_name'], 'levels' => $sel['f1_lv']]];
        if ($sel['f2_lv'] >= 2) {
            $wf[] = ['name' => $sel['f2_name'], 'levels' => $sel['f2_lv']];
        }
        if (count($wf) === 2 && mb_strtolower($wf[0]['name']) === mb_strtolower($wf[1]['name'])) {
            throw new GlmInputException('Nama kedua faktor dalam-subjek (Within-Subject Factor Name) harus berbeda.');
        }
        $wLevels = array_column($wf, 'levels');
        $slotsAll = GlmDesign::cartesian($wLevels);
        $K = count($slotsAll);
        if ($K > self::RM_MAX_SLOTS) {
            throw new GlmInputException("Kombinasi level faktor dalam-subjek menghasilkan {$K} variabel; maksimal ".self::RM_MAX_SLOTS.'.');
        }
        if ($numeric->count() < $K) {
            throw new GlmInputException("Desain ini membutuhkan {$K} variabel numerik (satu untuk tiap kombinasi level), sedangkan dataset hanya punya {$numeric->count()}.");
        }
        $slotIds = $sel['slots'];
        if (count($slotIds) !== $K || count(array_unique($slotIds)) !== $K) {
            throw new GlmInputException("Pilih {$K} variabel numerik yang berbeda pada Within-Subjects Variables (satu untuk tiap kombinasi level).");
        }
        $all = array_merge($slotIds, $sel['btw'], $sel['cov']);
        if (count($all) !== count(array_unique($all))) {
            throw new GlmInputException('Satu variabel hanya boleh dipakai pada satu peran (variabel dalam-subjek, faktor antar-subjek, atau kovariat).');
        }

        $yCols = $this->columnsFor($columns, $slotIds);
        $fixCols = $this->columnsFor($columns, $sel['btw']);
        $covCols = $this->columnsFor($columns, $sel['cov']);
        $P = $this->prepare($rows, $yCols, $fixCols, $covCols);

        $bLevels = array_map('count', $P['levelLabels']);
        $design = new GlmDesign($bLevels, count($covCols), $sel['model']);
        if ($design->m > self::MAX_PARAMS || $P['n'] <= $design->m) {
            throw new GlmInputException($design->m > self::MAX_PARAMS
                ? 'Model antar-subjek terlalu besar ('.$design->m.' parameter).'
                : 'Jumlah subjek lengkap ('.$P['n'].') harus lebih banyak daripada jumlah parameter antar-subjek ('.$design->m.').');
        }
        $fit = new GlmFit($design, $P['codes'], $P['covs'], $P['y']);
        if (! $fit->isFullRank()) {
            throw new GlmInputException('Model antar-subjek tidak dapat diestimasi: ada kombinasi kategori tanpa data (sel kosong) atau kovariat yang saling bergantung linear.');
        }
        $dfe = $fit->dfe();
        if ($dfe < 1) {
            throw new GlmInputException('Derajat bebas galat antar-subjek 0: tambah subjek atau sederhanakan model.');
        }

        $alpha = 1 - $conf / 100;
        $opts = array_flip($sel['opts']);
        $E = $fit->errorSscp();
        $rank = $fit->rank();
        $bNames = array_map(fn ($c) => $c->column_name, $fixCols);
        $covNames = array_map(fn ($c) => $c->column_name, $covCols);
        $varNames = array_map(fn ($c) => $c->column_name, $yCols);
        $wNames = array_column($wf, 'name');
        $labels = $this->termLabels($design, $bNames, $covNames);
        $tests = [];
        foreach (array_keys($design->terms) as $t) {
            $tests[$t] = $fit->test($t, 3);
        }

        $slotLabel = fn (array $idx) => implode(', ', array_map(fn ($f, $i) => $wNames[$f].'='.($i + 1), array_keys($idx), $idx));
        $tables = [];
        $notes = [];

        // ---- Within-Subjects Factors
        $tables[] = [
            'title' => 'Within-Subjects Factors',
            'headers' => array_merge($wNames, ['Dependent Variable']),
            'rows' => array_map(fn ($idx, $s) => array_merge(array_map(fn ($i) => $i + 1, $idx), [$varNames[$s]]), $slotsAll, array_keys($slotsAll)),
        ];

        // ---- Between-Subjects Factors
        if ($fixCols !== []) {
            $fr = [];
            foreach ($fixCols as $f => $col) {
                foreach ($P['levelLabels'][$f] as $li => $label) {
                    $fr[] = [$li === 0 ? $col->column_name : '', $label, count(array_filter($P['codes'], fn ($c) => $c[$f] === $li))];
                }
            }
            $tables[] = ['title' => 'Between-Subjects Factors', 'headers' => ['Faktor', 'Level', 'N'], 'rows' => $fr];
        }

        // ---- Descriptive Statistics
        if (isset($opts['desc'])) {
            $dr = [];
            foreach ($slotsAll as $s => $idx) {
                foreach ($this->descriptiveRows($P, $s) as $line) {
                    $dr[] = $fixCols === []
                        ? [$varNames[$s].' ('.$slotLabel($idx).')', $line[1], $line[2], $line[3]]
                        : array_merge([$varNames[$s].' ('.$slotLabel($idx).')'], $line);
                }
            }
            $tables[] = [
                'title' => 'Descriptive Statistics',
                'headers' => array_merge(['Variabel'], $fixCols === [] ? [] : $bNames, ['Mean', 'Std. Deviation', 'N']),
                'rows' => $dr,
            ];
        }

        // ---- Box's M dan Levene
        $box = null;
        $levene = [];
        if (isset($opts['homog']) && $fixCols !== []) {
            if ($covCols === []) {
                $box = $this->calc->boxM($this->cellVectors($P, range(0, $K - 1)));
                if ($box === null) {
                    $notes[] = "Box's M tidak dapat dihitung: setiap sel antar-subjek harus berisi lebih banyak subjek daripada jumlah variabel ukur ({$K}).";
                } else {
                    $tables[] = [
                        'title' => "Box's Test of Equality of Covariance Matrices",
                        'headers' => ["Box's M", 'F', 'df1', 'df2', 'Sig.'],
                        'rows' => [[$box['m'], $box['f'], $box['df1'], $box['df2'], $box['p']]],
                        'pcols' => [4],
                    ];
                }
            } else {
                $notes[] = "Box's M tidak ditampilkan karena model memiliki kovariat.";
            }
            $lr = [];
            foreach ($slotsAll as $s => $idx) {
                $lv = $this->cmc->levene($this->cellVectors($P, [$s], true));
                $levene[$s] = $lv;
                $lr[] = array_merge([$varNames[$s]], $lv === null ? [null, null, null, null] : [$lv['f'], $lv['df1'], $lv['df2'], $lv['p']]);
            }
            $tables[] = [
                'title' => "Levene's Test of Equality of Error Variances",
                'headers' => ['Dependent Variable', 'F', 'df1', 'df2', 'Sig.'],
                'rows' => $lr,
                'pcols' => [4],
            ];
        }

        // ---- Efek dalam-subjek
        $effectSubsets = [];
        for ($size = 1; $size <= count($wf); $size++) {
            foreach (GlmDesign::combinations(range(0, count($wf) - 1), $size) as $subset) {
                $effectSubsets[] = $subset;
            }
        }
        $termIds = array_keys($design->terms);
        $mvRows = [];
        $mauchlyRows = [];
        $withinRows = [];
        $contrastRows = [];
        $effects = [];
        $fmtEps = ['Sphericity Assumed', 'Greenhouse-Geisser', 'Huynh-Feldt', 'Lower-bound'];

        foreach ($effectSubsets as $subset) {
            $wl = implode(' * ', array_map(fn ($f) => $wNames[$f], $subset));
            $tr = GlmCalculator::withinTransform($wLevels, $subset);
            $M = $tr['m'];
            $r = count($M);
            $Ez = GlmCalculator::transformSscp($M, $E);
            $sp = $this->calc->sphericity($Ez, $dfe, $rank);
            $eps = [1.0, $sp['gg'], $sp['hf'], $sp['lb']];
            $sseTotal = GlmMath::trace($Ez);

            $mauchlyRows[] = [$wl, $sp['w'] ?? 1.0, $sp['chi'], $r >= 2 ? $sp['df'] : 0, $sp['p'], $sp['gg'], $sp['hf'], $sp['lb']];

            $effect = ['label' => $wl, 'r' => $r, 'sph' => $sp, 'sources' => [], 'contrasts' => [], 'errorSs' => $sseTotal, 'errorDf' => $r * $dfe, 'mv' => null];

            foreach ($termIds as $t) {
                $q = $tests[$t]['df'];
                $Hz = GlmCalculator::transformSscp($M, $tests[$t]['h']);
                $source = $t === 0 ? $wl : $wl.' * '.$labels[$t];
                $kind = $t === 0 ? 'effect' : ($design->terms[$t]['kind'] === 'cov' ? 'covariate' : 'interaction');

                // uji multivariat
                $stats = $this->calc->multivariate($Hz, $Ez, $q, $dfe);
                if ($stats === null) {
                    $notes[] = "Uji multivariat untuk \"{$source}\" tidak dapat dihitung karena matriks galat singular (variabel ukur saling bergantung linear).";
                } else {
                    if ($t === 0) {
                        $effect['mv'] = $stats;
                    }
                    foreach ($stats as $s) {
                        $line = [$source, $s['label'], $s['value'], $s['f'] === INF ? null : $s['f'], $s['df1'], $s['df2'], $s['p']];
                        if (isset($opts['eta'])) {
                            $line[] = $s['eta2'];
                        }
                        if (isset($opts['power'])) {
                            $line[] = $s['noncent'];
                            $line[] = $s['noncent'] !== null && $s['df2'] > 0 ? GlmMath::observedPower($s['df1'], $s['df2'], $s['noncent'], $alpha) : null;
                        }
                        $mvRows[] = $line;
                    }
                }

                // uji univariat dengan koreksi epsilon
                $ss = GlmMath::trace($Hz);
                $dfEff = $r * $q;
                $dfErr = $r * $dfe;
                $f = ($sseTotal > 0 && $dfEff > 0) ? ($ss / $dfEff) / ($sseTotal / $dfErr) : null;
                $src = ['label' => $source, 'kind' => $kind, 'ss' => $ss, 'df' => $dfEff, 'f' => $f, 'eta2' => ($ss + $sseTotal) > 0 ? $ss / ($ss + $sseTotal) : null, 'p' => [], 'term' => $labels[$t]];
                foreach ($fmtEps as $ci => $cname) {
                    $d1 = $dfEff * $eps[$ci];
                    $d2 = $dfErr * $eps[$ci];
                    $p = $f !== null ? CompareMeansCalculator::fUpperP($f, $d1, $d2) : null;
                    $src['p'][$ci] = $p;
                    $line = [$ci === 0 ? $source : '', $cname, $ss, $d1, $ss / $d1, $f, $p];
                    if (isset($opts['eta'])) {
                        $line[] = $src['eta2'];
                    }
                    if (isset($opts['power'])) {
                        $nc = $f !== null ? $d1 * $f : null;
                        $line[] = $nc;
                        $line[] = $nc !== null ? GlmMath::observedPower($d1, $d2, $nc, $alpha) : null;
                    }
                    $withinRows[] = $line;
                }
                $effect['sources'][] = $src;

                // kontras polinomial (satu baris per kontras)
                foreach ($tr['labels'] as $i => $cl) {
                    $ssI = $Hz[$i][$i];
                    $sseI = $Ez[$i][$i];
                    $fI = ($sseI > 0) ? ($ssI / $q) / ($sseI / $dfe) : null;
                    $pI = $fI !== null ? CompareMeansCalculator::fUpperP($fI, $q, $dfe) : null;
                    $line = [$i === 0 ? $source : '', $cl, $ssI, $q, $ssI / $q, $fI, $pI];
                    if (isset($opts['eta'])) {
                        $line[] = ($ssI + $sseI) > 0 ? $ssI / ($ssI + $sseI) : null;
                    }
                    if (isset($opts['power'])) {
                        $nc = $fI !== null ? $q * $fI : null;
                        $line[] = $nc;
                        $line[] = $nc !== null ? GlmMath::observedPower($q, $dfe, $nc, $alpha) : null;
                    }
                    $contrastRows[] = $line;
                    if ($t === 0) {
                        $effect['contrasts'][] = ['label' => $cl, 'f' => $fI, 'p' => $pI, 'ss' => $ssI];
                    }
                }
            }

            // baris galat
            $errLabel = "Error({$wl})";
            foreach ($fmtEps as $ci => $cname) {
                $d2 = $r * $dfe * $eps[$ci];
                $line = [$ci === 0 ? $errLabel : '', $cname, $sseTotal, $d2, $sseTotal / $d2, null, null];
                if (isset($opts['eta'])) {
                    $line[] = null;
                }
                if (isset($opts['power'])) {
                    array_push($line, null, null);
                }
                $withinRows[] = $line;
            }
            foreach ($tr['labels'] as $i => $cl) {
                $line = [$i === 0 ? $errLabel : '', $cl, $Ez[$i][$i], $dfe, $Ez[$i][$i] / $dfe, null, null];
                if (isset($opts['eta'])) {
                    $line[] = null;
                }
                if (isset($opts['power'])) {
                    array_push($line, null, null);
                }
                $contrastRows[] = $line;
            }
            $effects[] = $effect;
        }

        $extraHead = array_merge(isset($opts['eta']) ? ['Partial Eta Squared'] : [], isset($opts['power']) ? ['Noncent. Parameter', 'Observed Power'] : []);
        $tables[] = [
            'title' => 'Multivariate Tests',
            'headers' => array_merge(['Effect', 'Test', 'Value', 'F', 'Hypothesis df', 'Error df', 'Sig.'], $extraHead),
            'rows' => $mvRows,
            'pcols' => [6],
        ];
        $tables[] = [
            'title' => "Mauchly's Test of Sphericity",
            'headers' => ['Within Subjects Effect', "Mauchly's W", 'Approx. Chi-Square', 'df', 'Sig.', 'Epsilon: Greenhouse-Geisser', 'Epsilon: Huynh-Feldt', 'Epsilon: Lower-bound'],
            'rows' => $mauchlyRows,
            'pcols' => [4],
        ];
        $tables[] = [
            'title' => 'Tests of Within-Subjects Effects',
            'headers' => array_merge(['Source', 'Koreksi', 'Type III Sum of Squares', 'df', 'Mean Square', 'F', 'Sig.'], $extraHead),
            'rows' => $withinRows,
            'pcols' => [6],
        ];
        $tables[] = [
            'title' => 'Tests of Within-Subjects Contrasts (polinomial)',
            'headers' => array_merge(['Source', 'Kontras', 'Type III Sum of Squares', 'df', 'Mean Square', 'F', 'Sig.'], $extraHead),
            'rows' => $contrastRows,
            'pcols' => [6],
        ];

        // ---- Tests of Between-Subjects Effects (variabel transformasi: Average)
        $avg = [array_fill(0, $K, 1 / sqrt($K))];
        $Ea = GlmCalculator::transformSscp($avg, $E)[0][0];
        $mseA = $Ea / $dfe;
        $betweenRows = [];
        $betweenInfo = [];
        foreach ($termIds as $t) {
            $ss = GlmCalculator::transformSscp($avg, $tests[$t]['h'])[0][0];
            $df = $tests[$t]['df'];
            $f = $mseA > 0 ? ($ss / $df) / $mseA : null;
            $p = $f !== null ? CompareMeansCalculator::fUpperP($f, $df, $dfe) : null;
            $line = [$labels[$t], $ss, $df, $ss / $df, $f, $p];
            if (isset($opts['eta'])) {
                $line[] = ($ss + $Ea) > 0 ? $ss / ($ss + $Ea) : null;
            }
            if (isset($opts['power'])) {
                $nc = $f !== null ? $df * $f : null;
                $line[] = $nc;
                $line[] = $nc !== null ? GlmMath::observedPower($df, $dfe, $nc, $alpha) : null;
            }
            $betweenRows[] = $line;
            $betweenInfo[] = ['label' => $labels[$t], 'kind' => $design->terms[$t]['kind'], 'ss' => $ss, 'df' => $df, 'f' => $f, 'p' => $p, 'eta2' => ($ss + $Ea) > 0 ? $ss / ($ss + $Ea) : null];
        }
        $errLine = ['Error', $Ea, $dfe, $mseA, null, null];
        if (isset($opts['eta'])) {
            $errLine[] = null;
        }
        if (isset($opts['power'])) {
            array_push($errLine, null, null);
        }
        $betweenRows[] = $errLine;
        $tables[] = [
            'title' => 'Tests of Between-Subjects Effects (Transformed Variable: Average)',
            'headers' => array_merge(['Source', 'Type III Sum of Squares', 'df', 'Mean Square', 'F', 'Sig.'], $extraHead),
            'rows' => $betweenRows,
            'pcols' => [5],
        ];

        // ---- Estimated Marginal Means + Pairwise Comparisons
        $marginal = [];
        $pairwise = [];
        if (isset($opts['emm']) || isset($opts['cmp'])) {
            $this->repeatedMarginals($fit, $design, $P, $slotsAll, $wf, $bNames, $dfe, $alpha, $conf, $sel['adj'], isset($opts['emm']), isset($opts['cmp']), $tables, $marginal, $pairwise);
            $notes[] = 'Estimated Marginal Means: rata-rata prediksi model dengan bobot sel sama; galat baku = √[(cᵀΣc) × L(XᵀX)⁻¹Lᵀ], Σ = matriks kovarians galat (E ÷ df galat), c = bobot variabel ukur. Pairwise hanya pasangan I < J.';
        }

        $notes = array_merge([
            'Jumlah kuadrat Type III. n = '.number_format($P['n']).' subjek lengkap dari '.number_format($P['total']).' baris (subjek dengan data kosong pada salah satu variabel ukur dikeluarkan).',
            'Setiap efek dalam-subjek diuji dengan transformasi ortonormal (kontras polinomial untuk faktor yang diuji, rata-rata untuk faktor lain). Tests of Within-Subjects Effects: SS = tr(M H Mᵀ); df efek = r × df hipotesis, df galat = r × df galat antar-subjek; koreksi epsilon mengalikan kedua df.',
            "Mauchly's W = |Σ| ÷ (tr Σ ÷ r)^r pada matriks kovarians galat tertransformasi (r × r); χ² = −[df − (2r² + r + 2) ÷ (6r)] ln W, df = r(r + 1) ÷ 2 − 1. Epsilon Greenhouse-Geisser = (tr Σ)² ÷ (r · tr Σ²); Huynh-Feldt = [(n)·r·ε − 2] ÷ [r(df − r·ε)] (maksimum 1); Lower-bound = 1 ÷ r. Efek dengan 2 level (r = 1) tidak punya uji sphericity.",
            'Tests of Between-Subjects Effects memakai variabel transformasi Average (jumlah nilai ÷ √K), sehingga SS-nya K kali SS rata-rata per subjek, persis seperti output SPSS.',
        ], $notes);
        if ($covCols !== []) {
            $notes[] = 'Dengan kovariat, uji efek dalam-subjek dievaluasi pada kovariat = 0 (seperti SPSS); pusatkan kovariat bila ingin evaluasi pada rata-ratanya. Baris "efek * kovariat" menguji apakah kovariat memengaruhi perubahan antar kondisi.';
        }

        $info = [
            'n' => $P['n'], 'wfactors' => $wf, 'effects' => $effects, 'between' => $betweenInfo, 'dfe' => $dfe, 'K' => $K,
            'bFactors' => $bNames, 'covs' => $covNames, 'box' => $box, 'levene' => $levene, 'varNames' => $varNames, 'homogAsked' => isset($opts['homog']) && $fixCols !== [],
            'pairwise' => $pairwise, 'marginal' => $marginal, 'eta' => isset($opts['eta']),
        ];

        return $this->result('repeated', $tables, $this->repeatedConclusion($info, $conf), $notes, $this->explain->repeated($info, $conf));
    }

    /**
     * Estimated Marginal Means dan Pairwise Comparisons untuk Repeated Measures (efek utama dan interaksi dua faktor).
     *
     * @param  array<int, array{name: string, levels: int}>  $wf
     */
    private function repeatedMarginals(GlmFit $fit, GlmDesign $design, array $P, array $slotsAll, array $wf, array $bNames, int $dfe, float $alpha, int $conf, string $adjust, bool $wantEmm, bool $wantCmp, array &$tables, array &$marginal, array &$pairwise): void
    {
        $K = count($slotsAll);
        $E = $fit->errorSscp();
        $sigma = array_map(fn ($row) => array_map(fn ($x) => $x / $dfe, $row), $E);
        $quad = function (array $c) use ($sigma): float {
            $s = 0.0;
            foreach ($c as $i => $ci) {
                if ($ci == 0.0) {
                    continue;
                }
                foreach ($c as $j => $cj) {
                    $s += $ci * $sigma[$i][$j] * $cj;
                }
            }

            return $s;
        };
        $bilinear = function (array $l, array $c) use ($fit, $quad): array {
            [$est, $v] = $fit->estimate($l);
            $value = 0.0;
            foreach ($c as $j => $cj) {
                $value += $est[$j] * $cj;
            }

            return [$value, sqrt(max(0.0, $quad($c) * $v))];
        };
        $bLevels = $design->levels;
        $wLevels = array_column($wf, 'levels');
        $tCrit = CompareMeansCalculator::tCritical($alpha, $dfe);
        $weights = function (array $wSubset, array $wCombo) use ($slotsAll, $K): array {
            $c = array_fill(0, $K, 0.0);
            $match = [];
            foreach ($slotsAll as $s => $idx) {
                $ok = true;
                foreach ($wSubset as $i => $f) {
                    $ok = $ok && $idx[$f] === $wCombo[$i];
                }
                if ($ok) {
                    $match[] = $s;
                }
            }
            foreach ($match as $s) {
                $c[$s] = 1 / count($match);
            }

            return $c;
        };

        // semua faktor: dalam-subjek (w) lalu antar-subjek (b)
        $items = [];
        foreach ($wf as $f => $w) {
            $items[] = ['type' => 'w', 'idx' => $f, 'name' => $w['name'], 'labels' => array_map(fn ($i) => (string) ($i + 1), range(0, $w['levels'] - 1))];
        }
        foreach ($bNames as $f => $name) {
            $items[] = ['type' => 'b', 'idx' => $f, 'name' => $name, 'labels' => $P['levelLabels'][$f]];
        }
        $targets = [[[], 'Grand Mean']];
        for ($size = 1; $size <= min(2, count($items)); $size++) {
            foreach (GlmDesign::combinations(array_keys($items), $size) as $sub) {
                $targets[] = [$sub, implode(' * ', array_map(fn ($i) => $items[$i]['name'], $sub))];
            }
        }

        foreach ($targets as [$sub, $label]) {
            $wSub = [];
            $bSub = [];
            foreach ($sub as $i) {
                if ($items[$i]['type'] === 'w') {
                    $wSub[] = $items[$i]['idx'];
                } else {
                    $bSub[] = $items[$i]['idx'];
                }
            }
            $combos = GlmDesign::cartesian(array_map(fn ($i) => count($items[$i]['labels']), $sub));
            $rowsE = [];
            $cells = [];
            foreach ($combos as $combo) {
                $wCombo = [];
                $bCombo = [];
                $names = [];
                foreach ($sub as $pos => $i) {
                    if ($items[$i]['type'] === 'w') {
                        $wCombo[] = $combo[$pos];
                    } else {
                        $bCombo[] = $combo[$pos];
                    }
                    $names[] = $items[$i]['labels'][$combo[$pos]];
                }
                $l = $this->emmContrast($design, $bLevels, $bSub, $bCombo);
                $c = $weights($wSub, $wCombo);
                [$value, $se] = $bilinear($l, $c);
                $cells[] = ['l' => $l, 'c' => $c, 'mean' => $value];
                $rowsE[] = array_merge($sub === [] ? [] : $names, [$value, $se, $value - $tCrit * $se, $value + $tCrit * $se]);
                if ($sub !== []) {
                    $marginal[$label][] = ['label' => implode(' / ', $names), 'mean' => $value];
                }
            }
            if ($wantEmm) {
                $tables[] = [
                    'title' => ($sub === [] ? 'Grand Mean' : "Estimated Marginal Means: {$label}"),
                    'headers' => array_merge($sub === [] ? [] : array_map(fn ($i) => $items[$i]['name'], $sub), ['Mean', 'Std. Error', "{$conf}% CI Lower", "{$conf}% CI Upper"]),
                    'rows' => $rowsE,
                ];
            }

            if ($wantCmp && count($sub) === 1) {
                $item = $items[$sub[0]];
                $count = count($cells);
                $means = array_column($cells, 'mean');
                $diffSe = [];
                for ($i = 0; $i < $count; $i++) {
                    for ($j = $i + 1; $j < $count; $j++) {
                        if ($item['type'] === 'w') {
                            $dc = array_map(fn ($a, $b) => $a - $b, $cells[$i]['c'], $cells[$j]['c']);
                            [, $se] = $bilinear($cells[$i]['l'], $dc);
                        } else {
                            $dl = array_map(fn ($a, $b) => $a - $b, $cells[$i]['l'], $cells[$j]['l']);
                            [, $se] = $bilinear($dl, $cells[$i]['c']);
                        }
                        $diffSe[$i][$j] = $se;
                    }
                }
                $pairs = $this->calc->pairwise($means, $diffSe, $item['labels'], $dfe, $adjust, $alpha);
                $tables[] = [
                    'title' => "Pairwise Comparisons: {$item['name']}",
                    'headers' => ["(I) {$item['name']}", "(J) {$item['name']}", 'Mean Difference (I−J)', 'Std. Error', 'Sig.', "{$conf}% CI Lower", "{$conf}% CI Upper"],
                    'rows' => array_map(fn ($p) => [$p['i'], $p['j'], $p['diff'], $p['se'], $p['p'], $p['ci'][0], $p['ci'][1]], $pairs),
                    'pcols' => [4],
                ];
                $pairwise[$item['name']] = ['method' => GlmCalculator::ADJUSTMENTS[$adjust], 'pairs' => $pairs, 'within' => $item['type'] === 'w'];
            }
        }
    }

    /** Kalimat kesimpulan Repeated Measures dari efek utama dalam-subjek dan interaksinya. */
    private function repeatedConclusion(array $info, int $conf): string
    {
        $alpha = 1 - $conf / 100;
        $parts = [];
        foreach ($info['effects'] as $e) {
            $sph = $e['sph'];
            // koreksi yang dianjurkan: bila sphericity dilanggar (Mauchly signifikan) pakai Greenhouse-Geisser/Huynh-Feldt
            $viol = $e['r'] >= 2 && $sph['p'] !== null && $sph['p'] < $alpha;
            $ci = $viol ? ($sph['gg'] < 0.75 ? 1 : 2) : 0;
            $name = ['Sphericity Assumed', 'Greenhouse-Geisser', 'Huynh-Feldt'][$ci];
            foreach ($e['sources'] as $s) {
                if ($s['kind'] === 'covariate') {
                    continue;
                }
                $p = $s['p'][$ci];
                if ($p === null) {
                    continue;
                }
                $parts[] = $s['label'].': F = '.$this->n($s['f'], 3).', '.$this->pText($p).' ('.($p < $alpha ? 'signifikan' : 'tidak signifikan').", {$name})";
            }
        }
        $between = [];
        foreach ($info['between'] as $b) {
            if ($b['label'] !== 'Intercept' && $b['kind'] !== 'cov' && $b['p'] !== null) {
                $between[] = $b['label'].': F = '.$this->n($b['f'], 3).', '.$this->pText($b['p']).' ('.($b['p'] < $alpha ? 'signifikan' : 'tidak signifikan').')';
            }
        }

        return "Pada tingkat kepercayaan {$conf}% (α = {$this->alphaText($conf)}), efek dalam-subjek — ".implode('; ', $parts).'.'
            .($between !== [] ? ' Efek antar-subjek — '.implode('; ', $between).'.' : '');
    }
}
