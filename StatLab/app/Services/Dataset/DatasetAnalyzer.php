<?php

namespace App\Services\Dataset;

use Illuminate\Support\Collection;

/**
 * Menghitung seluruh isi dashboard analisis dari kolom + baris + pilihan pengguna.
 * Logika murni (tanpa Eloquent/HTTP/Storage) sehingga mudah diuji.
 */
final class DatasetAnalyzer
{
    private const PREVIEW_ROWS = 15;

    private const SCATTER_MAX_POINTS = 1500;

    private const FILTER_VALUES_MAX = 100;

    public function __construct(
        private readonly DatasetFilter $filter,
        private readonly StatisticsCalculator $calc,
    ) {}

    /**
     * @param  Collection<int, \App\Models\DatasetColumn>  $columns
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string|null>>  $allRows
     * @param  array<string, mixed>  $query  isi query string: filters, hist, cat, x, y
     * @return array<string, mixed>
     */
    public function analyze(Collection $columns, array $headers, array $allRows, array $query): array
    {
        $specs = $this->filter->parse($query['filters'] ?? null, $columns);
        $rows = $this->filter->apply($allRows, $specs);

        $numericColumns = $columns
            ->filter(fn ($c) => $c->assigned_type === 'numeric' && $c->variable_role !== 'none')
            ->values();
        $categoricalColumns = $columns->where('assigned_type', 'categorical')->values();

        // Statistik tiap kolom numerik (dihitung dari baris yang lolos filter).
        $series = [];
        $stats = [];
        foreach ($numericColumns as $column) {
            $series[$column->id] = $this->numbers($rows, $column->position - 1);
            $stats[] = ['column' => $column, 'stats' => $this->calc->describe($series[$column->id])];
        }

        // Pilihan grafik dari query string; nilai tidak valid jatuh ke default.
        $histColumn = $this->pick($query['hist'] ?? null, $numericColumns, 0);
        $catColumn = $this->pick($query['cat'] ?? null, $categoricalColumns, 0);
        $xColumn = $this->pick($query['x'] ?? null, $numericColumns, 0);
        $yColumn = $this->pick($query['y'] ?? null, $numericColumns, 1);
        if ($yColumn !== null && $xColumn !== null && $numericColumns->count() < 2) {
            $yColumn = null;
        }

        $charts = [
            'histogram' => $histColumn ? ['column' => $histColumn->column_name] + $this->calc->histogram($series[$histColumn->id]) : null,
            'category' => $catColumn ? [
                'column' => $catColumn->column_name,
                'items' => $this->calc->frequencies($this->labels($rows, $catColumn->position - 1)),
            ] : null,
            'scatter' => ($xColumn && $yColumn) ? $this->scatter($rows, $xColumn, $yColumn) : null,
        ];

        $focus = $histColumn
            ? collect($stats)->first(fn ($s) => $s['column']->id === $histColumn->id)['stats']
            : null;

        return [
            'headers' => $headers,
            'previewRows' => array_slice($rows, 0, self::PREVIEW_ROWS),
            'totalCount' => count($allRows),
            'filteredCount' => count($rows),
            'missingCells' => $this->countMissing($rows),
            'missingByColumn' => $this->missingByColumn($columns, $rows),
            'numericColumns' => $numericColumns,
            'categoricalColumns' => $categoricalColumns,
            'stats' => $stats,
            'focus' => $focus,
            'focusColumn' => $histColumn,
            'selected' => [
                'hist' => $histColumn?->id,
                'cat' => $catColumn?->id,
                'x' => $xColumn?->id,
                'y' => $yColumn?->id,
            ],
            'charts' => $charts,
            'filters' => $specs,
            'filterDescriptions' => $this->filter->describe($specs),
            'filterMeta' => $this->filterMeta($columns, $allRows),
            'filterInitial' => collect($specs)->map(fn ($s) => [
                'column' => $s['column_id'],
                'values' => $s['values'] ?? [],
                'min' => $s['min'] ?? null,
                'max' => $s['max'] ?? null,
            ])->values()->all(),
            'allRows' => $rows, // dipakai ekspor; tidak dikirim ke view
            'columns' => $columns,
        ];
    }

    /**
     * Memilih kolom dari query string; bila tidak valid pakai default urutan ke-$defaultIndex.
     * Untuk default, kolom bernama mirip pengenal (NIM, id, no, kode) dilewati agar grafik awal bermakna.
     */
    private function pick(mixed $requestedId, Collection $options, int $defaultIndex): mixed
    {
        $requested = $options->firstWhere('id', (int) $requestedId);
        if ($requested !== null) {
            return $requested;
        }

        $preferred = $options->reject(fn ($c) => ColumnProfiler::looksLikeIdentifierName($c->column_name))->values();

        return ($preferred->isNotEmpty() ? $preferred : $options)->get($defaultIndex);
    }

