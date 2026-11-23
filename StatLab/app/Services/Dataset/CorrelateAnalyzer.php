<?php

namespace App\Services\Dataset;

use Illuminate\Support\Collection;

/**
 * Menyusun menu "Correlate" di dashboard analisis dari kolom + baris (yang sudah terfilter) + query string.
 *
 * Parameter query (semua berawalan co_):
 *   co_run / co_prev     analisis yang dijalankan: bivariate | partial | distance (co_run = tombol yang baru ditekan)
 *   co_conf              tingkat kepercayaan: 90 | 95 | 99
 *   co_bi_vars[]         variabel numerik (id kolom) untuk Bivariate; co_bi_method = pearson | spearman | kendall
 *   co_pa_x, co_pa_y     dua variabel yang dikorelasikan; co_pa_ctrl[] = variabel kontrol
 *   co_di_vars[]         variabel untuk Distances; co_di_measure, co_di_std (1 = z-score),
 *                        co_di_label (id kolom label kasus, 0 = nomor baris), co_di_n (jumlah kasus ditampilkan)
 *
 * Hasil berupa daftar tabel generik (judul, header, baris) — bentuk yang sama dengan Compare Means —
 * sehingga view dan ekspor Excel memakai data yang sama.
 */
final class CorrelateAnalyzer
{
    public const TESTS = [
        'bivariate' => 'Bivariate Correlations',
        'partial' => 'Partial Correlations',
        'distance' => 'Distances',
    ];

    public const METHODS = [
        'pearson' => 'Pearson',
        'spearman' => 'Spearman (rho)',
        'kendall' => 'Kendall (tau-b)',
    ];

    public const CONFIDENCE_LEVELS = [90, 95, 99];

    public const CASE_OPTIONS = [10, 15, 20, 30];

    private const MAX_VARS = 10;

    private const MAX_CONTROLS = 5;

    /** Kendall membandingkan semua pasangan baris (O(n²)); di atas batas ini pakai Spearman. */
    private const KENDALL_MAX_N = 1000;

    public function __construct(
        private readonly CorrelateCalculator $calc,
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

        $conf = (int) ($query['co_conf'] ?? 95);
        $conf = in_array($conf, self::CONFIDENCE_LEVELS, true) ? $conf : 95;

        $run = (string) ($query['co_run'] ?? $query['co_prev'] ?? '');
        $run = array_key_exists($run, self::TESTS) ? $run : null;

        $selected = $this->selection($query, $columns, $numeric, $run !== null);

        $result = null;
        $error = null;
        if ($run !== null) {
            try {
                $result = match ($run) {
                    'bivariate' => $this->runBivariate($rows, $numeric, $selected, $conf),
                    'partial' => $this->runPartial($rows, $numeric, $selected, $conf),
                    'distance' => $this->runDistance($rows, $columns, $numeric, $selected),
                };
            } catch (CorrelateInputException $e) {
                $error = $e->getMessage();
            }
        }

        return [
            'tests' => self::TESTS,
            'tab' => $run ?? 'bivariate',
            'ran' => $run,
            'conf' => $conf,
            'confLevels' => self::CONFIDENCE_LEVELS,
            'methods' => self::METHODS,
            'measures' => CorrelateCalculator::MEASURES,
            'caseOptions' => self::CASE_OPTIONS,
            'numeric' => $numeric,
            'labelColumns' => $columns->values(),
            'selected' => $selected,
            'result' => $result,
            'error' => $error,
        ];
    }

    // ------------------------------------------------------------------ Pilihan

