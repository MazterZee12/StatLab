<?php

namespace Tests\Unit\Dataset;

use App\Services\Dataset\ColumnProfiler;
use App\Services\Dataset\DataEditor;
use App\Services\Dataset\DatasetCleaner;
use App\Services\Dataset\DatasetLoader;
use App\Services\Dataset\DatasetReader;
use PHPUnit\Framework\TestCase;

class DataEditorTest extends TestCase
{
    private function editor(): DataEditor
    {
        return new DataEditor(new DatasetLoader(new DatasetReader), new DatasetCleaner, new ColumnProfiler);
    }

    private function column(string $format, int $width = 12): object
    {
        return (object) ['format_type' => $format, 'width' => $width];
    }

    public function test_empty_and_missing_markers_become_empty_cells(): void
    {
        foreach (['', '   ', 'NA', 'null', '-'] as $input) {
            $this->assertSame(['', null], $this->editor()->check($input, $this->column('numeric')), "input: '{$input}'");
            $this->assertSame(['', null], $this->editor()->check($input, $this->column('string')), "input: '{$input}'");
        }
    }

    public function test_numeric_values_are_normalized_and_invalid_ones_rejected(): void
    {
        $column = $this->column('numeric');

        $this->assertSame(['12.5', null], $this->editor()->check('12,5', $column));
        $this->assertSame(['1234.5', null], $this->editor()->check('1.234,5', $column));
        $this->assertSame(['-7', null], $this->editor()->check(' -7 ', $column));

        [$value, $error] = $this->editor()->check('abc', $column);
        $this->assertNull($value);
        $this->assertSame('Harus berupa angka.', $error);
    }

    public function test_currency_columns_accept_symbols(): void
    {
        $this->assertSame(['1234.5', null], $this->editor()->check('Rp 1.234,5', $this->column('custom_currency')));
        $this->assertSame(['1234.50', null], $this->editor()->check('$1,234.50', $this->column('dollar')));
    }

    public function test_dates_are_stored_as_iso_and_invalid_dates_rejected(): void
    {
        $column = $this->column('date', 10);

        $this->assertSame(['2026-12-31', null], $this->editor()->check('31/12/2026', $column));
        $this->assertSame(['2026-12-31', null], $this->editor()->check('2026-12-31', $column));
        $this->assertNull($this->editor()->check('31-02-2026', $column)[0]);
        $this->assertNull($this->editor()->check('kemarin', $column)[0]);
    }

    public function test_restricted_numeric_keeps_leading_zeros_and_respects_width(): void
    {
        $column = $this->column('restricted_numeric', 4);

        $this->assertSame(['0012', null], $this->editor()->check('0012', $column));
        $this->assertNull($this->editor()->check('12345', $column)[0]);
        $this->assertNull($this->editor()->check('12a', $column)[0]);
    }

    public function test_string_values_are_trimmed_and_length_limited(): void
    {
        $column = $this->column('string', 20);

        $this->assertSame(['halo dunia', null], $this->editor()->check('  halo dunia ', $column));
        $this->assertNull($this->editor()->check(str_repeat('a', DataEditor::MAX_CELL_LENGTH + 1), $column)[0]);
        $this->assertNull($this->editor()->check("a\0b", $column)[0]);
    }

    public function test_describe_summarizes_changes(): void
    {
        $text = DataEditor::describe([
            'updated_cells' => 12, 'filled_cells' => 3, 'deleted_rows' => 2, 'inserted_rows' => 1, 'rows_after' => 10,
        ]);

        $this->assertSame('12 sel diubah · 3 sel kosong terisi · 2 baris dihapus · 1 baris ditambah', $text);
        $this->assertSame('Tidak ada perubahan', DataEditor::describe([
            'updated_cells' => 0, 'filled_cells' => 0, 'deleted_rows' => 0, 'inserted_rows' => 0, 'rows_after' => 5,
        ]));
    }
}
