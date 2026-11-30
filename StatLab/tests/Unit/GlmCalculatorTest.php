<?php

namespace Tests\Unit\Dataset;

use App\Services\Dataset\CompareMeansCalculator;
use App\Services\Dataset\GlmCalculator;
use App\Services\Dataset\GlmDesign;
use App\Services\Dataset\GlmFit;
use App\Services\Dataset\GlmMath;
use PHPUnit\Framework\TestCase;

/**
 * Nilai referensi dihitung dengan statsmodels (OLS/anova_lm Type I-III dengan Sum contrast, MANOVA),
 * pingouin (rm_anova, sphericity, epsilon, box_m) dan scipy (studentized_range, tukey_hsd, ncf).
 */
class GlmCalculatorTest extends TestCase
{
    /** a (2 level), b (3 level), kovariat, y, y2 pada desain tidak seimbang. */
    private const CODES = [[1, 2], [1, 0], [1, 1], [1, 0], [1, 0], [1, 0], [0, 0], [0, 0], [1, 2], [1, 0], [0, 1], [1, 2], [0, 1], [0, 1], [0, 1], [1, 1], [0, 2], [0, 2], [1, 2], [1, 1], [0, 0], [0, 1], [0, 0], [0, 2]];

    private const COVS = [[27.0], [27.4], [34.1], [33.6], [25.9], [42.8], [37.0], [28.4], [22.8], [34.4], [29.7], [25.1], [29.3], [33.3], [26.9], [27.8], [36.7], [35.7], [30.8], [31.4], [26.0], [33.2], [28.9], [24.2]];

    private const Y = [[28.31, 6.57], [24.05, 11.24], [27.81, 12.31], [31.81, 10.5], [27.25, 11.07], [37.42, 15.99], [28.08, 10.96], [23.97, 9.28], [24.29, 9.5], [28.17, 10.94], [25.21, 9.18], [25.03, 6.57], [22.47, 8.14], [26.36, 9.44], [23.45, 9.2], [26.58, 9.12], [27.22, 9.6], [27.51, 10.17], [25.84, 8.11], [30.64, 9.45], [22.88, 6.36], [30.43, 8.57], [25.0, 10.55], [27.38, 8.09]];

    private const REF = ["sse" => 86.9574893375003, "dfe" => 17, "t3" => ["cov:0" => [88.73524732916738, 1], "f:0" => [31.986504066127168, 1], "f:1" => [0.38934260210273086, 2], "f:0,1" => [4.748640194247666, 2]], "int3" => 77.79712724169092, "t2" => ["cov:0" => 88.73524732916738, "f:0" => 35.953469211337705, "f:1" => 0.31850804826702683, "f:0,1" => 4.748640194247666], "t1" => ["cov:0" => 120.36009236723729, "f:0" => 38.077670052747806, "f:1" => 0.31850804826702017, "f:0,1" => 4.748640194247642]];

    private const MV = ["f:0" => ["Pillai's trace" => [0.12888217171548116, 1.257577820142817, 2.0, 17.0, 0.30949502178647414], "Wilks' lambda" => [0.8711178282845189, 1.2575778201428163, 2.0, 17.0, 0.30949502178647426], "Hotelling-Lawley trace" => [0.14795033178150788, 1.257577820142817, 2.0, 17.0, 0.30949502178647414], "Roy's greatest root" => [0.14795033178150788, 1.257577820142817, 2.0, 17.0, 0.30949502178647414]], "f:1" => ["Pillai's trace" => [0.28053024042352664, 1.468343452829099, 4.0, 36.0, 0.23210948544443566], "Wilks' lambda" => [0.7194868583216596, 1.520917641130279, 4.0, 34.0, 0.21807061425023874], "Hotelling-Lawley trace" => [0.3898556862976829, 1.6299285607977594, 4.0, 19.407407407407412, 0.20700286129676507], "Roy's greatest root" => [0.38979471780966934, 3.508152460287024, 2.0, 18.0, 0.0516944702881732]], "f:0,1" => ["Pillai's trace" => [0.2924513430040885, 1.5414272830546336, 4.0, 36.0, 0.21102257742526195], "Wilks' lambda" => [0.7075857163151877, 1.6048389694292065, 4.0, 34.0, 0.195575472278738], "Hotelling-Lawley trace" => [0.41320396614012384, 1.7275442414156241, 4.0, 19.407407407407412, 0.18466252264110425], "Roy's greatest root" => [0.4130771755037826, 3.7176945795340433, 2.0, 18.0, 0.04451507052696434]]];