    /**
     * @param  Collection<int, \App\Models\DatasetColumn>  $columns
     * @return array<string, mixed>
     */
    private function selection(array $query, Collection $columns, Collection $numeric, bool $ran): array
    {
        $preferred = $numeric->reject(fn ($c) => ColumnProfiler::looksLikeIdentifierName($c->column_name))->values();
        $pool = $preferred->isNotEmpty() ? $preferred : $numeric;
        $poolIds = $pool->pluck('id')->map(fn ($id) => (int) $id)->all();
        $numericIds = $numeric->pluck('id')->map(fn ($id) => (int) $id)->all();

        // Kotak centang: bila parameter ada, pakai itu; bila tidak ada saat uji dijalankan, artinya pengguna
        // mengosongkan semua pilihan; bila belum ada uji yang dijalankan, pakai nilai awal.
        $ids = function (string $key, array $default) use ($query, $numericIds, $ran): array {
            if (! array_key_exists($key, $query)) {
                return $ran ? [] : $default;
            }
            $raw = is_array($query[$key]) ? $query[$key] : [$query[$key]];
            $given = array_map('intval', array_filter($raw, 'is_scalar'));

            return array_values(array_filter($numericIds, fn ($id) => in_array($id, $given, true)));
        };

        $one = function (string $key, int $default) use ($query, $numeric, $pool): ?int {
            $given = isset($query[$key]) && is_scalar($query[$key]) ? (int) $query[$key] : 0;
            $column = $numeric->firstWhere('id', $given) ?? $pool->get($default) ?? $pool->first();

            return $column?->id;
        };

        // Label kasus: nilai awal = kolom yang tampak seperti ID/nomor (bila ada).
        $defaultLabel = $columns->first(fn ($c) => ColumnProfiler::looksLikeIdentifierName($c->column_name))?->id ?? 0;
        $label = isset($query['co_di_label']) && is_scalar($query['co_di_label']) ? (int) $query['co_di_label'] : $defaultLabel;
        $label = $columns->firstWhere('id', $label) ? $label : 0;

        $method = (string) ($query['co_bi_method'] ?? 'pearson');
        $measure = (string) ($query['co_di_measure'] ?? 'euclidean');
        $cases = (int) ($query['co_di_n'] ?? 15);

        return [
            'bi_vars' => $ids('co_bi_vars', array_slice($poolIds, 0, 4)),
            'bi_method' => array_key_exists($method, self::METHODS) ? $method : 'pearson',
            'pa_x' => $one('co_pa_x', 0),
            'pa_y' => $one('co_pa_y', 1),
            'pa_ctrl' => $ids('co_pa_ctrl', array_slice($poolIds, 2, 1)),
            'di_vars' => $ids('co_di_vars', array_slice($poolIds, 0, 4)),
            'di_measure' => array_key_exists($measure, CorrelateCalculator::MEASURES) ? $measure : 'euclidean',
            'di_std' => ($query['co_di_std'] ?? '') === '1',
            'di_label' => $label,
            'di_n' => in_array($cases, self::CASE_OPTIONS, true) ? $cases : 15,
        ];
    }

    // ------------------------------------------------------------------ Bivariate

