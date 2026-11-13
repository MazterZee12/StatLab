<?php

namespace App\Http\Requests;

use App\Models\DatasetColumn;
use App\Services\Dataset\VariableFormatter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validasi Variable View. Kunci baris: id variabel lama (angka) atau "new_N" untuk variabel baru.
 * Baris yang ditandai hapus (columns[id][delete]=1) dikeluarkan lebih dulu agar tidak ikut divalidasi.
 */
class UpdateColumnsRequest extends FormRequest
{
    public const MAX_VARIABLES = 300;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $input = $this->input('columns');

        if (! is_array($input)) {
            return;
        }

        $kept = [];
        $deleted = [];

        foreach ($input as $key => $row) {
            if (! is_array($row)) {
                continue;
            }

            if (! empty($row['delete'])) {
                if (is_int($key)) {
                    $deleted[] = $key;
                }

                continue;
            }

            foreach (['column_name', 'currency_symbol'] as $field) {
                if (isset($row[$field]) && is_string($row[$field])) {
                    $row[$field] = trim($row[$field]);
                }
            }

            $kept[$key] = $row;
        }

        $this->merge(['columns' => $kept, 'deleted_ids' => $deleted]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'columns' => ['required', 'array', 'min:1', 'max:'.self::MAX_VARIABLES],
            'columns.*.column_name' => ['required', 'string', 'max:100'],
            'columns.*.format_type' => ['required', Rule::in(array_keys(DatasetColumn::TYPES))],
            'columns.*.width' => ['nullable', 'integer', 'min:1', 'max:255'],
            'columns.*.decimals' => ['nullable', 'integer', 'min:0', 'max:'.VariableFormatter::MAX_DECIMALS],
            'columns.*.currency_symbol' => ['nullable', 'string', 'max:10'],
            'columns.*.measurement_scale' => ['required', Rule::in(array_keys(DatasetColumn::SCALES))],
            'columns.*.variable_role' => ['required', Rule::in(array_keys(DatasetColumn::ROLES))],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'columns.required' => 'Dataset harus memiliki minimal satu variabel.',
            'columns.min' => 'Dataset harus memiliki minimal satu variabel.',
            'columns.max' => 'Jumlah variabel maksimal '.self::MAX_VARIABLES.'.',
            'columns.*.column_name.required' => 'Nama variabel tidak boleh kosong.',
            'columns.*.column_name.max' => 'Nama variabel maksimal 100 karakter.',
            'columns.*.format_type.required' => 'Tipe variabel wajib dipilih.',
            'columns.*.format_type.in' => 'Tipe variabel tidak dikenal.',
            'columns.*.width.integer' => 'Lebar harus berupa bilangan bulat.',
            'columns.*.width.min' => 'Lebar minimal 1.',
            'columns.*.width.max' => 'Lebar maksimal 255.',
            'columns.*.decimals.integer' => 'Desimal harus berupa bilangan bulat.',
            'columns.*.decimals.min' => 'Desimal tidak boleh negatif.',
            'columns.*.decimals.max' => 'Desimal maksimal '.VariableFormatter::MAX_DECIMALS.'.',
            'columns.*.currency_symbol.max' => 'Simbol mata uang maksimal 10 karakter.',
            'columns.*.measurement_scale.required' => 'Skala pengukuran wajib dipilih.',
            'columns.*.measurement_scale.in' => 'Skala pengukuran harus Nominal, Scale, atau Ordinal.',
            'columns.*.variable_role.in' => 'Peran harus Input, Target, Both, None, Partition, atau Split.',
        ];
    }

    /** @return array<int, \Closure> */
    public function after(): array
    {
        return [function (Validator $validator) {
            $columns = $this->input('columns');

            if (! is_array($columns)) {
                return;
            }

            $knownIds = $this->route('dataset')->columns()->pluck('id')->all();
            $names = [];

            foreach ($columns as $key => $row) {
                $isNew = is_string($key) && preg_match('/^new_\d+$/', $key) === 1;

                if (! $isNew && ! (is_int($key) && in_array($key, $knownIds, true))) {
                    $validator->errors()->add("columns.{$key}.column_name", 'Ada variabel yang tidak dikenali. Muat ulang halaman lalu coba lagi.');

                    continue;
                }

                $name = (string) ($row['column_name'] ?? '');

                if ($name !== '') {
                    $lower = mb_strtolower($name);

                    if (isset($names[$lower])) {
                        $validator->errors()->add("columns.{$key}.column_name", "Nama variabel \"{$name}\" dipakai lebih dari sekali. Nama harus unik.");
                    }

                    if (str_starts_with($lower, '__tmp_')) {
                        $validator->errors()->add("columns.{$key}.column_name", 'Nama variabel tidak boleh diawali "__tmp_".');
                    }

                    $names[$lower] = true;
                }

                $this->validateFormat($validator, $key, $name, $row);
            }
        }];
    }

    /** @param  array<string, mixed>  $row */
    private function validateFormat(Validator $validator, int|string $key, string $name, array $row): void
    {
        $type = $row['format_type'] ?? null;

        if (! is_string($type) || ! isset(DatasetColumn::TYPES[$type])) {
            return; // sudah ditangani aturan dasar
        }

        $label = $name !== '' ? "\"{$name}\"" : 'tanpa nama';
        $limits = VariableFormatter::limits($type);
        $width = isset($row['width']) && $row['width'] !== '' ? (int) $row['width'] : null;

        if ($limits['uses_width']) {
            if ($width === null) {
                $validator->errors()->add("columns.{$key}.width", "Lebar variabel {$label} wajib diisi.");
            } elseif ($width < $limits['min'] || $width > $limits['max']) {
                $validator->errors()->add("columns.{$key}.width", "Lebar variabel {$label} untuk tipe ".DatasetColumn::TYPES[$type]." harus antara {$limits['min']} dan {$limits['max']}.");
            }
        }

        if ($limits['uses_decimals'] && $width !== null) {
            $decimals = (int) ($row['decimals'] ?? 0);

            if ($decimals >= $width) {
                $validator->errors()->add("columns.{$key}.decimals", "Desimal variabel {$label} harus lebih kecil dari lebarnya ({$width}).");
            }
        }

        if ($type === 'custom_currency' && trim((string) ($row['currency_symbol'] ?? '')) === '') {
            $validator->errors()->add("columns.{$key}.currency_symbol", "Simbol mata uang variabel {$label} wajib diisi (mis. Rp).");
        }

        if ($type === 'string' && ($row['measurement_scale'] ?? null) === 'scale') {
            $validator->errors()->add("columns.{$key}.measurement_scale", "Variabel {$label} bertipe String, jadi skalanya harus Nominal atau Ordinal.");
        }
    }

    /**
     * Baris tervalidasi dengan urutan sama seperti di formulir (urutan = posisi variabel).
     *
     * @return array<int|string, array<string, mixed>>
     */
    public function orderedColumns(): array
    {
        $validated = $this->validated('columns');
        $ordered = [];

        foreach (array_keys($this->input('columns')) as $key) {
            if (isset($validated[$key])) {
                $ordered[$key] = $validated[$key];
            }
        }

        return $ordered;
    }

    /** @return array<int, int> */
    public function deletedIds(): array
    {
        return array_map('intval', (array) $this->input('deleted_ids', []));
    }
}
