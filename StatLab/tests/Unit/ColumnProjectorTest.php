<?php

namespace Tests\Unit\Dataset;

use App\Services\Dataset\ColumnProfiler;
use App\Services\Dataset\ColumnProjector;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

class ColumnProjectorTest extends TestCase
{
    private function column(int $position, ?int $source, ?int $cleaned, string $name, string $format = 'string', ?int $edited = null): object
    {
        return (object) [
            'position' => $position, 'source_index' => $source, 'cleaned_index' => $cleaned, 'edited_index' => $edited,
            'column_name' => $name, 'format_type' => $format,
        ];
    }

    public function test_unchanged_columns_reproduce_the_file(): void
    {
        $rows = [['1', 'a'], ['2', 'b']];
        $columns = new Collection([
            $this->column(1, 0, null, 'id', 'numeric'),
            $this->column(2, 1, null, 'nama'),
        ]);

        $result = (new ColumnProjector)->project($rows, $columns, ColumnProjector::FROM_SOURCE);

        $this->assertSame(['id', 'nama'], $result['headers']);
        $this->assertSame($rows, $result['rows']);
    }

    public function test_deleted_renamed_and_new_variables(): void
    {
        $rows = [['1', 'a', 'x'], ['2', 'b', 'y']];
        // variabel ke-2 dihapus, ke-3 diganti nama, lalu satu variabel baru ditambahkan
        $columns = new Collection([
            $this->column(1, 0, null, 'id'),
            $this->column(2, 2, null, 'RENAMED'),
            $this->column(3, null, null, 'baru', 'numeric'),
        ]);

        $result = (new ColumnProjector)->project($rows, $columns, ColumnProjector::FROM_SOURCE);

        $this->assertSame(['id', 'RENAMED', 'baru'], $result['headers']);
        $this->assertSame([['1', 'x', ''], ['2', 'y', '']], $result['rows']);
    }

    public function test_cleaned_file_uses_cleaned_index(): void
    {
        // File hasil bersih punya kolom [id, nama, x]. Setelah itu "id" dihapus dan satu variabel ditambah.
        $cleaned = [['1', 'a', 'x'], ['2', 'b', 'y']];
        $columns = new Collection([
            $this->column(1, 1, 1, 'nama'),
            $this->column(2, 2, 2, 'x'),
            $this->column(3, null, null, 'baru'),
        ]);

        $result = (new ColumnProjector)->project($cleaned, $columns, ColumnProjector::FROM_CLEANED);

        $this->assertSame([['a', 'x', ''], ['b', 'y', '']], $result['rows']);
    }

    public function test_formatted_numbers_are_normalized_but_restricted_numeric_is_kept(): void
    {
        $rows = [['$1,234.50', 'Rp 1.234,5', '007', '1,5'], ['$99', 'Rp 20', '012', '2,5']];
        $columns = new Collection([
            $this->column(1, 0, null, 'usd', 'dollar'),
            $this->column(2, 1, null, 'idr', 'custom_currency'),
            $this->column(3, 2, null, 'kode', 'restricted_numeric'),
            $this->column(4, 3, null, 'dec', 'numeric'),
        ]);

        $result = (new ColumnProjector)->project($rows, $columns, ColumnProjector::FROM_SOURCE);

        $this->assertSame(['1234.50', '99'], array_column($result['rows'], 0));
        $this->assertSame(['1234.5', '20'], array_column($result['rows'], 1));
        $this->assertSame(['007', '012'], array_column($result['rows'], 2));
        $this->assertSame(['1.5', '2.5'], array_column($result['rows'], 3));
        $this->assertSame(1234.5, ColumnProfiler::toNumber($result['rows'][0][0]));
    }

    public function test_edited_copy_uses_edited_index(): void
    {
        // Salinan hasil edit memuat seluruh variabel sesuai urutan saat disimpan; variabel yang ditambah setelahnya kosong.
        $edited = [['1', 'a'], ['2', 'b']];
        $columns = new Collection([
            $this->column(1, 0, null, 'id', 'numeric', 0),
            $this->column(2, 1, null, 'nama', 'string', 1),
            $this->column(3, null, null, 'baru', 'string', null),
        ]);

        $result = (new ColumnProjector)->project($edited, $columns, ColumnProjector::FROM_EDITED);

        $this->assertSame([['1', 'a', ''], ['2', 'b', '']], $result['rows']);
    }
}