    private function runBivariate(array $rows, Collection $numeric, array $sel, int $conf): array
    {
        $vars = $this->pick($numeric, $sel['bi_vars']);
        if (count($vars) < 2) {
            throw new CorrelateInputException('Pilih minimal 2 variabel numerik untuk dikorelasikan.');
        }
        if (count($vars) > self::MAX_VARS) {
            throw new CorrelateInputException('Pilih paling banyak '.self::MAX_VARS.' variabel sekaligus.');
        }

        $method = $sel['bi_method'];
        $m = count($vars);

        if ($method === 'kendall') {
            $complete = $this->maxPairCount($rows, $vars);
            if ($complete > self::KENDALL_MAX_N) {
                throw new CorrelateInputException('Kendall tau-b membandingkan semua pasangan baris sehingga dibatasi '.number_format(self::KENDALL_MAX_N)
                    .' baris (data ini '.number_format($complete).' baris). Gunakan Spearman atau Pearson.');
            }
        }

        // Korelasi dihitung berpasangan (pairwise): tiap pasangan memakai semua baris yang kedua nilainya terisi.
        $pairs = [];
        for ($i = 0; $i < $m - 1; $i++) {
            for ($j = $i + 1; $j < $m; $j++) {
                [$x, $y] = $this->pairedValues($rows, $vars[$i], $vars[$j]);
                $pairs[$i][$j] = ['n' => count($x), 'res' => $this->calc->correlate($x, $y, $method, $conf / 100)];
            }
        }

        $names = array_map(fn ($c) => $c->column_name, $vars);
        $label = self::METHODS[$method];

        $coefRows = [];
        $sigRows = [];
        for ($i = 0; $i < $m; $i++) {
            $coef = [$names[$i]];
            $sig = [$names[$i]];
            for ($j = 0; $j < $m; $j++) {
                if ($i === $j) {
                    $coef[] = 1.0;
                    $sig[] = null;

                    continue;
                }
                $cell = $pairs[min($i, $j)][max($i, $j)]['res'];
                $coef[] = $cell['r'] ?? null;
                $sig[] = $cell['p'] ?? null;
            }
            $coefRows[] = $coef;
            $sigRows[] = $sig;
        }

        $headers = array_merge([''], $names);
        $withCi = $method === 'pearson';

        $summaryRows = [];
        $pairInfo = [];
        $significant = [];
        $undefined = 0;
        $alpha = 1 - $conf / 100;
        for ($i = 0; $i < $m - 1; $i++) {
            for ($j = $i + 1; $j < $m; $j++) {
                $pair = $pairs[$i][$j];
                $res = $pair['res'];
                $row = [$names[$i], $names[$j], $pair['n'], $res['r'] ?? null, $res['p'] ?? null, $res === null ? 'Tidak dapat dihitung' : $this->strength($res['r'])];
                if ($withCi) {
                    $row[] = $res['ci'][0] ?? null;
                    $row[] = $res['ci'][1] ?? null;
                }
                $summaryRows[] = $row;
                $pairInfo[] = ['a' => $names[$i], 'b' => $names[$j], 'n' => $pair['n'], 'r' => $res['r'] ?? null, 'p' => $res['p'] ?? null];

                if ($res === null) {
                    $undefined++;
                } elseif ($res['p'] !== null && $res['p'] < $alpha) {
                    $significant[] = ['a' => $names[$i], 'b' => $names[$j], 'r' => $res['r'], 'p' => $res['p']];
                }
            }
        }

        $summaryHeaders = ['Variabel 1', 'Variabel 2', 'N', 'Koefisien', 'Sig. (2-tailed)', 'Kekuatan'];
        if ($withCi) {
            $summaryHeaders[] = "{$conf}% CI Lower";
            $summaryHeaders[] = "{$conf}% CI Upper";
        }

        $tables = [
            [
                'title' => "Correlations — {$label}",
                'headers' => $headers,
                'rows' => $coefRows,
            ],
            [
                'title' => 'Sig. (2-tailed)',
                'headers' => $headers,
                'rows' => $sigRows,
                'pcols' => range(1, $m),
            ],
            [
                'title' => 'Ringkasan pasangan variabel',
                'headers' => $summaryHeaders,
                'rows' => $summaryRows,
                'pcols' => [4],
            ],
        ];

        $notes = [
            'H0: koefisien korelasi populasi = 0 (tidak ada hubungan). H1: koefisien ≠ 0 (dua sisi).',
            $method === 'pearson'
                ? 'Pearson mengukur kekuatan hubungan linear dan mengasumsikan data kira-kira normal; sensitif terhadap pencilan. Selang kepercayaan memakai transformasi Fisher z.'
                : ($method === 'spearman'
                    ? 'Spearman memakai peringkat sehingga cocok untuk data ordinal, tidak normal, atau berpencilan; nilai-p memakai aproksimasi distribusi t.'
                    : 'Kendall tau-b memakai pasangan konkordan/diskordan dengan koreksi nilai kembar; nilai-p memakai aproksimasi normal.'),
            'Tiap pasangan memakai semua baris yang kedua nilainya terisi (N dapat berbeda antarpasangan). Kekuatan mengikuti acuan umum |koefisien|: < 0,2 sangat lemah; 0,2–0,4 lemah; 0,4–0,6 sedang; 0,6–0,8 kuat; ≥ 0,8 sangat kuat.',
            'Korelasi menunjukkan hubungan, bukan sebab-akibat.',
        ];
        if ($undefined > 0) {
            $notes[] = "{$undefined} pasangan tidak dapat dihitung karena datanya kurang dari 3 pasangan atau salah satu variabel konstan.";
        }

        return $this->result('bivariate', $tables, $this->bivariateConclusion($significant, $m, $conf, $undefined), $notes, $this->explain->bivariate($pairInfo, $method, $conf));
    }

