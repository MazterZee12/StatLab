<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Activity extends Model
{
    public $timestamps = false;

    /** action => [label, ikon, warna] */
    public const ACTIONS = [
        'uploaded' => ['Mengunggah dataset', 'bi-cloud-arrow-up', 'primary'],
        'configured' => ['Mengatur variabel', 'bi-sliders', 'info'],
        'cleaned' => ['Membersihkan data', 'bi-magic', 'success'],
        'edited' => ['Mengedit data', 'bi-pencil-square', 'warning'],
        'exported' => ['Mengunduh hasil analisis', 'bi-file-earmark-excel', 'secondary'],
        'deleted' => ['Menghapus dataset', 'bi-trash', 'danger'],
    ];

    protected $fillable = ['user_id', 'dataset_id', 'dataset_name', 'action', 'description', 'meta', 'created_at'];

    protected $casts = [
        'meta' => 'array',
        'created_at' => 'datetime',
    ];

    public static function record(int $userId, string $action, Dataset $dataset, ?string $description = null, array $meta = []): self
    {
        return static::create([
            'user_id' => $userId,
            'dataset_id' => $dataset->id,
            'dataset_name' => $dataset->name,
            'action' => $action,
            'description' => $description,
            'meta' => $meta ?: null,
            'created_at' => now(),
        ]);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function dataset(): BelongsTo
    {
        return $this->belongsTo(Dataset::class);
    }

    public function getLabelAttribute(): string
    {
        return self::ACTIONS[$this->action][0] ?? $this->action;
    }

    public function getIconAttribute(): string
    {
        return self::ACTIONS[$this->action][1] ?? 'bi-dot';
    }

    public function getColorAttribute(): string
    {
        return self::ACTIONS[$this->action][2] ?? 'secondary';
    }
}
