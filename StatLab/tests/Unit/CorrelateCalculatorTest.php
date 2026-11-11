<?php

namespace Tests\Unit\Dataset;

use App\Services\Dataset\CorrelateCalculator;
use PHPUnit\Framework\TestCase;

/** Nilai referensi dihitung dengan scipy/numpy (pearsonr, spearmanr, kendalltau, inv(corrcoef), scipy.spatial.distance). */
class CorrelateCalculatorTest extends TestCase
{
    private const X = [2, 4, 5, 7, 8, 9, 11, 12, 14, 15];

    private const Y = [1, 3, 4, 4, 7, 8, 8, 11, 12, 13];

    private const Z = [5, 3, 6, 2, 7, 4, 8, 3, 6, 5];

    private function calc(): CorrelateCalculator
    {
        return new CorrelateCalculator;
    }

    private function f(array $v): array
    {
        return array_map('floatval', $v);
    }

    public function test_pearson_with_fisher_confidence_interval(): void
    {
        $r = $this->calc()->correlate($this->f(self::X), $this->f(self::Y), 'pearson', 0.95);

        $this->assertSame(10, $r['n']);
        $this->assertEqualsWithDelta(0.9816128842597116, $r['r'], 1e-12);
        $this->assertEqualsWithDelta(4.891224066330634e-07, $r['p'], 1e-11);
        $this->assertEqualsWithDelta(0.9215497536343807, $r['ci'][0], 1e-9);
        $this->assertEqualsWithDelta(0.9957911640088146, $r['ci'][1], 1e-9);
    }

    public function test_spearman_handles_tied_values(): void
    {
        $r = $this->calc()->correlate($this->f(self::X), $this->f(self::Y), 'spearman');

        $this->assertEqualsWithDelta(0.9939209163101398, $r['r'], 1e-12);
        $this->assertEqualsWithDelta(5.931422714952701e-09, $r['p'], 1e-11);
        $this->assertNull($r['ci']);
    }

    public function test_kendall_tau_b_with_tie_corrected_p_value(): void
    {
        $r = $this->calc()->correlate($this->f(self::X), $this->f(self::Y), 'kendall');

        $this->assertEqualsWithDelta(0.9775252199076786, $r['r'], 1e-12);
        $this->assertEqualsWithDelta(0.0001056744266166493, $r['p'], 1e-11);
    }

    public function test_negative_perfect_correlation_has_zero_p(): void
    {
        $x = $this->f([1, 2, 3, 4, 5]);
        $r = $this->calc()->correlate($x, array_reverse($x), 'pearson');

        $this->assertEqualsWithDelta(-1.0, $r['r'], 1e-12);
        $this->assertSame(0.0, $r['p']);
        $this->assertNull($r['ci']);
    }

    public function test_correlation_is_undefined_for_constant_series_or_too_few_pairs(): void
    {
        $this->assertNull($this->calc()->correlate([3.0, 3.0, 3.0, 3.0], [1.0, 2.0, 3.0, 4.0]));
        $this->assertNull($this->calc()->correlate([1.0, 2.0], [2.0, 1.0]));
        $this->assertNull($this->calc()->correlate([1.0, 2.0, 3.0, 4.0], [5.0, 5.0, 5.0, 5.0], 'kendall'));
    }

    public function test_partial_correlation_matches_matrix_inverse_reference(): void
    {
        $r = $this->calc()->partial([$this->f(self::X), $this->f(self::Y), $this->f(self::Z)]);

        $this->assertSame(10, $r['n']);
        $this->assertSame(1, $r['k']);
        $this->assertSame(7, $r['df']);
        $this->assertEqualsWithDelta(0.9809648245229672, $r['r'], 1e-12);
        $this->assertEqualsWithDelta(3.075539888341478e-06, $r['p'], 1e-11);

        // Korelasi nol-urut (tanpa kontrol)
        $this->assertEqualsWithDelta(0.9816128842597116, $r['corr'][0][1], 1e-12);
        $this->assertEqualsWithDelta(0.1976676181066726, $r['corr'][0][2], 1e-12);
        $this->assertEqualsWithDelta(0.18716558577259446, $r['corr'][1][2], 1e-12);
    }