    /** @param  array<int, array{a: string, b: string, r: float, p: float}>  $significant */
    private function bivariateConclusion(array $significant, int $m, int $conf, int $undefined): string
    {
        $pairCount = intdiv($m * ($m - 1), 2);
        $alpha = $this->alphaText($conf);
        $head = "Pada tingkat kepercayaan {$conf}% (α = {$alpha}), ";

        if ($pairCount - $undefined <= 0) {
            return 'Tidak ada pasangan variabel yang dapat dihitung korelasinya dari data ini.';
        }

        if ($significant === []) {
            return $head.'tidak ada pasangan variabel yang berkorelasi signifikan (semua p ≥ α), sehingga H0 tidak ditolak.';
        }

        usort($significant, fn ($x, $y) => abs($y['r']) <=> abs($x['r']));
        $top = $significant[0];
        $direction = $top['r'] >= 0 ? 'positif' : 'negatif';

        if ($pairCount === 1) {
            return $head.$this->pText($top['p']).' < α, maka H0 ditolak: '.$top['a'].' dan '.$top['b']
                .' berkorelasi signifikan ('.$this->strength($top['r']).' '.$direction.', koefisien = '.$this->n($top['r'], 3).').';
        }

        return $head.count($significant).' dari '.$pairCount.' pasangan variabel berkorelasi signifikan. Yang terkuat: '
            .$top['a'].' dan '.$top['b'].' ('.$this->strength($top['r']).' '.$direction.', koefisien = '.$this->n($top['r'], 3).', '.$this->pText($top['p']).').';
    }

    // ------------------------------------------------------------------ Partial

