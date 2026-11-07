<?php

namespace App\Services\Dataset;

use App\Models\DatasetColumn;
use Illuminate\Support\Collection;

/**
 * Menyaring baris dataset berdasarkan kolom kategorik (pilih nilai) dan kolom numerik (rentang min–maks).
 * Filter dari beberapa kolom digabung dengan AND.
 */
final class DatasetFilter
{
    public const MAX_FILTERS = 6;

    /**
     * Mengubah input query (?filters[0][column]=3&filters[0][values][]=A ...) menjadi spesifikasi bersih.
     * Kolom yang tidak dikenal atau tipenya tidak mendukung filter diabaikan.
     *
     * @param  Collection<int, DatasetColumn>  $columns
     * @return array<int, array{column_id: int, index: int, name: string, type: string, values?: array<int, string>, min?: ?float, max?: ?float}>
     */
    public function parse(mixed $input, Collection $columns): array
    {
        if (! is_array($input)) {
            return [];
        }

        $byId = $columns->keyBy('id');
        $specs = [];
        $used = [];

        foreach (array_slice($input, 0, self::MAX_FILTERS) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $column = $byId->get((int) ($item['column'] ?? 0));

            if ($column === null || isset($used[$column->id])) {
                continue;
            }

            $base = [
                'column_id' => $column->id,
                'index' => $column->position - 1,
                'name' => $column->column_name,
                'type' => $column->assigned_type,
            ];

            if ($column->assigned_type === 'categorical') {
                $values = collect(is_array($item['values'] ?? null) ? $item['values'] : [])
                    ->filter(fn ($v) => is_scalar($v) && (string) $v !== '')
                    ->map(fn ($v) => (string) $v)
                    ->unique()
                    ->values()
                    ->all();

                if ($values === []) {
                    continue;
                }

                $specs[] = $base + ['values' => $values];
            } elseif ($column->assigned_type === 'numeric') {
                $min = $this->number($item['min'] ?? null);
                $max = $this->number($item['max'] ?? null);

                if ($min === null && $max === null) {
                    continue;
                }

                $specs[] = $base + ['min' => $min, 'max' => $max];
            } else {
                continue;
            }

            $used[$column->id] = true;
        }

        return $specs;
    }

    /**
     * @param  array<int, array<int, string|null>>  $rows
     * @param  array<int, array<string, mixed>>  $specs  hasil parse()
     * @return array<int, array<int, string|null>>
     */
    public function apply(array $rows, array $specs): array
    {
        if ($specs === []) {
            return $rows;
        }

        return array_values(array_filter($rows, function (array $row) use ($specs) {
            foreach ($specs as $spec) {
                $cell = $row[$spec['index']] ?? null;

                if ($spec['type'] === 'categorical') {
                    if (ColumnProfiler::isMissing($cell) || ! in_array(trim((string) $cell), $spec['values'], true)) {
                        return false;
                    }

                    continue;
                }

                $number = ColumnProfiler::isMissing($cell) ? null : ColumnProfiler::toNumber($cell);

                if ($number === null
                    || ($spec['min'] !== null && $number < $spec['min'])
                    || ($spec['max'] !== null && $number > $spec['max'])) {
                    return false;
                }
            }

            return true;
        }));
    }

    /** Deskripsi filter yang terbaca manusia, untuk ditampilkan di laporan. */
    public function describe(array $specs): array
    {
        return array_map(function (array $s) {
            if ($s['type'] === 'categorical') {
                return $s['name'].' = '.implode(', ', $s['values']);
            }

            return $s['name'].' '.match (true) {
                $s['min'] !== null && $s['max'] !== null => 'antara '.StatisticsCalculator::format($s['min']).' dan '.StatisticsCalculator::format($s['max']),
                $s['min'] !== null => '≥ '.StatisticsCalculator::format($s['min']),
                default => '≤ '.StatisticsCalculator::format($s['max']),
            };
        }, $specs);
    }

    private function number(mixed $value): ?float
    {
        if (! is_scalar($value) || trim((string) $value) === '') {
            return null;
        }

        return ColumnProfiler::toNumber($value);
    }
}
