<?php

namespace Tests\Unit\Dataset;

use App\Services\Dataset\LoglinearCalculator;
use PHPUnit\Framework\TestCase;

/**
 * Nilai referensi dihitung dengan scipy (chi2_contingency, chi2.sf) dan numpy (regresi Poisson dengan
 * koding dummy kategori-terakhir = acuan), bukan dari kode ini.
 */
class LoglinearCalculatorTest extends TestCase
{
    /** Tabel 2×3 (A × B), baris demi baris. */
    private const TABLE_2X3 = [20, 15, 25, 30, 35, 15];

    /** Tabel 2×2×2 (A, B, C), faktor terakhir berubah paling cepat. */
    private const TABLE_2X2X2 = [30, 10, 12, 28, 22, 18, 9, 31];

    private function calc(): LoglinearCalculator
    {
        return new LoglinearCalculator;
    }

    public function test_chi_square_upper_p_matches_scipy(): void
    {
        $this->assertEqualsWithDelta(0.05004352124870519, LoglinearCalculator::chiSquareUpperP(3.84, 1), 1e-12);
        $this->assertEqualsWithDelta(0.015254394655769615, LoglinearCalculator::chiSquareUpperP(12.3, 4), 1e-12);
        $this->assertEqualsWithDelta(1.065509033425585e-08, LoglinearCalculator::chiSquareUpperP(40, 3), 1e-14);
        $this->assertEqualsWithDelta(0.9999976885812014, LoglinearCalculator::chiSquareUpperP(0.1, 7), 1e-12);
        $this->assertNull(LoglinearCalculator::chiSquareUpperP(1.0, 0));
        $this->assertSame(1.0, LoglinearCalculator::chiSquareUpperP(0.0, 2));
    }

    public function test_terms_expand_generating_classes_hierarchically(): void
    {
        $this->assertSame([[0], [1], [2], [0, 1]], LoglinearCalculator::terms([[0, 1], [2]]));
        $this->assertSame([], LoglinearCalculator::terms([]));
    }

    public function test_maximal_drops_contained_classes(): void
    {
        $this->assertSame([[0, 1], [2]], LoglinearCalculator::maximal([[0], [1], [0, 1], [2]]));
        $this->assertSame([[0, 1, 2]], LoglinearCalculator::maximal([[0, 1], [1, 2], [0, 1, 2]]));
    }

    public function test_param_count_for_hierarchical_models(): void
    {
        $levels = [2, 3];
        $this->assertSame(1, LoglinearCalculator::paramCount([], $levels));
        $this->assertSame(4, LoglinearCalculator::paramCount([[0], [1]], $levels));   // 1 + 1 + 2
        $this->assertSame(6, LoglinearCalculator::paramCount([[0, 1]], $levels));     // jenuh = jumlah sel
        $this->assertSame(7, LoglinearCalculator::paramCount([[0, 1], [0, 2], [1, 2]], [2, 2, 2]));
    }

    public function test_combinations(): void
    {
        $this->assertSame([[0, 1], [0, 2], [1, 2]], LoglinearCalculator::combinations([0, 1, 2], 2));
    }

    public function test_independence_model_matches_chi2_contingency(): void
    {
        $fit = $this->calc()->fit(self::TABLE_2X3, [2, 3], [[0], [1]]);

        $this->assertNotNull($fit);
        $this->assertSame(2, $fit['df']);
        $this->assertSame(4, $fit['params']);
        $this->assertEqualsWithDelta(9.901613357078512, $fit['g2'], 1e-8);
        $this->assertEqualsWithDelta(9.84375, $fit['x2'], 1e-8);
        $this->assertEqualsWithDelta(0.007077697199158752, LoglinearCalculator::chiSquareUpperP($fit['g2'], $fit['df']), 1e-10);

        // Nilai harapan = (jumlah baris × jumlah kolom) / N.
        $this->assertEqualsWithDelta(21.428571428571, $fit['mu'][0], 1e-6);
        $this->assertEqualsWithDelta(17.142857142857, $fit['mu'][2], 1e-6);
        $this->assertEqualsWithDelta(22.857142857143, $fit['mu'][5], 1e-6);

        // Parameter: konstanta, A[1], B[1], B[2] (kategori terakhir = acuan).
        $expectedBeta = [3.1292636661785167, -0.28768207245178345, 0.22314355131420616, 0.22314355131420704];
        $expectedSe = [0.17423301310929218, 0.17078251276599335, 0.2121320343559642, 0.21213203435596417];
        foreach ($expectedBeta as $i => $value) {
            $this->assertEqualsWithDelta($value, $fit['beta'][$i], 1e-6);
            $this->assertEqualsWithDelta($expectedSe[$i], $fit['se'][$i], 1e-6);
        }
        $this->assertSame([], $fit['columns'][0]['factors']);
    }