    private function runPartial(array $rows, Collection $numeric, array $sel, int $conf): array
    {
        $x = $numeric->firstWhere('id', $sel['pa_x']) ?? throw new CorrelateInputException('Pilih variabel pertama.');
        $y = $numeric->firstWhere('id', $sel['pa_y']) ?? throw new CorrelateInputException('Pilih variabel kedua.');
        if ($x->id === $y->id) {
            throw new CorrelateInputException('Pilih dua variabel yang berbeda untuk dikorelasikan.');
        }

        $controls = $this->pick($numeric, $sel['pa_ctrl']);
        if ($controls === []) {
            throw new CorrelateInputException('Pilih minimal 1 variabel kontrol (variabel yang pengaruhnya dihilangkan).');
        }
        if (count($controls) > self::MAX_CONTROLS) {
            throw new CorrelateInputException('Pilih paling banyak '.self::MAX_CONTROLS.' variabel kontrol.');
        }
        foreach ($controls as $c) {
            if ($c->id === $x->id || $c->id === $y->id) {
                throw new CorrelateInputException("Variabel kontrol tidak boleh sama dengan variabel yang dikorelasikan (\"{$c->column_name}\").");
            }
        }

        $vars = array_merge([$x, $y], $controls);
        [$series, $n] = $this->listwise($rows, $vars);

        $k = count($controls);
        if ($n - 2 - $k < 1) {
            throw new CorrelateInputException('Butuh minimal '.($k + 3).' baris dengan semua variabel terisi (baris lengkap saat ini: '.$n.').');
        }

        $r = $this->calc->partial($series, $conf / 100);
        if ($r === null) {
            throw new CorrelateInputException('Korelasi parsial tidak dapat dihitung: ada variabel yang konstan atau variabel-variabelnya saling berkolinear sempurna.');
        }

        $names = array_map(fn ($c) => $c->column_name, $vars);
        $controlText = implode(', ', array_map(fn ($c) => $c->column_name, $controls));

        $descRows = [];
        foreach ($series as $i => $values) {
            $mean = array_sum($values) / $n;
            $ss = 0.0;
            foreach ($values as $v) {
                $ss += ($v - $mean) ** 2;
            }
            $descRows[] = [$names[$i], $n, $mean, sqrt($ss / ($n - 1))];
        }

        $zeroRows = [];
        $m = count($vars);
        for ($i = 0; $i < $m - 1; $i++) {
            for ($j = $i + 1; $j < $m; $j++) {
                $zr = $r['corr'][$i][$j];
                $zeroRows[] = [$names[$i].' × '.$names[$j], $zr, $this->pFromR($zr, $n - 2), $n - 2];
            }
        }

        $tables = [
            [
                'title' => 'Descriptive Statistics',
                'headers' => ['Variabel', 'N', 'Mean', 'Std. Deviation'],
                'rows' => $descRows,
            ],
            [
                'title' => 'Zero-Order Correlations (tanpa kontrol)',
                'headers' => ['Pasangan', 'Correlation', 'Sig. (2-tailed)', 'df'],
                'rows' => $zeroRows,
                'pcols' => [2],
            ],
            [
                'title' => "Partial Correlation (kontrol: {$controlText})",
                'headers' => ['Pasangan', 'Control Variables', 'Correlation', 'df', 't', 'Sig. (2-tailed)', "{$conf}% CI Lower", "{$conf}% CI Upper"],
                'rows' => [[
                    $x->column_name.' × '.$y->column_name, $controlText, $r['r'], $r['df'], is_infinite($r['t']) ? null : $r['t'], $r['p'],
                    $r['ci'][0] ?? null, $r['ci'][1] ?? null,
                ]],
                'pcols' => [5],
            ],
        ];

        $zero = $r['corr'][0][1];
        $alpha = 1 - $conf / 100;
        $sig = $r['p'] < $alpha;
        $change = $this->n($zero, 3).' → '.$this->n($r['r'], 3);

        $conclusion = "Pada tingkat kepercayaan {$conf}% (α = ".$this->alphaText($conf).'), '.$this->pText($r['p'])
            .($sig ? ' < α, maka H0 ditolak: ' : ' ≥ α, maka H0 tidak ditolak: ')
            .($sig
                ? "{$x->column_name} dan {$y->column_name} masih berkorelasi signifikan ({$this->strength($r['r'])} ".($r['r'] >= 0 ? 'positif' : 'negatif').") setelah mengontrol {$controlText}"
                : "{$x->column_name} dan {$y->column_name} tidak berkorelasi signifikan setelah mengontrol {$controlText}")
            ." (korelasi {$change}).";

        $notes = [
            "H0: korelasi parsial populasi antara {$x->column_name} dan {$y->column_name} = 0, dengan pengaruh {$controlText} dikendalikan. H1: ≠ 0 (dua sisi).",
            'df = N − 2 − jumlah variabel kontrol. Hanya baris dengan semua variabel terisi yang dihitung ('.number_format($n).' dari '.number_format(count($rows)).' baris).',
            'Bila korelasi turun drastis (atau menjadi tidak signifikan) setelah kontrol, sebagian besar hubungan awal kemungkinan dijelaskan oleh variabel kontrol. Uji mengasumsikan hubungan linear dan data kira-kira normal.',
        ];

        $zeroP = $this->pFromR((float) $zero, $n - 2);
        $explanation = $this->explain->partial(
            $x->column_name, $y->column_name, array_map(fn ($c) => $c->column_name, $controls),
            (float) $zero, $zeroP, $r, $n, $conf,
        );

        return $this->result('partial', $tables, $conclusion, $notes, $explanation);
    }

