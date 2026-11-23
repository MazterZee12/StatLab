<?php

namespace Tests\Unit\Dataset;

use App\Services\Dataset\CompareMeansCalculator;
use App\Services\Dataset\ResultExplainer;
use App\Services\Dataset\StatisticsCalculator;
use PHPUnit\Framework\TestCase;

/** Penjelasan harus dirakit dari angka tiap data, sehingga data berbeda menghasilkan penjelasan berbeda. */
class ResultExplainerTest extends TestCase
{
    private function text(array $sections): string
    {
        $all = [];
        foreach ($sections as $s) {
            $all[] = $s['title'];
            array_push($all, ...$s['paragraphs'], ...$s['items']);
        }

        return implode(' ', $all);
    }

    public function test_one_sample_explanation_differs_by_data(): void
    {
        $calc = new CompareMeansCalculator;
        $ex = new ResultExplainer;

        $signif = $calc->oneSample([12.0, 15.0, 11.0, 18.0, 14.0, 16.0, 13.0, 17.0], 8.0);
        $notSignif = $calc->oneSample([12.0, 15.0, 11.0, 18.0, 14.0, 16.0, 13.0, 17.0], 14.5);

        $a = $this->text($ex->oneSample('IPK', 8.0, $signif, 95));
        $b = $this->text($ex->oneSample('IPK', 14.5, $notSignif, 95));

        $this->assertNotSame($a, $b);
        $this->assertStringContainsString('Mengapa hasilnya signifikan', $a);
        $this->assertStringContainsString('Mengapa hasilnya tidak signifikan', $b);
        $this->assertStringContainsString('IPK', $a);
    }

    public function test_independent_explains_which_group_is_higher(): void
    {
        $calc = new CompareMeansCalculator;
        $r = $calc->independent([12.0, 15.0, 11.0, 18.0, 14.0, 16.0, 13.0, 17.0], [10.0, 9.0, 14.0, 8.0, 11.0, 12.0, 7.0, 13.0, 10.0]);

        $text = $this->text((new ResultExplainer)->independent('Nilai', 'Kelas', 'A', 'B', $r, 95, false));

        $this->assertStringContainsString('Kelompok A lebih tinggi', $text);
        $this->assertStringContainsString('Levene', $text);
    }

    public function test_anova_lists_significant_pairs(): void
    {
        $calc = new CompareMeansCalculator;
        $r = $calc->anova([
            'A' => [20.0, 22.0, 19.0, 25.0, 21.0, 18.0],
            'B' => [10.0, 14.0, 12.0, 15.0, 11.0, 13.0, 12.0, 14.0],
            'C' => [30.0, 31.0, 29.0, 33.0, 32.0],
        ]);

        $text = $this->text((new ResultExplainer)->anova('Skor', 'Grup', $r, 95));

        $this->assertStringContainsString('Eta squared', $text);
        $this->assertStringContainsString('Bonferroni', $text);
    }

    public function test_bivariate_flags_strong_and_unrelated_pairs_differently(): void
    {
        $ex = new ResultExplainer;

        $strong = $this->text($ex->bivariate([['a' => 'X', 'b' => 'Y', 'n' => 50, 'r' => 0.85, 'p' => 0.0001]], 'pearson', 95));
        $none = $this->text($ex->bivariate([['a' => 'X', 'b' => 'Y', 'n' => 50, 'r' => 0.03, 'p' => 0.8]], 'pearson', 95));

        $this->assertStringContainsString('sangat kuat', $strong);
        $this->assertStringContainsString('Tidak ada pasangan yang signifikan', $none);
    }

    public function test_variable_detects_skew_direction(): void
    {
        $calc = new StatisticsCalculator;
        $ex = new ResultExplainer;

        $right = $this->text($ex->variable('Gaji', $calc->describe([1.0, 1.0, 2.0, 2.0, 2.0, 3.0, 3.0, 4.0, 30.0])));
        $sym = $this->text($ex->variable('Tinggi', $calc->describe([1.0, 2.0, 3.0, 4.0, 5.0, 6.0, 7.0])));

        $this->assertStringContainsString('condong ke kanan', $right);
        $this->assertStringContainsString('simetris', $sym);
    }

    public function test_summary_reports_missing_share(): void
    {
        $text = $this->text((new ResultExplainer)->summary(100, 100, 5, 3, 2, 25, 500, ['Usia' => 20, 'Kota' => 5], []));

        $this->assertStringContainsString('25 sel kosong', $text);
        $this->assertStringContainsString('Usia', $text);
    }

    public function test_empty_inputs_return_empty_sections(): void
    {
        $ex = new ResultExplainer;

        $this->assertSame([], $ex->bar('X', []));
        $this->assertSame([], $ex->histogram('X', ['labels' => [], 'counts' => []], null));
        $this->assertSame([], $ex->statsOverview([]));
    }
}
