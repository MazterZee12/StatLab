<?php

namespace Tests\Unit\Dataset;

use App\Services\Dataset\GlmAnalyzer;
use PHPUnit\Framework\TestCase;

/** Menguji perakitan tabel GLM (Univariate, Multivariate, Repeated Measures) dari kolom + baris data. */
class GlmAnalyzerTest extends TestCase
{
    /** gender (L/P), tingkat (rendah/sedang/tinggi), umur, nilai, nilai2 — desain tidak seimbang. */
    private const ROWS = [["P", "tinggi", "27.0", "28.31", "6.57"], ["P", "rendah", "27.4", "24.05", "11.24"], ["P", "sedang", "34.1", "27.81", "12.31"], ["P", "rendah", "33.6", "31.81", "10.5"], ["P", "rendah", "25.9", "27.25", "11.07"], ["P", "rendah", "42.8", "37.42", "15.99"], ["L", "rendah", "37.0", "28.08", "10.96"], ["L", "rendah", "28.4", "23.97", "9.28"], ["P", "tinggi", "22.8", "24.29", "9.5"], ["P", "rendah", "34.4", "28.17", "10.94"], ["L", "sedang", "29.7", "25.21", "9.18"], ["P", "tinggi", "25.1", "25.03", "6.57"], ["L", "sedang", "29.3", "22.47", "8.14"], ["L", "sedang", "33.3", "26.36", "9.44"], ["L", "sedang", "26.9", "23.45", "9.2"], ["P", "sedang", "27.8", "26.58", "9.12"], ["L", "tinggi", "36.7", "27.22", "9.6"], ["L", "tinggi", "35.7", "27.51", "10.17"], ["P", "tinggi", "30.8", "25.84", "8.11"], ["P", "sedang", "31.4", "30.64", "9.45"], ["L", "rendah", "26.0", "22.88", "6.36"], ["L", "sedang", "33.2", "30.43", "8.57"], ["L", "rendah", "28.9", "25.0", "10.55"], ["L", "tinggi", "24.2", "27.38", "8.09"]];

    /** t1..t4 (pengukuran berulang pada 10 subjek) dan grup A/B. */
    private const RM_ROWS = [["13.93", "17.08", "17.33", "17.17", "A"], ["9.98", "9.45", "13.45", "10.11", "B"], ["10.58", "11.64", "9.89", "11.65", "A"], ["8.75", "11.56", "12.67", "8.3", "B"], ["5.11", "7.55", "12.05", "8.55", "A"], ["9.44", "10.04", "8.98", "13.44", "B"], ["11.54", "14.85", "14.25", "14.81", "A"], ["11.52", "13.64", "11.59", "9.0", "B"], ["9.62", "11.19", "15.23", "10.8", "A"], ["12.48", "13.17", "15.54", "13.52", "B"]];

    private function column(int $id, string $name, int $position, string $type): object
    {
        return (object) ['id' => $id, 'column_name' => $name, 'position' => $position, 'assigned_type' => $type, 'variable_role' => 'input'];
    }

    private function columns(): \Illuminate\Support\Collection
    {
        return collect([
            $this->column(1, 'gender', 1, 'categorical'), $this->column(2, 'tingkat', 2, 'categorical'),
            $this->column(3, 'umur', 3, 'numeric'), $this->column(4, 'nilai', 4, 'numeric'), $this->column(5, 'nilai2', 5, 'numeric'),
        ]);
    }

    private function rmColumns(): \Illuminate\Support\Collection
    {
        return collect([
            $this->column(1, 't1', 1, 'numeric'), $this->column(2, 't2', 2, 'numeric'), $this->column(3, 't3', 3, 'numeric'),
            $this->column(4, 't4', 4, 'numeric'), $this->column(5, 'grup', 5, 'categorical'),
        ]);
    }

    /** @return array<string, array<string, mixed>> tabel menurut judul */
    private function tables(array $analysis): array
    {
        $out = [];
        foreach ($analysis['result']['tables'] as $t) {
            $out[$t['title']] = $t;
        }

        return $out;
    }