    /** @return array<int, float> */
    private function numbers(array $rows, int $index): array
    {
        $values = [];
        foreach ($rows as $row) {
            $cell = $row[$index] ?? null;
            if (ColumnProfiler::isMissing($cell)) {
                continue;
            }
            $number = ColumnProfiler::toNumber($cell);
            if ($number !== null) {
                $values[] = $number;
            }
        }

        return $values;
    }

    /** @return array<int, string> */
    public function labels(array $rows, int $index): array
    {
        $values = [];
        foreach ($rows as $row) {
            $cell = $row[$index] ?? null;
            if (! ColumnProfiler::isMissing($cell)) {
                $values[] = trim((string) $cell);
            }
        }

        return $values;
    }

    private function countMissing(array $rows): int
    {
        $missing = 0;
        foreach ($rows as $row) {
            foreach ($row as $cell) {
                if (ColumnProfiler::isMissing($cell)) {
                    $missing++;
                }
            }
        }

        return $missing;
    }

    /**
     * Jumlah sel kosong per kolom (hanya yang > 0), terurut dari terbanyak.
     *
     * @return array<string, int>
     */
    private function missingByColumn(Collection $columns, array $rows): array
    {
        $result = [];
        foreach ($columns as $column) {
            $index = $column->position - 1;
            $count = 0;
            foreach ($rows as $row) {
                if (ColumnProfiler::isMissing($row[$index] ?? null)) {
                    $count++;
                }
            }
            if ($count > 0) {
                $result[$column->column_name] = $count;
            }
        }
        arsort($result);

        return $result;
    }

    /** @return array{x: string, y: string, n: int, r: ?float, sampled: bool, points: array<int, array{x: float, y: float}>} */
    private function scatter(array $rows, $xColumn, $yColumn): array
    {
        $xs = [];
        $ys = [];
        foreach ($rows as $row) {
            $a = $row[$xColumn->position - 1] ?? null;
            $b = $row[$yColumn->position - 1] ?? null;
            if (ColumnProfiler::isMissing($a) || ColumnProfiler::isMissing($b)) {
                continue;
            }
            $x = ColumnProfiler::toNumber($a);
            $y = ColumnProfiler::toNumber($b);
            if ($x !== null && $y !== null) {
                $xs[] = $x;
                $ys[] = $y;
            }
        }

        $n = count($xs);
        $step = max(1, $n / self::SCATTER_MAX_POINTS);
        $points = [];
        for ($i = 0; $i < min($n, self::SCATTER_MAX_POINTS); $i++) {
            $k = (int) floor($i * $step);
            $points[] = ['x' => round($xs[$k], 4), 'y' => round($ys[$k], 4)];
        }

        return [
            'x' => $xColumn->column_name,
            'y' => $yColumn->column_name,
            'n' => $n,
            'r' => $this->calc->pearson($xs, $ys),
            'sampled' => $n > self::SCATTER_MAX_POINTS,
            'points' => $points,
        ];
    }

    /**
     * Bahan untuk panel filter: nilai yang tersedia per kolom kategorik, rentang per kolom numerik.
     * Dihitung dari data lengkap (bukan yang sudah difilter) supaya pilihan tidak menyusut sendiri.
     */
    private function filterMeta(Collection $columns, array $allRows): array
    {
        $meta = [];
        foreach ($columns as $column) {
            $index = $column->position - 1;

            if ($column->assigned_type === 'categorical') {
                $counts = array_count_values($this->labels($allRows, $index));
                arsort($counts);
                $meta[$column->id] = [
                    'name' => $column->column_name,
                    'type' => 'categorical',
                    'values' => array_map('strval', array_slice(array_keys($counts), 0, self::FILTER_VALUES_MAX)),
                    'truncated' => count($counts) > self::FILTER_VALUES_MAX,
                ];
            } elseif ($column->assigned_type === 'numeric') {
                $numbers = $this->numbers($allRows, $index);
                $meta[$column->id] = [
                    'name' => $column->column_name,
                    'type' => 'numeric',
                    'min' => $numbers ? min($numbers) : null,
                    'max' => $numbers ? max($numbers) : null,
                ];
            }
        }

        return $meta;
    }
}