    // ------------------------------------------------------------------ Distance

    private function runDistance(array $rows, Collection $columns, Collection $numeric, array $sel): array
    {
        $vars = $this->pick($numeric, $sel['di_vars']);
        if (count($vars) < 2) {
            throw new CorrelateInputException('Pilih minimal 2 variabel numerik untuk menghitung jarak antar kasus.');
        }
        if (count($vars) > self::MAX_VARS) {
            throw new CorrelateInputException('Pilih paling banyak '.self::MAX_VARS.' variabel sekaligus.');
        }

        $measure = $sel['di_measure'];
        if ($measure === 'pearson' && count($vars) < 3) {
            throw new CorrelateInputException('Korelasi Pearson antar kasus membutuhkan minimal 3 variabel (dengan 2 variabel hasilnya selalu +1 atau −1).');
        }

        $labelColumn = $sel['di_label'] ? $columns->firstWhere('id', $sel['di_label']) : null;

        // Kasus yang dipakai: baris dengan semua variabel terisi (listwise), urutan asli dipertahankan.
        $cases = [];
        foreach ($rows as $index => $row) {
            $vector = [];
            foreach ($vars as $v) {
                $number = $this->number($row[$v->position - 1] ?? null);
                if ($number === null) {
                    continue 2;
                }
                $vector[] = $number;
            }
            $cases[] = ['row' => $index + 1, 'vector' => $vector, 'cell' => $labelColumn ? ($row[$labelColumn->position - 1] ?? null) : null];
        }

        $valid = count($cases);
        if ($valid < 2) {
            throw new CorrelateInputException('Butuh minimal 2 kasus dengan semua variabel terisi (kasus lengkap saat ini: '.$valid.').');
        }

        $vectors = array_column($cases, 'vector');

        // Rentang tiap variabel (sebelum standardisasi) untuk mendeteksi variabel yang mendominasi jarak.
        $ranges = [];
        foreach ($vars as $vi => $unused) {
            $col = array_column($vectors, $vi);
            $ranges[] = $col === [] ? 0.0 : (float) (max($col) - min($col));
        }

        if ($sel['di_std']) {
            $vectors = $this->calc->standardize($vectors); // rata-rata dan simpangan baku dari semua kasus lengkap
        }

        $shown = min($valid, $sel['di_n']);
        $vectors = array_slice($vectors, 0, $shown);
        $labels = $this->caseLabels(array_slice($cases, 0, $shown), $labelColumn !== null);

        $matrix = $this->calc->distanceMatrix($vectors, $measure);
        $title = CorrelateCalculator::MEASURES[$measure];
        $similarity = in_array($measure, CorrelateCalculator::SIMILARITIES, true);

        $matrixRows = [];
        foreach ($labels as $i => $label) {
            $matrixRows[] = array_merge([$label], array_map(fn ($j) => $matrix[$i][$j], range(0, $shown - 1)));
        }

        // Pasangan terdekat/terjauh (atau paling mirip/paling berbeda) dan rata-ratanya.
        $best = $worst = null;
        $sum = 0.0;
        $count = 0;
        for ($i = 0; $i < $shown - 1; $i++) {
            for ($j = $i + 1; $j < $shown; $j++) {
                $v = $matrix[$i][$j];
                if ($v === null) {
                    continue;
                }
                $sum += $v;
                $count++;
                $closer = $similarity ? $v > ($best['v'] ?? -INF) : $v < ($best['v'] ?? INF);
                $farther = $similarity ? $v < ($worst['v'] ?? INF) : $v > ($worst['v'] ?? -INF);
                if ($closer) {
                    $best = ['i' => $i, 'j' => $j, 'v' => $v];
                }
                if ($farther) {
                    $worst = ['i' => $i, 'j' => $j, 'v' => $v];
                }
            }
        }

        $tables = [
            [
                'title' => 'Case Processing Summary',
                'headers' => ['Kasus valid', 'Kasus hilang (ada sel kosong)', 'Total baris', 'Kasus ditampilkan'],
                'rows' => [[$valid, count($rows) - $valid, count($rows), $shown]],
            ],
            [
                'title' => "Proximity Matrix — {$title}".($sel['di_std'] ? ' (z-score)' : ''),
                'headers' => array_merge(['Kasus'], $labels),
                'rows' => $matrixRows,
            ],
        ];

        $conclusion = 'Tidak ada pasangan kasus yang dapat dihitung.';
        if ($best !== null && $worst !== null) {
            $tables[] = [
                'title' => 'Ringkasan',
                'headers' => ['', 'Pasangan kasus', 'Nilai'],
                'rows' => [
                    [$similarity ? 'Paling mirip' : 'Paling dekat', $labels[$best['i']].' – '.$labels[$best['j']], $best['v']],
                    [$similarity ? 'Paling berbeda' : 'Paling jauh', $labels[$worst['i']].' – '.$labels[$worst['j']], $worst['v']],
                    ['Rata-rata semua pasangan', $count.' pasangan', $sum / $count],
                ],
            ];

            $conclusion = ($similarity
                ? 'Dari '.$shown.' kasus yang ditampilkan, pasangan paling mirip adalah '.$labels[$best['i']].' dan '.$labels[$best['j']].' ('.$this->n($best['v'], 3).'), sedangkan paling berbeda adalah '.$labels[$worst['i']].' dan '.$labels[$worst['j']].' ('.$this->n($worst['v'], 3).').'
                : 'Dari '.$shown.' kasus yang ditampilkan, pasangan paling dekat (paling mirip) adalah '.$labels[$best['i']].' dan '.$labels[$best['j']].' (jarak '.$this->n($best['v'], 3).'), sedangkan paling jauh adalah '.$labels[$worst['i']].' dan '.$labels[$worst['j']].' (jarak '.$this->n($worst['v'], 3).').');
        }

        $varNames = implode(', ', array_map(fn ($c) => $c->column_name, $vars));
        $notes = [
            "Variabel yang dipakai: {$varNames}. Jarak dihitung antar kasus (baris), bukan antar variabel.",
            $similarity
                ? 'Ukuran ini berupa kemiripan: makin mendekati 1 makin mirip, 0 berarti tidak ada kemiripan pola, dan −1 berarti pola berlawanan. Diagonal = 1.'
                : 'Ukuran ini berupa jarak: makin kecil makin mirip, dan diagonal = 0.',
            $sel['di_std']
                ? 'Setiap variabel distandarkan ke z-score (rata-rata 0, simpangan baku 1) sehingga semua variabel berbobot sama.'
                : 'Data belum distandarkan: variabel dengan skala/satuan lebih besar akan mendominasi jarak. Centang "Standarkan (z-score)" bila satuan variabel berbeda.',
            'Hanya baris dengan semua variabel terisi yang dipakai. Matriks menampilkan '.$shown.' kasus pertama dari '.number_format($valid).' kasus lengkap'
                .($valid > $shown ? ' (ubah jumlah kasus di atas untuk menampilkan lebih banyak).' : '.'),
        ];
        if ($labelColumn === null) {
            $notes[] = 'Kasus diberi label nomor baris (setelah filter).';
        }

        $pairInfo = fn (?array $pair) => $pair === null ? null : [
            'a' => $labels[$pair['i']], 'b' => $labels[$pair['j']], 'v' => (float) $pair['v'],
            'va' => $vectors[$pair['i']], 'vb' => $vectors[$pair['j']],
        ];
        $explanation = $this->explain->distance(
            $title, $similarity, (bool) $sel['di_std'], array_map(fn ($c) => $c->column_name, $vars),
            $valid, $shown, count($rows), $pairInfo($best), $pairInfo($worst), $count > 0 ? $sum / $count : null, $ranges,
        );

        return $this->result('distance', $tables, $conclusion, $notes, $explanation);
    }

