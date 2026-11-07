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

    public const ROLES = [
        'none' => 'Tidak ditentukan',
        'independent' => 'Variabel bebas (X)',
        'dependent' => 'Variabel terikat (Y)',
        'identifier' => 'Pengenal (ID)',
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
