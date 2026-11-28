<?php

namespace Tests\Unit\Dataset;

use App\Services\Dataset\CompareMeansCalculator;
use PHPUnit\Framework\TestCase;

/** Nilai referensi dihitung dengan scipy.stats (ttest_1samp, ttest_ind, ttest_rel, levene, f_oneway). */
class CompareMeansCalculatorTest extends TestCase
{
    private const X = [12, 15, 11, 18, 14, 16, 13, 17];

    private const Y = [10, 9, 14, 8, 11, 12, 7, 13, 10];

    private const Z = [20, 22, 19, 25, 21, 18];

    private const W = [10, 14, 12, 15, 11, 13, 12, 14];

    private function calc(): CompareMeansCalculator
    {
        return new CompareMeansCalculator;
    }

    public function test_one_sample_t_test(): void
    {
        $r = $this->calc()->oneSample(array_map('floatval', self::X), 12.0);

        $this->assertEqualsWithDelta(2.886751345948129, $r['t'], 1e-9);
        $this->assertEqualsWithDelta(0.023424636054437457, $r['p2'], 1e-9);
        $this->assertSame(7, $r['df']);
        $this->assertEqualsWithDelta($r['p2'] / 2, $r['p1'], 1e-12);
    }

    public function test_independent_t_test_pooled_and_welch(): void
    {
        $r = $this->calc()->independent(array_map('floatval', self::X), array_map('floatval', self::Y));

        $this->assertEqualsWithDelta(3.522284437836824, $r['pooled']['t'], 1e-9);
        $this->assertEqualsWithDelta(0.0030794527151609213, $r['pooled']['p2'], 1e-9);
        $this->assertEqualsWithDelta(15.0, $r['pooled']['df'], 1e-9);

        $this->assertEqualsWithDelta(3.508156118725153, $r['welch']['t'], 1e-9);
        $this->assertEqualsWithDelta(0.0033230985863125432, $r['welch']['p2'], 1e-9);
        $this->assertEqualsWithDelta(14.480071494375885, $r['welch']['df'], 1e-8);

        $this->assertEqualsWithDelta(0.08558266805423156, $r['levene']['f'], 1e-9);
        $this->assertEqualsWithDelta(0.773877599767216, $r['levene']['p'], 1e-9);
    }

    public function test_paired_t_test(): void
    {
        $r = $this->calc()->paired(array_map('floatval', self::X), array_map('floatval', self::W));

        $this->assertEqualsWithDelta(3.6380343755449944, $r['t'], 1e-9);
        $this->assertEqualsWithDelta(0.008308738602296983, $r['p2'], 1e-9);
        $this->assertSame(7, $r['df']);
    }

    public function test_one_way_anova(): void
    {
        $r = $this->calc()->anova([
            'X' => array_map('floatval', self::X),
            'Y' => array_map('floatval', self::Y),
            'Z' => array_map('floatval', self::Z),
        ]);

        $this->assertEqualsWithDelta(33.77469401465371, $r['core']['f'], 1e-8);
        $this->assertEqualsWithDelta(3.8705154871648306e-07, $r['core']['p'], 1e-14);
        $this->assertSame(2, $r['core']['df_between']);
        $this->assertSame(20, $r['core']['df_within']);
        $this->assertCount(3, $r['post']); // 3 pasangan kelompok
        $this->assertEqualsWithDelta($r['ss_total'], $r['core']['ss_between'] + $r['core']['ss_within'], 1e-9);
    }

    public function test_critical_value_matches_t_table(): void
    {
        $this->assertEqualsWithDelta(2.228138851986274, CompareMeansCalculator::tCritical(0.05, 10), 1e-9);
    }

    public function test_degenerate_input_returns_null_instead_of_nan(): void
    {
        $c = $this->calc();

        $this->assertNull($c->oneSample([5.0], 3.0));
        $this->assertNull($c->oneSample([4.0, 4.0, 4.0], 3.0)); // tanpa variasi
        $this->assertNull($c->independent([1.0, 2.0], [3.0]));
        $this->assertNull($c->independent([2.0, 2.0], [3.0, 3.0]));
        $this->assertNull($c->paired([1.0, 2.0, 3.0], [2.0, 3.0, 4.0])); // selisih konstan
        $this->assertNull($c->anova(['A' => [1.0, 2.0]]));
    }