    public function test_partial_correlation_is_null_for_collinear_controls_or_no_degrees_of_freedom(): void
    {
        $x = $this->f(self::X);
        $twice = array_map(fn ($v) => $v * 2, $x);

        $this->assertNull($this->calc()->partial([$x, $this->f(self::Y), $twice]));
        $this->assertNull($this->calc()->partial([[1.0, 2.0, 3.0], [2.0, 1.0, 4.0], [1.0, 3.0, 2.0]])); // df = 0
    }

    public function test_distance_measures_between_cases(): void
    {
        $cases = [[2.0, 1.0, 5.0], [4.0, 3.0, 3.0], [5.0, 4.0, 6.0]];

        $euclid = $this->calc()->distanceMatrix($cases, 'euclidean');
        $this->assertEqualsWithDelta(3.46410161513775, $euclid[0][1], 1e-9);
        $this->assertEqualsWithDelta(4.358898943540674, $euclid[0][2], 1e-9);
        $this->assertEqualsWithDelta(3.3166247903554, $euclid[1][2], 1e-9);
        $this->assertSame(0.0, $euclid[1][1]);
        $this->assertSame($euclid[0][2], $euclid[2][0]);

        $this->assertEqualsWithDelta(12.0, $this->calc()->distanceMatrix($cases, 'sqeuclidean')[0][1], 1e-9);
        $this->assertEqualsWithDelta(6.0, $this->calc()->distanceMatrix($cases, 'manhattan')[0][1], 1e-9);
        $this->assertEqualsWithDelta(2.0, $this->calc()->distanceMatrix($cases, 'chebyshev')[0][1], 1e-9);

        $cosine = $this->calc()->distanceMatrix($cases, 'cosine');
        $this->assertEqualsWithDelta(0.8140915784106942, $cosine[0][1], 1e-9);
        $this->assertEqualsWithDelta(1.0, $cosine[0][0], 1e-12);

        $pearson = $this->calc()->distanceMatrix($cases, 'pearson');
        $this->assertEqualsWithDelta(-0.27735009811261446, $pearson[0][1], 1e-9);
    }

    public function test_cosine_is_undefined_for_zero_vectors(): void
    {
        $this->assertNull($this->calc()->pairValue([0.0, 0.0], [1.0, 2.0], 'cosine'));
    }

    public function test_standardize_gives_zero_mean_and_unit_sample_sd(): void
    {
        $z = $this->calc()->standardize([[1.0, 10.0, 5.0], [2.0, 20.0, 5.0], [3.0, 30.0, 5.0]]);

        $this->assertEqualsWithDelta(-1.0, $z[0][0], 1e-12);
        $this->assertEqualsWithDelta(0.0, $z[1][1], 1e-12);
        $this->assertEqualsWithDelta(1.0, $z[2][1], 1e-12);
        $this->assertSame(0.0, $z[1][2]); // kolom konstan
    }

    public function test_normal_distribution_helpers(): void
    {
        $this->assertEqualsWithDelta(0.04999579029644087, CorrelateCalculator::normalTwoTailedP(1.96), 1e-12);
        $this->assertEqualsWithDelta(0.6170750774519738, CorrelateCalculator::normalTwoTailedP(0.5), 1e-12);
        $this->assertEqualsWithDelta(0.0019352064264367126, CorrelateCalculator::normalTwoTailedP(-3.1), 1e-12);
        $this->assertSame(1.0, CorrelateCalculator::normalTwoTailedP(0.0));
        $this->assertEqualsWithDelta(1.959963984540054, CorrelateCalculator::zCritical(0.05), 1e-9);
    }
}
