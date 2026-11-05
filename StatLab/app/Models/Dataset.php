<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dataset extends Model
{
    protected $fillable = [
        'user_id', 'name', 'original_filename', 'stored_path', 'cleaned_path',
        'file_format', 'sheet_name', 'encoding', 'delimiter', 'file_size',
        'total_rows', 'total_columns', 'status', 'cleaning_log',
    ];

    protected $casts = [
        'cleaning_log' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function columns(): HasMany
    {
        return $this->hasMany(DatasetColumn::class)->orderBy('position');
    }

    public function analysisRuns(): HasMany
    {
        return $this->hasMany(AnalysisRun::class);
    }
}   