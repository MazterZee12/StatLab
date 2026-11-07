<?php

namespace Tests\Unit\Dataset;

use App\Services\Dataset\VariableFormatter as F;
use PHPUnit\Framework\TestCase;

class VariableFormatterTest extends TestCase
{
    private function column(string $type, int $width = 12, int $decimals = 2, ?string $symbol = null): object
    {
        return (object) ['format_type' => $type, 'width' => $width, 'decimals' => $decimals, 'currency_symbol' => $symbol];
    }

    /** @param  array<int, array{0: string, 1: object, 2: string}>  $cases */
    private function assertDisplays(array $cases): void
    {
        foreach ($cases as [$input, $column, $expected]) {
            $this->assertSame($expected, F::display($input, $column), "display('{$input}') as {$column->format_type}");
        }
    }

    public function test_number_formats(): void
    {
        $this->assertDisplays([
            ['1234.5', $this->column('numeric'), '1234.50'],
            ['1234.567', $this->column('numeric', 12, 0), '1235'],
            ['-5.5', $this->column('numeric'), '-5.50'],
            ['3,5', $this->column('numeric'), '3.50'],
            ['1234567.891', $this->column('comma'), '1,234,567.89'],
            ['1234567.891', $this->column('dot'), '1.234.567,89'],
            ['-1234.5', $this->column('dot'), '-1.234,50'],
            ['1234.5', $this->column('dollar'), '$1,234.50'],
            ['-1234.5', $this->column('dollar'), '-$1,234.50'],
            ['1234.5', $this->column('custom_currency', 14, 2, 'Rp'), 'Rp 1.234,50'],
            ['1234.5', $this->column('custom_currency', 14, 2, '€'), '€1.234,50'],
            ['1234.5', $this->column('scientific', 12, 2), '1.23E+3'],
            ['0.00012', $this->column('scientific', 12, 1), '1.2E-4'],
            ['Rp 1.234,5', $this->column('numeric'), '1234.50'],
        ]);
    }

    public function test_date_format(): void
    {
        $date = $this->column('date', 10, 0);

        $this->assertDisplays([
            ['2026-12-31', $date, '31-12-2026'],
            ['2026-12-31 08:30:00', $date, '31-12-2026'],
            ['5/3/2026', $date, '05-03-2026'],
            ['5/3/26', $date, '05-03-2026'],
            ['31/02/2026', $date, '31/02/2026'], // tanggal tidak valid ditampilkan apa adanya
        ]);
    }

    public function test_string_and_restricted_numeric(): void
    {
        $this->assertDisplays([
            ['Halo dunia', $this->column('string', 255, 0), 'Halo dunia'],
            ['Halo dunia', $this->column('string', 4, 0), 'Halo'],
            ['7', $this->column('restricted_numeric', 5, 0), '00007'],
            ['00123', $this->column('restricted_numeric', 8, 0), '00000123'],
            ['123456', $this->column('restricted_numeric', 4, 0), '****'],
            ['A12', $this->column('restricted_numeric', 5, 0), 'A12'],
            ['0', $this->column('restricted_numeric', 3, 0), '000'],
        ]);
    }

    public function test_numbers_that_do_not_fit_the_width_show_asterisks(): void
    {
        $this->assertDisplays([
            ['123456.789', $this->column('numeric', 5, 2), '*****'],
            ['123.45', $this->column('numeric', 6, 2), '123.45'],
            ['123.45', $this->column('numeric', 5, 2), '*****'],
            ['1234567', $this->column('comma', 8, 0), '********'],
            ['1234567', $this->column('comma', 9, 0), '1,234,567'],
        ]);
    }

    public function test_unformattable_and_missing_values_pass_through(): void
    {
        $this->assertDisplays([
            ['abc', $this->column('numeric'), 'abc'],
            ['', $this->column('numeric'), ''],
            ['NA', $this->column('numeric'), 'NA'],
        ]);
    }

    public function test_normalize_number(): void
    {
        $cases = [
            '1.234,56' => '1234.56',
            '1,234.56' => '1234.56',
            '1,234,567' => '1234567',
            '1.234.567' => '1234567',
            '$1,234.56' => '1234.56',
            '-$5' => '-5',
            '$-5' => '-5',
            'Rp 1.234,56' => '1234.56',
            'Rp.1.000.000' => '1000000',
            '€ 12,5' => '12.5',
            '12,5' => '12.5',
            '42' => '42',
            '1,234' => '1.234', // ambigu: dibaca desimal, sama seperti ColumnProfiler::toNumber()
            'abc' => null,
            'NaN' => null,
            '' => null,
        ];

        foreach ($cases as $input => $expected) {
            $this->assertSame($expected, F::normalizeNumber((string) $input), "normalizeNumber('{$input}')");
        }
    }

    public function test_settle_forces_fixed_values_for_types_without_width_or_decimals(): void
    {
        $this->assertSame([10, 0], F::settle('date', 99, 5));
        $this->assertSame([255, 0], F::settle('string', 300, 3));
        $this->assertSame([16, 0], F::settle('restricted_numeric', 30, 3));
        $this->assertSame([8, 3], F::settle('numeric', 8, 3));
        $this->assertSame([40, 16], F::settle('numeric', 99, 99));
    }

    public function test_analysis_type_follows_type_and_scale(): void
    {
        $cases = [
            ['numeric', 'scale', 50, 100, 'numeric'],
            ['dollar', 'scale', 50, 100, 'numeric'],
            ['numeric', 'nominal', 2, 100, 'categorical'],
            ['comma', 'ordinal', 5, 100, 'categorical'],
            ['date', 'nominal', 5, 100, 'date'],
            ['string', 'nominal', 3, 100, 'categorical'],
            ['string', 'nominal', 100, 100, 'text'],
            ['string', 'nominal', 0, 0, 'text'],
            ['restricted_numeric', 'scale', 100, 100, 'numeric'],
            ['restricted_numeric', 'nominal', 100, 100, 'text'],
            ['numeric', 'scale', 0, 0, 'numeric'], // variabel baru yang masih kosong
        ];

        foreach ($cases as [$format, $scale, $unique, $nonMissing, $expected]) {
            $this->assertSame($expected, F::analysisType($format, $scale, $unique, $nonMissing), "{$format}/{$scale}");
        }
    }
}
