@extends('layouts.app')

@section('title', $dataset->name)

@php
    $log = $dataset->cleaning_log;
    $options = $log['options'] ?? [];
    $cells = max(1, $dataset->total_rows * $dataset->total_columns);
    $missingPercent = round($missingCells / $cells * 100, 1);
    $columnList = $columns->values();
@endphp

@section('content')
    {{-- Header --}}
    <div class="mb-4">
        <a href="{{ route('datasets.index') }}" class="btn btn-light border btn-sm mb-3">
            <i class="bi bi-arrow-left me-1"></i> Kembali ke daftar dataset
        </a>

        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div class="min-w-0">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h1 class="page-title h3 mb-0">{{ $dataset->display_name }}</h1>
                    <span class="badge text-bg-{{ $dataset->status_color }}">{{ $dataset->status_label }}</span>
                </div>

                <ul class="list-unstyled d-flex flex-wrap gap-2 mt-3 mb-0 dataset-meta">
                    <li title="Nama file yang Anda unggah"><i class="bi bi-file-earmark-text"></i> {{ $dataset->original_filename }}</li>
                    <li><i class="bi bi-file-earmark-spreadsheet"></i> Jenis: {{ $dataset->format_label }}</li>
                    @if ($dataset->sheet_name)
                        <li><i class="bi bi-table"></i> Lembar: {{ $dataset->sheet_name }}</li>
                    @endif
                    <li><i class="bi bi-hdd"></i> Ukuran: {{ $dataset->formatted_size }}</li>
                    <li>
                        <i class="bi bi-clock"></i> Diunggah {{ $dataset->created_at->diffForHumans() }}
                        @if ($dataset->user) oleh {{ $dataset->user->name }} @endif
                    </li>
                </ul>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('datasets.analysis', $dataset) }}" class="btn btn-primary btn-sm">
                    <i class="bi bi-bar-chart-line me-1"></i> Dashboard analisis
                </a>
                @can('download', $dataset)
                <div class="dropdown">
                    <button class="btn btn-light border btn-sm dropdown-toggle" data-bs-toggle="dropdown">
                        <i class="bi bi-download me-1"></i> Unduh
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item" href="{{ route('datasets.download', $dataset) }}">File asli</a></li>
                        @if ($dataset->hasEdits())
                            <li><a class="dropdown-item" href="{{ route('datasets.download', [$dataset, 'version' => 'edited']) }}">Salinan hasil edit (CSV)</a></li>
                        @endif
                        @if ($dataset->isCleaned())
                            <li><a class="dropdown-item" href="{{ route('datasets.download', [$dataset, 'version' => 'cleaned']) }}">Hasil pembersihan (CSV)</a></li>
                        @endif
                    </ul>
                </div>
                @endcan
                @can('delete', $dataset)
                    <form method="POST" action="{{ route('datasets.destroy', $dataset) }}"
                          onsubmit="return confirm('Hapus dataset ini beserta file-nya? Tindakan ini tidak dapat dibatalkan.')">
                        @csrf
                        @method('DELETE')
                        <button class="btn btn-outline-danger btn-sm"><i class="bi bi-trash me-1"></i> Hapus</button>
                    </form>
                @endcan
            </div>
        </div>
    </div>

    {{-- Ringkasan --}}
    <div class="row g-3 mb-4">
        @foreach ([
            ['Baris', number_format($dataset->total_rows), 'bi-list-ol', 'primary'],
            ['Variabel', number_format($dataset->total_columns), 'bi-columns-gap', 'info'],
            ['Sel kosong', number_format($missingCells).' ('.$missingPercent.'%)', 'bi-exclamation-circle', $missingCells > 0 ? 'warning' : 'success'],
            ['Versi aktif', $dataset->version_label, 'bi-layers', 'success'],
        ] as [$label, $value, $icon, $color])
            <div class="col-6 col-xl-3">
                <div class="card stat-card h-100">
                    <div class="card-body d-flex align-items-center gap-3">
                        <span class="icon bg-soft-{{ $color }}"><i class="bi {{ $icon }}"></i></span>
                        <div>
                            <div class="text-secondary small">{{ $label }}</div>
                            <div class="fw-bold fs-5">{{ $value }}</div>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Tab --}}
    <div class="card">
        <div class="card-header pt-2 pb-0">
            <ul class="nav nav-tabs border-0" role="tablist">
                <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#pratinjau" type="button">Pratinjau data</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#variabel" type="button">Variabel</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#pembersihan" type="button">Pembersihan</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#riwayat" type="button">Riwayat</button></li>
            </ul>
        </div>

        <div class="tab-content">
            {{-- Pratinjau --}}
            <div class="tab-pane fade show active" id="pratinjau">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 px-3 py-2 border-bottom bg-light">
                    <span class="small text-secondary">
                        Ini cuplikan isi data Anda, persis seperti yang akan dipakai untuk analisis
                        ({{ $dataset->version_label }}). Geser tabel ke samping atau ke bawah untuk melihat semuanya.
                        @cannot('update', $dataset)
                            Anda hanya bisa melihat data ini, tidak bisa mengubahnya.
                        @endcannot
                    </span>
                    @can('update', $dataset)
                        <a href="{{ route('datasets.data', $dataset) }}" class="btn btn-warning btn-sm">
                            <i class="bi bi-pencil-square me-1"></i> Edit data
                        </a>
                    @endcan
                </div>
                @if ($previewError)
                    <div class="alert alert-danger m-3">{{ $previewError }}</div>
                @else
                    <div class="table-scroll">
                        <table class="table table-sm table-hover mb-0">
                            <thead>
                                <tr>
                                    <th class="rownum">#</th>
                                    @foreach ($headers as $header)
                                        <th>{{ $header }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($rows as $i => $row)
                                    <tr>
                                        <td class="rownum">{{ number_format($i + 1) }}</td>
                                        @foreach ($row as $c => $cell)
                                            @if ($cell === null || trim($cell) === '')
                                                <td class="text-secondary fst-italic">kosong</td>
                                            @else
                                                @php $shown = \App\Services\Dataset\VariableFormatter::display($cell, $columnList[$c] ?? new \stdClass); @endphp
                                                <td class="text-nowrap" @if ($shown !== trim($cell)) title="Nilai asli: {{ $cell }}" @endif>{{ \Illuminate\Support\Str::limit($shown, 60) }}</td>
                                            @endif
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @php
                        $firstRow = $previewTotal === 0 ? 0 : (($previewPage - 1) * $previewPerPage) + 1;
                        $lastRow = $firstRow === 0 ? 0 : $firstRow + count($rows) - 1;
                        $pageUrl = fn (int $n) => route('datasets.show', ['dataset' => $dataset, 'page' => $n]).'#pratinjau';
                        $winFrom = max(1, $previewPage - 2);
                        $winTo = min($previewPages, $previewPage + 2);
                    @endphp
                    <div class="px-3 py-2 border-top d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <span class="small text-secondary">
                            Menampilkan baris {{ number_format($firstRow) }}&ndash;{{ number_format($lastRow) }}
                            dari {{ number_format($previewTotal) }} baris
                            @if ($previewPages > 1) &middot; halaman {{ $previewPage }} dari {{ $previewPages }} @endif
                        </span>

                        @if ($previewPages > 1)
                            <nav aria-label="Halaman pratinjau">
                                <ul class="pagination pagination-sm mb-0">
                                    <li class="page-item {{ $previewPage <= 1 ? 'disabled' : '' }}"><a class="page-link" href="{{ $pageUrl(max(1, $previewPage - 1)) }}">&laquo;</a></li>
                                    @if ($winFrom > 1)
                                        <li class="page-item"><a class="page-link" href="{{ $pageUrl(1) }}">1</a></li>
                                        @if ($winFrom > 2) <li class="page-item disabled"><span class="page-link">&hellip;</span></li> @endif
                                    @endif
                                    @for ($n = $winFrom; $n <= $winTo; $n++)
                                        <li class="page-item {{ $n === $previewPage ? 'active' : '' }}"><a class="page-link" href="{{ $pageUrl($n) }}">{{ $n }}</a></li>
                                    @endfor
                                    @if ($winTo < $previewPages)
                                        @if ($winTo < $previewPages - 1) <li class="page-item disabled"><span class="page-link">&hellip;</span></li> @endif
                                        <li class="page-item"><a class="page-link" href="{{ $pageUrl($previewPages) }}">{{ $previewPages }}</a></li>
                                    @endif
                                    <li class="page-item {{ $previewPage >= $previewPages ? 'disabled' : '' }}"><a class="page-link" href="{{ $pageUrl(min($previewPages, $previewPage + 1)) }}">&raquo;</a></li>
                                </ul>
                            </nav>
                        @endif
                    </div>
                @endif
            </div>

            {{-- Variabel --}}
            <div class="tab-pane fade" id="variabel">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 px-3 py-2 border-bottom bg-light">
                    <span class="small text-secondary">
                        Daftar kolom pada data Anda beserta jenisnya (angka, teks, tanggal, dan lain-lain).
                        @can('update', $dataset)
                            Anda bisa mengganti nama, jenis, atau menambah dan menghapus kolom di sini.
                        @endcan
                    </span>
                    @can('update', $dataset)
                        <a href="{{ route('datasets.columns', $dataset) }}" class="btn btn-primary btn-sm"><i class="bi bi-sliders me-1"></i> Atur variabel</a>
                    @endcan
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Variabel</th>
                                <th>Tipe</th>
                                <th class="text-end">Lebar</th>
                                <th class="text-end">Desimal</th>
                                <th>Skala</th>
                                <th>Peran</th>
                                <th style="min-width:170px">Data kosong</th>
                                <th class="text-end">Nilai unik</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($columns as $column)
                                @php
                                    $pct = $dataset->total_rows > 0 ? round($column->missing_count / $dataset->total_rows * 100, 1) : 0;
                                    $limits = \App\Services\Dataset\VariableFormatter::limits($column->format_type);
                                @endphp
                                <tr>
                                    <td class="rownum">{{ $column->position }}</td>
                                    <td class="fw-medium">{{ $column->column_name }}</td>
                                    <td>
                                        <span class="badge bg-soft-primary">{{ \App\Models\DatasetColumn::TYPES[$column->format_type] ?? $column->format_type }}</span>
                                        @if ($column->format_type === 'custom_currency' && $column->currency_symbol)
                                            <span class="small text-secondary ms-1">({{ $column->currency_symbol }})</span>
                                        @endif
                                    </td>
                                    <td class="text-end text-secondary">{{ $limits['uses_width'] ? $column->width : '-' }}</td>
                                    <td class="text-end text-secondary">{{ $limits['uses_decimals'] ? $column->decimals : '-' }}</td>
                                    <td class="text-secondary">{{ \App\Models\DatasetColumn::SCALES[$column->measurement_scale] ?? '-' }}</td>
                                    <td class="text-secondary text-nowrap">
                                        @php $roleIcon = \App\Models\DatasetColumn::ROLE_ICONS[$column->variable_role] ?? null; @endphp
                                        @if ($roleIcon)
                                            <i class="bi {{ $roleIcon[0] }} me-1" style="color: {{ $roleIcon[1] }}"></i>
                                        @endif
                                        {{ \App\Models\DatasetColumn::ROLES[$column->variable_role] ?? '-' }}
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="progress flex-grow-1" style="height:6px">
                                                <div class="progress-bar {{ $pct > 20 ? 'bg-danger' : ($pct > 0 ? 'bg-warning' : 'bg-success') }}" style="width: {{ max($pct, $pct > 0 ? 3 : 0) }}%"></div>
                                            </div>
                                            <span class="small text-secondary text-nowrap">{{ $column->missing_count }} ({{ $pct }}%)</span>
                                        </div>
                                    </td>
                                    <td class="text-end">{{ number_format($column->unique_count) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Pembersihan --}}
            <div class="tab-pane fade" id="pembersihan">
                <div class="row g-0">
                    <div class="col-lg-7 p-4">
                        <h6 class="fw-semibold mb-1">Opsi pembersihan</h6>
                        <p class="small text-secondary">
                            @if ($dataset->hasEdits())
                                Pembersihan dimulai dari salinan hasil edit Anda (bukan dari hasil bersih sebelumnya), jadi aman diulang dengan opsi berbeda.
                                Perubahan yang dibuat langsung pada hasil bersih akan tergantikan.
                            @else
                                Pembersihan selalu dimulai dari file asli, jadi aman diulang dengan opsi berbeda.
                            @endif
                        </p>

                        @can('update', $dataset)
                        <form method="POST" action="{{ route('datasets.clean', $dataset) }}">
                            @csrf

                            <div class="d-grid gap-2 mb-4">
                                @foreach ([
                                    'trim_whitespace' => ['Rapikan spasi', 'Hapus spasi berlebih di awal, akhir, dan tengah teks.'],
                                    'remove_empty_rows' => ['Hapus baris kosong', 'Buang baris yang seluruh selnya kosong.'],
                                    'remove_duplicates' => ['Hapus baris duplikat', 'Pertahankan kemunculan pertama saja.'],
                                ] as $name => [$title, $hint])
                                    <label class="option-card d-flex gap-3 align-items-start">
                                        <input type="checkbox" class="form-check-input mt-1" name="{{ $name }}" value="1"
                                               @checked(old($name, $options[$name] ?? true))>
                                        <span>
                                            <span class="fw-medium d-block">{{ $title }}</span>
                                            <span class="small text-secondary">{{ $hint }}</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>

                            <div class="fw-medium mb-2">Penanganan data kosong</div>
                            <div class="d-grid gap-2 mb-3">
                                @foreach ([
                                    'keep' => ['Biarkan apa adanya', 'Tidak mengubah sel kosong.'],
                                    'drop_rows' => ['Hapus baris yang memiliki data kosong', 'Cocok bila data kosong sedikit.'],
                                    'fill' => ['Isi otomatis', 'Numerik: rata-rata/median. Kategorik, teks, tanggal: modus (nilai tersering).'],
                                ] as $value => [$title, $hint])
                                    <label class="option-card d-flex gap-3 align-items-start">
                                        <input type="radio" class="form-check-input mt-1" name="missing_strategy" value="{{ $value }}"
                                               @checked(old('missing_strategy', $options['missing_strategy'] ?? 'keep') === $value)>
                                        <span>
                                            <span class="fw-medium d-block">{{ $title }}</span>
                                            <span class="small text-secondary">{{ $hint }}</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>

                            <div class="mb-4" style="max-width: 280px">
                                <label for="numeric_fill" class="form-label small fw-medium">Pengisi kolom numerik</label>
                                <select id="numeric_fill" name="numeric_fill" class="form-select form-select-sm">
                                    <option value="mean" @selected(($options['numeric_fill'] ?? 'mean') === 'mean')>Rata-rata (mean)</option>
                                    <option value="median" @selected(($options['numeric_fill'] ?? 'mean') === 'median')>Median</option>
                                </select>
                            </div>

                            <button class="btn btn-primary"><i class="bi bi-magic me-1"></i> Jalankan pembersihan</button>
                        </form>
                        @else
                            <div class="alert alert-secondary small mb-0">
                                <i class="bi bi-eye me-1"></i> Mode pengawasan: hanya researcher pemilik dataset yang dapat menjalankan pembersihan.
                            </div>
                        @endcan
                    </div>

                    <div class="col-lg-5 p-4 border-start-lg bg-light" style="border-radius: 0 0 1rem 0">
                        <h6 class="fw-semibold mb-3">Hasil pembersihan terakhir</h6>

                        @if ($log)
                            <dl class="row small mb-0">
                                <dt class="col-7 fw-normal text-secondary">Waktu</dt><dd class="col-5 text-end">{{ \Illuminate\Support\Carbon::parse($log['cleaned_at'])->format('d M Y H:i') }}</dd>
                                <dt class="col-7 fw-normal text-secondary">Baris sebelum</dt><dd class="col-5 text-end">{{ number_format($log['rows_before']) }}</dd>
                                <dt class="col-7 fw-normal text-secondary">Baris sesudah</dt><dd class="col-5 text-end fw-semibold">{{ number_format($log['rows_after']) }}</dd>
                                <dt class="col-7 fw-normal text-secondary">Baris kosong dibuang</dt><dd class="col-5 text-end">{{ number_format($log['removed_empty_rows']) }}</dd>
                                <dt class="col-7 fw-normal text-secondary">Duplikat dibuang</dt><dd class="col-5 text-end">{{ number_format($log['removed_duplicates']) }}</dd>
                                <dt class="col-7 fw-normal text-secondary">Baris dibuang (data kosong)</dt><dd class="col-5 text-end">{{ number_format($log['dropped_missing_rows']) }}</dd>
                                <dt class="col-7 fw-normal text-secondary">Sel terisi otomatis</dt><dd class="col-5 text-end">{{ number_format($log['filled_cells']) }}</dd>
                                <dt class="col-7 fw-normal text-secondary">Sel kosong tersisa</dt><dd class="col-5 text-end">{{ number_format($log['remaining_missing_cells']) }}</dd>
                            </dl>

                            @if (! empty($log['filled_by_column']))
                                <hr>
                                <div class="small text-secondary mb-1">Sel terisi per variabel</div>
                                @foreach ($log['filled_by_column'] as $name => $count)
                                    <div class="d-flex justify-content-between small"><span>{{ $name }}</span><span class="fw-medium">{{ $count }}</span></div>
                                @endforeach
                            @endif

                            @can('download', $dataset)
                                <a href="{{ route('datasets.download', [$dataset, 'version' => 'cleaned']) }}" class="btn btn-outline-primary btn-sm mt-3">
                                    <i class="bi bi-download me-1"></i> Unduh hasil bersih
                                </a>
                            @endcan
                        @else
                            <div class="empty-state py-4">
                                <i class="bi bi-stars"></i>
                                <p class="mt-2 mb-0">Belum pernah dibersihkan.</p>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Riwayat dataset ini --}}
            <div class="tab-pane fade" id="riwayat">
                @forelse ($activities as $activity)
                    <div class="d-flex align-items-start gap-3 px-3 py-3 border-bottom">
                        <span class="bg-soft-{{ $activity->color }} rounded-circle d-inline-flex align-items-center justify-content-center flex-shrink-0" style="width:34px;height:34px">
                            <i class="bi {{ $activity->icon }}"></i>
                        </span>
                        <div class="flex-grow-1">
                            <div class="fw-medium">{{ $activity->label }}</div>
                            @if ($activity->description) <div class="small text-secondary">{{ $activity->description }}</div> @endif
                        </div>
                        <span class="small text-secondary text-nowrap">{{ $activity->created_at->format('d M Y H:i') }}</span>
                    </div>
                @empty
                    <div class="empty-state py-4"><i class="bi bi-clock-history"></i><p class="mt-2 mb-0">Belum ada riwayat.</p></div>
                @endforelse
            </div>
        </div>
    </div>
@endsection

@push('styles')
<style>
    .dataset-meta li { display: inline-flex; align-items: center; gap: .4rem; font-size: .85rem; color: #475569; background: #f1f5f9; border: 1px solid #e2e8f0; border-radius: 999px; padding: .25rem .75rem; max-width: 100%; overflow-wrap: anywhere; }
    .dataset-meta li i { color: #64748b; }
    @media (min-width: 992px) { .border-start-lg { border-left: 1px solid #e8eaf2; } }
</style>
@endpush

@push('scripts')
<script>
    // Buka tab sesuai #hash (mis. setelah simpan variabel atau pembersihan)
    (() => {
        const hash = window.location.hash;
        if (!hash) return;
        const trigger = document.querySelector(`[data-bs-target="${hash}"]`);
        if (trigger) bootstrap.Tab.getOrCreateInstance(trigger).show();
    })();
</script>
@endpush
