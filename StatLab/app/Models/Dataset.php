<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Number;

class Dataset extends Model
{
    public const STATUS_LABELS = [
        'uploaded' => 'Terunggah',
        'configured' => 'Terkonfigurasi',
        'cleaned' => 'Sudah dibersihkan',
        'failed' => 'Gagal',
    ];

    public const STATUS_COLORS = [
        'uploaded' => 'secondary',
        'configured' => 'info',
        'cleaned' => 'success',
        'failed' => 'danger',
    ];

    protected $fillable = [
        'user_id', 'name', 'original_filename', 'stored_path', 'cleaned_path', 'edited_path',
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

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    public function analysisRuns(): HasMany
    {
        return $this->hasMany(AnalysisRun::class);
    }

    protected function statusLabel(): Attribute
    {
        return Attribute::get(fn () => self::STATUS_LABELS[$this->status] ?? ucfirst($this->status));
    }

    protected function statusColor(): Attribute
    {
        return Attribute::get(fn () => self::STATUS_COLORS[$this->status] ?? 'secondary');
    }

    protected function formattedSize(): Attribute
    {
        return Attribute::get(fn () => Number::fileSize((int) $this->file_size, precision: 1));
    }

    /** Nama versi data yang sedang dipakai (untuk tampilan). */
    protected function versionLabel(): Attribute
    {
        return Attribute::get(fn () => $this->isCleaned() ? 'Hasil bersih' : ($this->hasEdits() ? 'Hasil edit' : 'File asli'));
    }

    public function hasEdits(): bool
    {
        return filled($this->edited_path);
    }

    public function isCleaned(): bool
    {
        return $this->status === 'cleaned' && filled($this->cleaned_path);
    }
}