    private function fit(int $dvCount = 1, bool $covariate = true): array
    {
        $design = new GlmDesign([2, 3], $covariate ? 1 : 0, 'full');
        $y = array_map(fn ($row) => array_slice($row, 0, $dvCount), self::Y);
        $covs = $covariate ? self::COVS : array_fill(0, count(self::Y), []);

        return [$design, new GlmFit($design, self::CODES, $covs, $y)];
    }

    public function test_type_iii_sums_of_squares_match_reference(): void
    {
        [$design, $fit] = $this->fit();

        $this->assertTrue($fit->isFullRank());
        $this->assertSame(self::REF['dfe'], $fit->dfe());
        $this->assertEqualsWithDelta(self::REF['sse'], $fit->errorSscp()[0][0], 1e-8);

        foreach ($design->terms as $t => $term) {
            $r = $fit->test($t, 3);
            if ($term['kind'] === 'intercept') {
                $this->assertEqualsWithDelta(self::REF['int3'], $r['h'][0][0], 1e-7, 'Intercept Type III (kovariat = 0)');

                continue;
            }
            [$ss, $df] = self::REF['t3'][$term['key']];
            $this->assertEqualsWithDelta($ss, $r['h'][0][0], 1e-7, $term['key']);
            $this->assertSame($df, $r['df'], $term['key']);
        }
    }

    public function test_type_i_and_type_ii_sums_of_squares_match_reference(): void
    {
        [$design, $fit] = $this->fit();

        foreach ($design->terms as $t => $term) {
            if ($term['kind'] === 'intercept') {
                continue;
            }
            $this->assertEqualsWithDelta(self::REF['t1'][$term['key']], $fit->test($t, 1)['h'][0][0], 1e-7, 'Type I '.$term['key']);
            $this->assertEqualsWithDelta(self::REF['t2'][$term['key']], $fit->test($t, 2)['h'][0][0], 1e-7, 'Type II '.$term['key']);
        }
    }

    public function test_corrected_model_equals_total_minus_error(): void
    {
        [, $fit] = $this->fit();
        $model = $fit->modelTest();

        $this->assertEqualsWithDelta($fit->correctedTotal()[0][0] - $fit->errorSscp()[0][0], $model['h'][0][0], 1e-8);
        $this->assertSame($fit->rank() - 1, $model['df']);
    }

    public function test_multivariate_tests_match_reference(): void
    {
        [$design, $fit] = $this->fit(2, false);
        $calc = new GlmCalculator;
        $names = ['pillai' => "Pillai's trace", 'wilks' => "Wilks' lambda", 'roy' => "Roy's greatest root"];

        foreach ($design->terms as $t => $term) {
            if ($term['kind'] === 'intercept') {
                continue;
            }
            $h = $fit->test($t, 3);
            $stats = $calc->multivariate($h['h'], $fit->errorSscp(), $h['df'], $fit->dfe());
            $byKey = array_column($stats, null, 'key');

            foreach ($names as $key => $name) {
                [$value, $f, $df1, $df2, $p] = self::MV[$term['key']][$name];
                $this->assertEqualsWithDelta($value, $byKey[$key]['value'], 1e-8, "$key value {$term['key']}");
                $this->assertEqualsWithDelta($f, $byKey[$key]['f'], 1e-6, "$key F {$term['key']}");
                $this->assertEqualsWithDelta($df1, $byKey[$key]['df1'], 1e-9);
                $this->assertEqualsWithDelta($df2, $byKey[$key]['df2'], 1e-9);
                $this->assertEqualsWithDelta($p, $byKey[$key]['p'], 1e-8);
            }

            // Hotelling-Lawley: nilai trace sama dengan acuan; F memakai rumus SPSS 2(sn+1)T / (s²(2m+s+1)), df2 = 2(sn+1)
            $this->assertEqualsWithDelta(self::MV[$term['key']]["Hotelling-Lawley trace"][0], $byKey['hotelling']['value'], 1e-8);
            $p = 2;
            $q = $h['df'];
            $s = min($p, $q);
            $mm = (abs($p - $q) - 1) / 2;
            $n = ($fit->dfe() - $p - 1) / 2;
            $this->assertEqualsWithDelta(2 * ($s * $n + 1), $byKey['hotelling']['df2'], 1e-9);
            $this->assertEqualsWithDelta(2 * ($s * $n + 1) * $byKey['hotelling']['value'] / ($s * $s * (2 * $mm + $s + 1)), $byKey['hotelling']['f'], 1e-9);
        }
    }

