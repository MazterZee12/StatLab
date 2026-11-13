<?php

namespace App\Http\Requests;

use App\Services\Dataset\UploadLimits;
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
            // Divalidasi lewat ekstensi (bukan 'mimes'): deteksi MIME PHP sering keliru untuk XLSX/XLS/CSV
            // (mis. XLSX terbaca sebagai application/zip). Isi file diperiksa lagi oleh DatasetReader.
            'file' => [
                'required',
                'file',
                'max:'.(UploadLimits::APP_MAX_MB * 1024), // 20 MB
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $extension = strtolower($value instanceof \Illuminate\Http\UploadedFile ? $value->getClientOriginalExtension() : '');

                    if (! in_array($extension, ['csv', 'txt', 'xlsx', 'xls'], true)) {
                        $fail('Format file harus CSV, TXT, XLSX, atau XLS.');
                    }
                },
            ],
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
        $limits = UploadLimits::current();

        return [
            'file.uploaded' => 'File gagal sampai ke server karena melebihi batas yang diizinkan PHP di server ini ('
                .$limits['effective_mb'].' MB, dari upload_max_filesize = '.$limits['php_upload_mb'].' MB dan post_max_size = '
                .$limits['php_post_mb'].' MB). Naikkan kedua nilai itu di php.ini (mis. 32M dan 40M), lalu restart server.',
            'file.max' => 'Ukuran file maksimal '.UploadLimits::APP_MAX_MB.' MB.',
        ];
    }
}