    /**
     * Label kasus: nilai kolom label (atau "Baris n"); bila ada label kembar, ditambah nomor barisnya agar unik.
     *
     * @param  array<int, array{row: int, vector: array<int, float>, cell: mixed}>  $cases
     * @return array<int, string>
     */
    private function caseLabels(array $cases, bool $hasLabelColumn): array
    {
        $labels = [];
        foreach ($cases as $case) {
            $text = $hasLabelColumn && ! ColumnProfiler::isMissing($case['cell']) ? trim((string) $case['cell']) : '';
            $labels[] = $text !== '' ? $text : 'Baris '.$case['row'];
        }

        $counts = array_count_values($labels);
        foreach ($labels as $i => $label) {
            if ($counts[$label] > 1) {
                $labels[$i] = $label.' (baris '.$cases[$i]['row'].')';
            }
        }

        return $labels;
    }

    // ------------------------------------------------------------------ Bantu

    /**
     * @param  array<int, int>  $ids
     * @return array<int, \App\Models\DatasetColumn>
     */
    private function pick(Collection $numeric, array $ids): array
    {
        return $numeric->filter(fn ($c) => in_array((int) $c->id, $ids, true))->values()->all();
    }

    /**
     * Pasangan nilai (x, y) dari baris yang keduanya terisi.
     *
     * @return array{0: array<int, float>, 1: array<int, float>}
     */
    private function pairedValues(array $rows, object $a, object $b): array
    {
        $x = [];
        $y = [];
        foreach ($rows as $row) {
            $va = $this->number($row[$a->position - 1] ?? null);
            $vb = $this->number($row[$b->position - 1] ?? null);
            if ($va !== null && $vb !== null) {
                $x[] = $va;
                $y[] = $vb;
            }
        }

        return [$x, $y];
    }

