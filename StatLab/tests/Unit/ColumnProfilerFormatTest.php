<?php

namespace Tests\Unit\Dataset;

use App\Services\Dataset\ColumnProfiler;
use PHPUnit\Framework\TestCase;

class ColumnProfilerFormatTest extends TestCase
{
    /** @return array<string, array<string, mixed>> hasil profil, diindeks dengan nama kolom */
    private function profile(array $headers, array $rows): array
    {
        $byName = [];
        foreach ((new ColumnProfiler)->profile($headers, $rows) as $column) {
            $byName[$column['column_name']] = $column;
        }

        return $byName;
    }

    public function test_detects_format_width_decimals_and_scale(): void
    {
        $rows = [];
        foreach ([['L', '5', '2,45', '2026-10-19'], ['P', '12', '3,5', '2026-10-03'], ['L', '7', '-10,125', '2026-10-02'], ['P', '9', '3,17', '2026-10-10']] as $r) {
            $rows[] = $r;
        }

        $p = $this->profile(['jk', 'jam', 'ipk', 'tanggal'], $rows);

        $this->assertSame('string', $p['jk']['format_type']);
        $this->assertSame('nominal', $p['jk']['measurement_scale']);
        $this->assertSame('categorical', $p['jk']['assigned_type']);

        $this->assertSame(['numeric', 2, 0, 'scale', 'numeric'], [$p['jam']['format_type'], $p['jam']['width'], $p['jam']['decimals'], $p['jam']['measurement_scale'], $p['jam']['assigned_type']]);

        // -10,125 -> 3 desimal; lebar harus cukup untuk "-10.125" (7 karakter)
        $this->assertSame(['numeric', 7, 3], [$p['ipk']['format_type'], $p['ipk']['width'], $p['ipk']['decimals']]);

        $this->assertSame(['date', 10, 'date'], [$p['tanggal']['format_type'], $p['tanggal']['width'], $p['tanggal']['assigned_type']]);
    }

    public function test_numbers_with_leading_zeros_become_restricted_numeric(): void
    {
        $rows = [['007'], ['012'], ['007'], ['120']];

        $kode = $this->profile(['kode'], $rows)['kode'];

        $this->assertSame('restricted_numeric', $kode['format_type']);
        $this->assertSame(3, $kode['width']);
        $this->assertSame('nominal', $kode['measurement_scale']);
    }

    public function test_every_variable_remembers_its_source_column(): void
    {
        $p = $this->profile(['a', 'b'], [['1', 'x'], ['2', 'y']]);

        $this->assertSame(0, $p['a']['source_index']);
        $this->assertSame(1, $p['b']['source_index']);
    }
}
