<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CleanDatasetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'trim_whitespace' => ['sometimes', 'boolean'],
            'remove_empty_rows' => ['sometimes', 'boolean'],
            'remove_duplicates' => ['sometimes', 'boolean'],
            'missing_strategy' => ['required', 'in:keep,drop_rows,fill'],
            'numeric_fill' => ['nullable', 'in:mean,median'],
        ];
    }

    /**
     * Opsi yang sudah dinormalisasi untuk DatasetCleaner.
     *
     * @return array{trim_whitespace: bool, remove_empty_rows: bool, remove_duplicates: bool, missing_strategy: string, numeric_fill: string}
     */
    public function options(): array
    {
        return [
            'trim_whitespace' => $this->boolean('trim_whitespace'),
            'remove_empty_rows' => $this->boolean('remove_empty_rows'),
            'remove_duplicates' => $this->boolean('remove_duplicates'),
            'missing_strategy' => $this->string('missing_strategy')->toString(),
            'numeric_fill' => $this->string('numeric_fill', 'mean')->toString() ?: 'mean',
        ];
    }
}
