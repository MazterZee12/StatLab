<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DatasetColumn extends Model
{
    protected $fillable = [
        'dataset_id', 'position', 'column_name', 'detected_type', 'assigned_type',
        'measurement_scale', 'variable_role', 'missing_count', 'unique_count',
    ];

    public function dataset(): BelongsTo
    {
        return $this->belongsTo(Dataset::class);
    }
}