    /** Nilai referensi dihitung dengan numpy/scipy (skew dan kurtosis bias=False sama dengan G1 dan G2 SPSS). */
    public function test_means_cell_statistics_match_spss_formulas(): void
    {
        $c = $this->calc()->cellStats([16.0, 13.0, 17.0, 20.0, 19.0, 22.0]);

        $this->assertSame(6, $c['n']);
        $this->assertEqualsWithDelta(17.833333333333332, $c['mean'], 1e-9);
        $this->assertEqualsWithDelta(3.188521078284832, $c['sd'], 1e-9);
        $this->assertEqualsWithDelta(10.166666666666668, $c['var'], 1e-9);
        $this->assertEqualsWithDelta(1.3017082793177759, $c['se'], 1e-9);
        $this->assertEqualsWithDelta(18.0, $c['median'], 1e-9);
        $this->assertEqualsWithDelta(107.0, $c['sum'], 1e-9);
        $this->assertEqualsWithDelta(-0.3290492056063878, $c['skew'], 1e-9);
        $this->assertEqualsWithDelta(-0.2712174146734774, $c['kurt'], 1e-9);
        $this->assertEqualsWithDelta(0.845, $c['seskew'], 1e-3); // nilai tabel SPSS untuk n = 6
        $this->assertEqualsWithDelta(1.741, $c['sekurt'], 1e-3);
        $this->assertEqualsWithDelta(17.584084238899614, $c['gmean'], 1e-9);
        $this->assertEqualsWithDelta(17.324380480112772, $c['hmean'], 1e-9);
        $this->assertSame(16.0, $c['first']);
        $this->assertSame(22.0, $c['last']);
        $this->assertEqualsWithDelta(9.0, $c['range'], 1e-9);
    }

    public function test_means_statistics_are_null_when_undefined(): void
    {
        $calc = $this->calc();

        $this->assertNull($calc->cellStats([5.0])['sd']);
        $this->assertNull($calc->cellStats([1.0, 2.0])['skew']);          // n < 3
        $this->assertNull($calc->cellStats([1.0, 2.0, 3.0])['kurt']);     // n < 4
        $this->assertNull($calc->cellStats([0.0, 2.0])['gmean']);         // nilai ≤ 0
        $this->assertNull($calc->cellStats([0.0, 2.0])['hmean']);         // ada nilai 0
        $this->assertSame(0, $calc->cellStats([])['n']);
    }

    public function test_means_anova_eta_and_linearity(): void
    {
        $g = [
            '1' => [12.0, 15.0, 11.0, 18.0, 14.0],
            '2' => [16.0, 13.0, 17.0, 20.0, 19.0, 22.0],
            '3' => [25.0, 21.0, 24.0, 28.0],
            '4' => [27.0, 30.0, 26.0, 33.0, 31.0],
        ];
        $r = $this->calc()->meansAnova($g, ['1' => 1.0, '2' => 2.0, '3' => 3.0, '4' => 4.0]);

        $this->assertEqualsWithDelta(27.111643890354014, $r['core']['f'], 1e-8);
        $this->assertEqualsWithDelta(1.644513020694187e-06, $r['core']['p'], 1e-13);
        $this->assertEqualsWithDelta(0.835619137700008, $r['eta2'], 1e-9);
        $this->assertEqualsWithDelta(sqrt(0.835619137700008), $r['eta'], 1e-9);
        $this->assertEqualsWithDelta(845.8, $r['ss_total'], 1e-9);

        $l = $r['lin'];
        $this->assertEqualsWithDelta(0.9093555091494633, $l['r'], 1e-9);
        $this->assertEqualsWithDelta(0.8269274420204796, $l['r2'], 1e-9);
        $this->assertEqualsWithDelta(699.4152304609216, $l['ss_lin'], 1e-8);
        $this->assertEqualsWithDelta(80.48892606598956, $l['f_lin'], 1e-8);
        $this->assertEqualsWithDelta(0.6621926170729583, $l['p_dev'], 1e-9);
        $this->assertSame(2, $l['df_dev']);
        $this->assertEqualsWithDelta($r['core']['ss_between'], $l['ss_lin'] + $l['ss_dev'], 1e-9);
    }

    public function test_means_linearity_with_two_categories_has_no_deviation_row(): void
    {
        $r = $this->calc()->meansAnova(['a' => [1.0, 2.0, 3.0], 'b' => [4.0, 5.0, 7.0]], ['a' => 1.0, 'b' => 2.0]);

        $this->assertNull($r['lin']['df_dev']);
        $this->assertNull($r['lin']['p_dev']);
        $this->assertNull($this->calc()->meansAnova(['a' => [1.0, 2.0]]));
    }
}
