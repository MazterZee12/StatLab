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
}