    public function test_partial_eta_squared_equals_df1_f_over_df1_f_plus_df2(): void
    {
        [$design, $fit] = $this->fit(2, false);
        $h = $fit->test(1, 3);
        $stats = (new GlmCalculator)->multivariate($h['h'], $fit->errorSscp(), $h['df'], $fit->dfe());

        foreach ($stats as $s) {
            $this->assertEqualsWithDelta($s['df1'] * $s['f'] / ($s['df1'] * $s['f'] + $s['df2']), $s['eta2'], 1e-12);
        }
    }

    public function test_studentized_range_distribution_matches_scipy(): void
    {
        foreach ([[3.5, 3, 10, 0.9228966891615896], [2.0, 5, 20, 0.3739224875900809], [4.5, 4, 12, 0.9654614136613843], [5.0, 10, 60, 0.9747157802409215]] as [$q, $k, $df, $expected]) {
            $this->assertEqualsWithDelta($expected, GlmMath::ptukey($q, $k, $df), 1e-8);
        }
        foreach ([[0.95, 3, 10, 3.876776750013158], [0.95, 5, 20, 4.231856748997479]] as [$p, $k, $df, $expected]) {
            $this->assertEqualsWithDelta($expected, GlmMath::qtukey($p, $k, $df), 1e-6);
        }
    }

    public function test_observed_power_uses_noncentral_f(): void
    {
        foreach ([[2, 20, 6.0, 0.05, 0.5169238325712029], [3, 57, 10.5, 0.05, 0.7518351649330824], [1, 40, 4.2, 0.05, 0.5160331090163066]] as [$df1, $df2, $lambda, $alpha, $expected]) {
            $this->assertEqualsWithDelta($expected, GlmMath::observedPower($df1, $df2, $lambda, $alpha), 1e-9);
        }
    }

    public function test_tukey_post_hoc_matches_scipy_tukey_hsd(): void
    {
        $r = ["means" => [11.435, 9.133750000000001, 10.28, 10.455714285714285], "ns" => [6, 8, 5, 7], "mse" => 6.720123133116883, "dfe" => 22, "p" => [0.3760456296400735, 0.881626278056131, 0.9039444741360779, 0.8646064665750337, 0.7591525725981985, 0.9994273561279761], "lo" => [-1.5863557595473843, -3.203876184894134, -3.0255605442392044, -5.249996243634235, -5.0475146063147065, -4.390693318271525], "hi" => [6.188855759547383, 5.513876184894136, 4.984131972810636, 2.957496243634238, 2.4035860348861386, 4.039264746842955]];
        $groups = [];
        foreach ($r['means'] as $i => $mean) {
            $groups[] = ['label' => "g$i", 'mean' => $mean, 'n' => $r['ns'][$i]];
        }
        $rows = (new GlmCalculator)->postHoc($groups, $r['mse'], $r['dfe'], 'tukey', 0.05);

        $this->assertCount(6, $rows);
        foreach ($rows as $i => $row) {
            $this->assertEqualsWithDelta($r['p'][$i], $row['p'], 1e-7);
            $this->assertEqualsWithDelta($r['lo'][$i], $row['ci'][0], 1e-7);
            $this->assertEqualsWithDelta($r['hi'][$i], $row['ci'][1], 1e-7);
        }
    }

