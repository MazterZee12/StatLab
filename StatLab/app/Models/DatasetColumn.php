<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DatasetColumn extends Model
{
    /** Tipe variabel (format tampilan), mengikuti Variable View di SPSS. */
    public const TYPES = [
        'numeric' => 'Numeric',
        'comma' => 'Comma',
        'dot' => 'Dot',
        'scientific' => 'Scientific notation',
        'date' => 'Date',
        'dollar' => 'Dollar',
        'custom_currency' => 'Custom currency',
        'string' => 'String',
        'restricted_numeric' => 'Restricted numeric (integer with leading zeros)',
    ];

    /** Contoh tampilan tiap tipe, dipakai sebagai petunjuk di halaman Atur variabel. */
    public const TYPE_EXAMPLES = [
        'numeric' => '1234.56',
        'comma' => '1,234.56',
        'dot' => '1.234,56',
        'scientific' => '1.23E+3',
        'date' => '31-12-2026',
        'dollar' => '$1,234.56',
        'custom_currency' => 'Rp 1.234,56',
        'string' => 'Teks bebas',
        'restricted_numeric' => '00123',
    ];

    public const SCALES = [
        'nominal' => 'Nominal',
        'scale' => 'Scale',
        'ordinal' => 'Ordinal',
    ];

    /** Peran variabel ala SPSS. Variabel baru otomatis berperan Input. */
    public const DEFAULT_ROLE = 'input';

    public const ROLES = [
        'input' => 'Input',
        'target' => 'Target',
        'both' => 'Both',
        'none' => 'None',
        'partition' => 'Partition',
        'split' => 'Split',
    ];

    /** Ikon (Bootstrap Icons) dan warna tiap peran, dipakai pada pilihan Peran. */
    public const ROLE_ICONS = [
        'input' => ['bi-arrow-down-right-circle-fill', '#1d4ed8'],
        'target' => ['bi-bullseye', '#dc2626'],
        'both' => ['bi-record-circle-fill', '#c2410c'],
        'none' => ['bi-slash-circle', '#dc2626'],
        'partition' => ['bi-grid-3x3-gap-fill', '#2563eb'],
        'split' => ['bi-layout-split', '#2563eb'],
    ];

    /** Cara analisis yang diturunkan dari tipe + skala (dipakai analyzer, filter, dan pembersihan). */
    public const ANALYSIS_TYPES = [
        'numeric' => 'Numerik',
        'categorical' => 'Kategorik',
        'date' => 'Tanggal',
        'text' => 'Teks',
    ];

    protected $fillable = [
        'dataset_id', 'position', 'source_index', 'cleaned_index', 'edited_index', 'column_name',
        'detected_type', 'format_type', 'width', 'decimals', 'currency_symbol',
        'assigned_type', 'measurement_scale', 'variable_role', 'missing_count', 'unique_count',
    ];

    public function dataset(): BelongsTo
    {
        return $this->belongsTo(Dataset::class);
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->format_type] ?? (string) $this->format_type;
    }
}