    public function test_univariate_type_iii_table_matches_reference(): void
    {
        $a = (new GlmAnalyzer)->build($this->columns(), self::ROWS, [
            'gl_conf' => '95', 'gl_run' => 'univariate', 'gl_un_dep' => 4, 'gl_un_fix' => [1, 2], 'gl_un_cov' => [3], 'gl_un_ss' => 3,
            'gl_un_opts' => ['desc', 'eta', 'power', 'param', 'homog', 'emm', 'cmp'],
        ]);

        $this->assertNull($a['error']);
        $t = $this->tables($a);
        $this->assertArrayHasKey('Tests of Between-Subjects Effects (Dependent Variable: nilai)', $t);
        $this->assertArrayHasKey('Parameter Estimates (Dependent Variable: nilai)', $t);
        $this->assertArrayHasKey("Levene's Test of Equality of Error Variances", $t);
        $this->assertArrayHasKey('Pairwise Comparisons: gender (Dependent Variable: nilai)', $t);

        $rows = array_column($t['Tests of Between-Subjects Effects (Dependent Variable: nilai)']['rows'], null, 0);
        $this->assertEqualsWithDelta(77.79712724169092, $rows['Intercept'][1], 1e-6);
        $this->assertEqualsWithDelta(88.73524732916738, $rows['umur'][1], 1e-6);
        $this->assertEqualsWithDelta(31.986504066127168, $rows['gender'][1], 1e-6);
        $this->assertEqualsWithDelta(0.38934260210273086, $rows['tingkat'][1], 1e-6);
        $this->assertEqualsWithDelta(4.748640194247666, $rows['gender * tingkat'][1], 1e-6);
        $this->assertEqualsWithDelta(86.9574893375003, $rows['Error'][1], 1e-6);
        $this->assertSame(17, $rows['Error'][2]);
        $this->assertSame(count(self::ROWS) - 1, $rows['Corrected Total'][2]);
    }

    public function test_univariate_default_selection_before_any_submit(): void
    {
        $a = (new GlmAnalyzer)->build($this->columns(), self::ROWS, []);

        $this->assertNull($a['ran']);
        $this->assertNull($a['result']);
        $this->assertSame([1], $a['selected']['un']['fix']);
        $this->assertSame(3, $a['selected']['un']['ss']);
        $this->assertSame(['desc', 'eta', 'homog'], $a['selected']['un']['opts']);
        $this->assertCount(2, $a['selected']['mv']['dep']);
    }

    public function test_univariate_explanation_has_numbers_from_the_data(): void
    {
        $a = (new GlmAnalyzer)->build($this->columns(), self::ROWS, ['gl_conf' => '95', 'gl_run' => 'univariate', 'gl_un_dep' => 4, 'gl_un_fix' => [1, 2], 'gl_un_opts' => ['eta', 'homog']]);
        $titles = array_column($a['result']['explanation'], 'title');

        $this->assertContains('Gambaran model', $titles);
        $this->assertContains('Hasil tiap efek', $titles);
        $this->assertContains('Pemeriksaan asumsi', $titles);
        $this->assertStringContainsString('Pada tingkat kepercayaan 95%', $a['result']['conclusion']);
    }

    public function test_empty_cell_in_full_factorial_gives_clear_message(): void
    {
        $rows = array_values(array_filter(self::ROWS, fn ($r) => ! ($r[0] === 'P' && $r[1] === 'tinggi')));
        $a = (new GlmAnalyzer)->build($this->columns(), $rows, ['gl_conf' => '95', 'gl_run' => 'univariate', 'gl_un_dep' => 4, 'gl_un_fix' => [1, 2]]);

        $this->assertNull($a['result']);
        $this->assertStringContainsString('sel kosong', $a['error']);

        $main = (new GlmAnalyzer)->build($this->columns(), $rows, ['gl_conf' => '95', 'gl_run' => 'univariate', 'gl_un_dep' => 4, 'gl_un_fix' => [1, 2], 'gl_un_model' => 'main']);
        $this->assertNull($main['error']);
    }