    public function test_bonferroni_post_hoc_multiplies_lsd_p_by_number_of_pairs(): void
    {
        $groups = [['label' => 'a', 'mean' => 10.0, 'n' => 8], ['label' => 'b', 'mean' => 12.0, 'n' => 9], ['label' => 'c', 'mean' => 15.0, 'n' => 7]];
        $calc = new GlmCalculator;
        $lsd = $calc->postHoc($groups, 4.0, 21, 'lsd', 0.05);
        $bon = $calc->postHoc($groups, 4.0, 21, 'bonferroni', 0.05);

        foreach ($lsd as $i => $row) {
            $this->assertEqualsWithDelta(min(1.0, $row['p'] * 3), $bon[$i]['p'], 1e-12);
        }
    }

    public function test_sphericity_epsilons_and_within_f_match_pingouin(): void
    {
        $ref = ["F" => 4.9824561154652764, "W" => 0.4966849568384561, "chi" => 5.404006041777686, "dof" => 5, "eps" => ["gg" => 0.7510033300000653, "hf" => 1.0, "lb" => 0.3333333333333333], "pgg" => 0.014718465984730669, "ss" => 40.00386749999997, "sse" => 72.26050750000005];
        $y = [[13.93, 17.08, 17.33, 17.17], [9.98, 9.45, 13.45, 10.11], [10.58, 11.64, 9.89, 11.65], [8.75, 11.56, 12.67, 8.3], [5.11, 7.55, 12.05, 8.55], [9.44, 10.04, 8.98, 13.44], [11.54, 14.85, 14.25, 14.81], [11.52, 13.64, 11.59, 9.0], [9.62, 11.19, 15.23, 10.8], [12.48, 13.17, 15.54, 13.52]];
        $design = new GlmDesign([], 0, 'full');
        $fit = new GlmFit($design, array_fill(0, count($y), []), array_fill(0, count($y), []), $y);
        $calc = new GlmCalculator;

        $tr = GlmCalculator::withinTransform([4], [0]);
        $ez = GlmCalculator::transformSscp($tr['m'], $fit->errorSscp());
        $hz = GlmCalculator::transformSscp($tr['m'], $fit->test(0, 3)['h']);
        $sp = $calc->sphericity($ez, $fit->dfe(), $fit->rank());

        $this->assertEqualsWithDelta($ref['W'], $sp['w'], 1e-9);
        $this->assertEqualsWithDelta($ref['chi'], $sp['chi'], 1e-8);
        $this->assertSame($ref['dof'], $sp['df']);
        $this->assertEqualsWithDelta($ref['eps']['gg'], $sp['gg'], 1e-9);
        $this->assertEqualsWithDelta($ref['eps']['hf'], $sp['hf'], 1e-9);
        $this->assertEqualsWithDelta($ref['eps']['lb'], $sp['lb'], 1e-12);

        $ssH = GlmMath::trace($hz);
        $ssE = GlmMath::trace($ez);
        $this->assertEqualsWithDelta($ref['ss'], $ssH, 1e-8);
        $this->assertEqualsWithDelta($ref['sse'], $ssE, 1e-8);
        $f = ($ssH / 3) / ($ssE / (3 * $fit->dfe()));
        $this->assertEqualsWithDelta($ref['F'], $f, 1e-8);
        $this->assertEqualsWithDelta($ref['pgg'], CompareMeansCalculator::fUpperP($f, 3 * $sp['gg'], 3 * $fit->dfe() * $sp['gg']), 1e-9);
    }

