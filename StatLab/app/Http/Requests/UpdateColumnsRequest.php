<?php

namespace App\Http\Requests;

use App\Models\DatasetColumn;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateColumnsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'columns' => ['required', 'array', 'min:1'],
            'columns.*.assigned_type' => ['required', Rule::in(array_keys(DatasetColumn::TYPES))],
            'columns.*.measurement_scale' => ['required', Rule::in(array_keys(DatasetColumn::SCALES))],
            'columns.*.variable_role' => ['required', Rule::in(array_keys(DatasetColumn::ROLES))],
        ];
    }
}
