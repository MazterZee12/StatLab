<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DatasetColumn extends Model
{
    public const TYPES = [
        'numeric' => 'Numerik',
        'categorical' => 'Kategorik',
        'date' => 'Tanggal',
        'text' => 'Teks',
    ];

    public const SCALES = [
        'nominal' => 'Nominal',
        'ordinal' => 'Ordinal',
        'interval' => 'Interval',
        'ratio' => 'Rasio',
    ];

    public const ROLES = [
        'none' => 'Tidak ditentukan',
        'independent' => 'Variabel bebas (X)',
        'dependent' => 'Variabel terikat (Y)',
        'identifier' => 'Pengenal (ID)',
    ];

    protected $fillable = [
        'dataset_id', 'position', 'column_name', 'detected_type', 'assigned_type',
        'measurement_scale', 'variable_role', 'missing_count', 'unique_count',
    ];

    public function dataset(): BelongsTo
    {
        return $this->belongsTo(Dataset::class);
    }
}