    public function test_polynomial_contrasts_are_orthonormal(): void
    {
        foreach ([3, 4, 6] as $k) {
            $c = GlmCalculator::polynomialContrasts($k);
            $this->assertCount($k - 1, $c);
            foreach ($c as $i => $row) {
                $this->assertEqualsWithDelta(0.0, array_sum($row), 1e-12, 'jumlah koefisien = 0');
                foreach ($c as $j => $other) {
                    $dot = array_sum(array_map(fn ($a, $b) => $a * $b, $row, $other));
                    $this->assertEqualsWithDelta($i === $j ? 1.0 : 0.0, $dot, 1e-12);
                }
            }
        }
        $three = GlmCalculator::polynomialContrasts(3);
        $this->assertEqualsWithDelta(-1 / sqrt(2), $three[0][0], 1e-12);   // linear
        $this->assertEqualsWithDelta(-2 / sqrt(6), $three[1][1], 1e-12);   // quadratic
    }

    public function test_box_m_matches_pingouin_chi_square(): void
    {
        $ref = ["cells" => [[[1.016, -0.263, -0.039], [0.823, 0.181, -0.245], [-0.292, -0.707, -2.047], [0.419, 3.007, 1.549], [-0.413, -1.729, 3.357], [1.82, 0.08, 3.162], [0.608, -1.526, 0.357], [-1.01, -1.892, 0.053], [1.341, 0.242, 1.522], [1.457, 1.775, 2.159], [-0.57, -0.537, 2.468], [0.616, -1.406, 0.825], [-0.724, -1.27, 1.192], [-1.267, 1.793, -4.088], [-0.815, 0.148, -0.274]], [[1.511, -0.915, -0.274], [0.781, 2.259, 1.175], [-0.466, -0.199, 0.297], [-0.249, -0.065, 0.283], [-1.472, -1.095, -0.889], [0.209, -1.221, -0.27], [1.206, -1.283, 0.731], [0.695, -0.303, -0.135], [1.066, 1.447, -2.241], [1.224, 2.675, -0.368], [0.587, 0.675, 0.7], [1.388, 1.241, -1.038]], [[-1.962, 0.972, 0.314], [-3.012, -3.084, 2.35], [0.007, 2.191, 1.964], [-2.734, -1.273, 4.09], [1.016, -2.547, 0.18], [0.994, 1.742, 1.67], [0.311, 2.709, 0.589], [-0.263, -1.807, -0.736], [1.493, -0.451, -0.126], [-0.793, -2.502, 3.417], [3.086, 2.183, 0.266], [1.216, 3.161, 2.011], [1.302, 2.034, -3.481], [-0.941, -0.12, 0.21], [-1.605, -2.584, -1.15], [0.224, 0.452, -0.821], [-2.325, -0.947, -1.753], [-1.19, -2.758, -0.593]]], "chi2" => 18.643826254665285, "df" => 12.0];
        $r = (new GlmCalculator)->boxM($ref['cells']);

        $this->assertNotNull($r);
        $this->assertEqualsWithDelta($ref['chi2'], $r['chi2'], 1e-7);
        $this->assertEqualsWithDelta($ref['df'], $r['df1'], 1e-9);
    }

    public function test_multivariate_returns_null_when_error_matrix_is_singular(): void
    {
        $this->assertNull((new GlmCalculator)->multivariate([[1.0, 1.0], [1.0, 1.0]], [[2.0, 2.0], [2.0, 2.0]], 1, 10));
    }

    public function test_design_term_order_follows_spss(): void
    {
        $d = new GlmDesign([2, 3, 2], 2, 'full');
        $keys = array_column($d->terms, 'key');

        $this->assertSame(['intercept', 'cov:0', 'cov:1', 'f:0', 'f:1', 'f:2', 'f:0,1', 'f:0,2', 'f:1,2', 'f:0,1,2'], $keys);
        $this->assertSame(1 + 2 + 1 + 2 + 1 + 2 + 2 + 1 + 2, $d->m);
        $this->assertSame(['intercept', 'cov:0', 'f:0', 'f:1', 'f:0,1'], array_column((new GlmDesign([2, 2], 1, 'full'))->terms, 'key'));
        $this->assertSame(['intercept', 'f:0', 'f:1'], array_column((new GlmDesign([2, 2], 0, 'main'))->terms, 'key'));
    }
}