    public function test_role_conflicts_and_missing_choices_are_rejected(): void
    {
        $an = new GlmAnalyzer;
        $base = ['gl_conf' => '95', 'gl_run' => 'univariate'];

        $none = $an->build($this->columns(), self::ROWS, $base + ['gl_un_dep' => 4]);
        $this->assertStringContainsString('minimal satu faktor', $none['error']);

        $dup = $an->build($this->columns(), self::ROWS, $base + ['gl_un_dep' => 4, 'gl_un_cov' => [4]]);
        $this->assertStringContainsString('satu peran', $dup['error']);

        $mv = $an->build($this->columns(), self::ROWS, ['gl_conf' => '95', 'gl_run' => 'multivariate', 'gl_mv_dep' => [4], 'gl_mv_fix' => [1]]);
        $this->assertStringContainsString('minimal dua variabel', $mv['error']);
    }

    public function test_multivariate_tables_and_four_statistics(): void
    {
        $a = (new GlmAnalyzer)->build($this->columns(), self::ROWS, [
            'gl_conf' => '95', 'gl_run' => 'multivariate', 'gl_mv_dep' => [4, 5], 'gl_mv_fix' => [1, 2],
            'gl_mv_opts' => ['desc', 'eta', 'homog', 'sscp'],
        ]);

        $this->assertNull($a['error']);
        $t = $this->tables($a);
        $this->assertArrayHasKey('Multivariate Tests', $t);
        $this->assertArrayHasKey("Box's Test of Equality of Covariance Matrices", $t);
        $this->assertArrayHasKey("Bartlett's Test of Sphericity", $t);
        $this->assertArrayHasKey('Residual SSCP Matrix', $t);

        $tests = array_unique(array_column($t['Multivariate Tests']['rows'], 1));
        $this->assertSame(["Pillai's Trace", "Wilks' Lambda", "Hotelling's Trace", "Roy's Largest Root"], array_values($tests));
        $this->assertStringContainsString("Wilks' Lambda", $a['result']['conclusion']);
    }

    public function test_repeated_measures_tables_and_corrections(): void
    {
        $a = (new GlmAnalyzer)->build($this->rmColumns(), self::RM_ROWS, [
            'gl_conf' => '95', 'gl_run' => 'repeated', 'gl_rm_f1_name' => 'waktu', 'gl_rm_f1_lv' => 4, 'gl_rm_slots' => [1, 2, 3, 4], 'gl_rm_btw' => [5],
            'gl_rm_opts' => ['eta', 'emm', 'cmp'],
        ]);

        $this->assertNull($a['error']);
        $t = $this->tables($a);
        foreach (['Within-Subjects Factors', 'Multivariate Tests', "Mauchly's Test of Sphericity", 'Tests of Within-Subjects Effects', 'Tests of Between-Subjects Effects (Transformed Variable: Average)', 'Pairwise Comparisons: waktu'] as $title) {
            $this->assertArrayHasKey($title, $t);
        }
        $within = array_filter($t['Tests of Within-Subjects Effects']['rows'], fn ($r) => $r[0] === 'waktu');
        $this->assertCount(1, $within);
        $corrections = array_column(array_slice($t['Tests of Within-Subjects Effects']['rows'], 0, 4), 1);
        $this->assertSame(['Sphericity Assumed', 'Greenhouse-Geisser', 'Huynh-Feldt', 'Lower-bound'], $corrections);

        $mauchly = $t["Mauchly's Test of Sphericity"]['rows'][0];
        $this->assertSame('waktu', $mauchly[0]);
        $this->assertSame(5, $mauchly[3]);                               // df = r(r+1)/2 − 1, r = 3
        $this->assertEqualsWithDelta(1 / 3, $mauchly[7], 1e-12);          // lower-bound
    }

    public function test_repeated_measures_requires_matching_variable_count(): void
    {
        $a = (new GlmAnalyzer)->build($this->rmColumns(), self::RM_ROWS, ['gl_conf' => '95', 'gl_run' => 'repeated', 'gl_rm_f1_lv' => 3, 'gl_rm_f2_lv' => 2, 'gl_rm_slots' => [1, 2, 3, 4]]);

        $this->assertStringContainsString('6 variabel numerik', $a['error']);
    }
}
