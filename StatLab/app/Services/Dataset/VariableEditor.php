<?php

namespace App\Services\Dataset;

use App\Models\Dataset;
use App\Models\DatasetColumn;
use Illuminate\Support\Facades\DB;

/**
 * Menyimpan hasil edit di Variable View: mengubah, menghapus, dan menambah variabel.
 * Seluruhnya dalam satu transaksi; file data di disk tidak disentuh.
 */
final class VariableEditor
{
    /**
     * @param  array<int|string, array<string, mixed>>  $rows  urut sesuai tampilan; kunci = id variabel lama atau "new_N"
     * @param  array<int, int>  $deletedIds
     * @return array{updated: int, added: int, deleted: int}
     */
    public function apply(Dataset $dataset, array $rows, array $deletedIds): array
    {
        return DB::transaction(function () use ($dataset, $rows, $deletedIds) {
            $existing = $dataset->columns()->get()->keyBy('id');

            $deleted = 0;
            foreach (array_unique($deletedIds) as $id) {
                if ($existing->has($id)) {
                    $existing->get($id)->delete();
                    $existing->forget($id);
                    $deleted++;
                }
            }

            // Fase 1: beri nama sementara pada variabel yang namanya berubah, agar tukar-nama
            // (A <-> B) tidak bentrok dengan aturan nama unik di database.
            foreach ($rows as $key => $row) {
                $column = is_int($key) ? $existing->get($key) : null;
                if ($column !== null && $column->column_name !== $row['column_name']) {
                    $column->forceFill(['column_name' => '__tmp_'.$column->id])->save();
                }
            }

            $totalRows = (int) $dataset->total_rows;
            $updated = 0;
            $added = 0;
            $position = 0;

            foreach ($rows as $key => $row) {
                $position++;
                $column = is_int($key) ? $existing->get($key) : null;

                [$width, $decimals] = VariableFormatter::settle(
                    $row['format_type'],
                    isset($row['width']) ? (int) $row['width'] : null,
                    isset($row['decimals']) ? (int) $row['decimals'] : null,
                );

                $attributes = [
                    'position' => $position,
                    'column_name' => $row['column_name'],
                    'format_type' => $row['format_type'],
                    'width' => $width,
                    'decimals' => $decimals,
                    'currency_symbol' => $row['format_type'] === 'custom_currency' ? $row['currency_symbol'] : null,
                    'measurement_scale' => $row['measurement_scale'],
                    'variable_role' => $row['variable_role'],
                ];

                if ($column === null) {
                    // Variabel baru: belum ada datanya, jadi semua sel kosong.
                    $attributes += [
                        'dataset_id' => $dataset->id,
                        'detected_type' => null,
                        'missing_count' => $totalRows,
                        'unique_count' => 0,
                    ];
                    $attributes['assigned_type'] = VariableFormatter::analysisType(
                        $row['format_type'], $row['measurement_scale'], 0, 0,
                    );

                    DatasetColumn::create($attributes);
                    $added++;

                    continue;
                }

                $attributes['assigned_type'] = VariableFormatter::analysisType(
                    $row['format_type'],
                    $row['measurement_scale'],
                    (int) $column->unique_count,
                    max(0, $totalRows - (int) $column->missing_count),
                );

                $column->forceFill($attributes)->save();
                $updated++;
            }

            $dataset->update([
                'total_columns' => $position,
                'status' => $dataset->status === 'uploaded' ? 'configured' : $dataset->status,
            ]);

            return ['updated' => $updated, 'added' => $added, 'deleted' => $deleted];
        });
    }
}