    public function test_ipf_agrees_with_irls(): void
    {
        $classes = [[0, 1], [0, 2], [1, 2]];
        $fit = $this->calc()->fit(self::TABLE_2X2X2, [2, 2, 2], $classes);
        $ipf = $this->calc()->ipf(self::TABLE_2X2X2, [2, 2, 2], $classes);

        $this->assertNotNull($fit);
        foreach ($ipf as $i => $value) {
            $this->assertEqualsWithDelta($fit['mu'][$i], $value, 1e-6);
        }
        $this->assertEqualsWithDelta(28.976478294570118, $ipf[0], 1e-6);
    }

    public function test_no_three_way_interaction_model(): void
    {
        $classes = [[0, 1], [0, 2], [1, 2]];
        $fit = $this->calc()->fit(self::TABLE_2X2X2, [2, 2, 2], $classes);

        $this->assertSame(1, $fit['df']);
        $this->assertSame(7, $fit['params']);
        $this->assertEqualsWithDelta(0.5206544667231743, $fit['g2'], 1e-7);
        $this->assertEqualsWithDelta(0.5217176774229614, $fit['x2'], 1e-7);
        $this->assertEqualsWithDelta(0.4705626385844872, LoglinearCalculator::chiSquareUpperP($fit['g2'], 1), 1e-8);

        $beta = [3.466470686075045, -0.17150537403873578, -0.6346419298494794, -1.3899736884919989, -0.26029205551951584, 0.6617654609498267, 1.69466130845651];
        $se = [0.17108188616126868, 0.24275580911243816, 0.2716978071487368, 0.327651740893589, 0.3500893169993505, 0.3515398475755741, 0.35256994630298993];
        foreach ($beta as $i => $value) {
            $this->assertEqualsWithDelta($value, $fit['beta'][$i], 1e-6);
            $this->assertEqualsWithDelta($se[$i], $fit['se'][$i], 1e-6);
        }

        // Elemen diagonal matriks hat → residual terkoreksi (semua sel sama besar pada tabel 2×2×2).
        $this->assertEqualsWithDelta(0.9307032350993537, $fit['hat'][0], 1e-6);
        $mu = $fit['mu'][0];
        $adjusted = (self::TABLE_2X2X2[0] - $mu) / sqrt($mu * (1 - $fit['hat'][0]));
        $this->assertEqualsWithDelta(0.7223002681870648, $adjusted, 1e-6);
    }

    public function test_saturated_model_with_zero_cell_uses_delta(): void
    {
        $counts = [0, 10, 12, 28, 22, 18, 9, 31];
        $fit = $this->calc()->fit($counts, [2, 2, 2], [[0, 1, 2]], 0.5);

        $this->assertNotNull($fit);
        $this->assertSame(0, $fit['df']);
        $this->assertEqualsWithDelta(0.0, $fit['g2'], 1e-8);
        $this->assertEqualsWithDelta(0.5, $fit['mu'][0], 1e-6);
        $this->assertEqualsWithDelta(3.449987545831588, $fit['beta'][0], 1e-6);
        $this->assertEqualsWithDelta(1.5639160791665327, $fit['se'][7], 1e-6);
    }

    public function test_gof_ignores_zero_observed_cells_in_likelihood_ratio(): void
    {
        $gof = $this->calc()->gof([0, 10], [5.0, 5.0]);

        $this->assertEqualsWithDelta(2 * 10 * log(2), $gof['g2'], 1e-12);
        $this->assertEqualsWithDelta(10.0, $gof['x2'], 1e-12);
    }

    public function test_empty_model_is_uniform(): void
    {
        $mu = $this->calc()->ipf([1, 2, 3, 4], [2, 2], []);

        $this->assertSame([2.5, 2.5, 2.5, 2.5], $mu);
    }
}
