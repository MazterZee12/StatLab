<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreDatasetRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Guest sudah dicegat middleware 'auth'; di sini hanya perlu role yang boleh mengunggah.
        return $this->user()?->can('create', \App\Models\Dataset::class) ?? false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:150'],
            'sheet_name' => ['nullable', 'string', 'max:100'],
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx,xls', 'max:20480'], // 20 MB
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'name' => 'nama dataset',
            'sheet_name' => 'nama sheet',
            'file' => 'file dataset',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'file.mimes' => 'Format file harus CSV, TXT, XLSX, atau XLS.',
            'file.max' => 'Ukuran file maksimal 20 MB.',
        ];
    }
}