    /**
     * Deret per variabel dari baris yang SEMUA variabelnya terisi (listwise).
     *
     * @param  array<int, object>  $vars
     * @return array{0: array<int, array<int, float>>, 1: int}
     */
    private function listwise(array $rows, array $vars): array
    {
        $series = array_fill(0, count($vars), []);
        $n = 0;
        foreach ($rows as $row) {
            $values = [];
            foreach ($vars as $v) {
                $number = $this->number($row[$v->position - 1] ?? null);
                if ($number === null) {
                    continue 2;
                }
                $values[] = $number;
            }
            foreach ($values as $i => $value) {
                $series[$i][] = $value;
            }
            $n++;
        }

        return [$series, $n];
    }

    /** N terbesar di antara semua pasangan variabel terpilih (menentukan beban hitung Kendall). */
    private function maxPairCount(array $rows, array $vars): int
    {
        $max = 0;
        $m = count($vars);
        for ($i = 0; $i < $m - 1; $i++) {
            for ($j = $i + 1; $j < $m; $j++) {
                $max = max($max, count($this->pairedValues($rows, $vars[$i], $vars[$j])[0]));
            }
        }

        return $max;
    }

    private function number(mixed $cell): ?float
    {
        return ColumnProfiler::isMissing($cell) ? null : ColumnProfiler::toNumber($cell);
    }

    private function pFromR(float $r, int $df): float
    {
        if (abs($r) >= 1) {
            return 0.0;
        }

        return CompareMeansCalculator::tTwoTailedP($r * sqrt($df / (1 - $r * $r)), $df);
    }

    private function strength(float $r): string
    {
        $a = abs($r);

        return match (true) {
            $a < 0.2 => 'sangat lemah',
            $a < 0.4 => 'lemah',
            $a < 0.6 => 'sedang',
            $a < 0.8 => 'kuat',
            default => 'sangat kuat',
        };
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

    private function pText(float $p): string
    {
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
