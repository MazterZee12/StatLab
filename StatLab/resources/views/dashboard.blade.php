@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="page-title h3">Halo, {{ Str::before(auth()->user()->name, ' ') }}</h1>
            <p class="page-sub">Ringkasan dataset dan aktivitas terbaru Anda.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('history.index') }}" class="btn btn-light border">
                <i class="bi bi-clock-history me-1"></i> Riwayat
            </a>
            <a href="{{ route('datasets.create') }}" class="btn btn-primary">
                <i class="bi bi-cloud-arrow-up me-1"></i> Unggah dataset
            </a>
        </div>
    </div>

    <div class="row g-3 mb-4">
        @foreach ([
            ['Total dataset', $datasetCount, 'bi-database', 'primary'],
            ['Sudah dibersihkan', $cleanedCount, 'bi-patch-check', 'success'],
            ['Total record', $totalRecords, 'bi-list-ol', 'info'],
            ['Total variabel', $totalColumns, 'bi-columns-gap', 'warning'],
        ] as [$label, $value, $icon, $color])
            <div class="col-6 col-xl-3">
                <div class="card stat-card h-100">
                    <div class="card-body d-flex align-items-center gap-3">
                        <span class="icon bg-soft-{{ $color }}"><i class="bi {{ $icon }}"></i></span>
                        <div>
                            <div class="text-secondary small">{{ $label }}</div>
                            <div class="value">{{ number_format($value) }}</div>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center py-3">
                    <span class="fw-semibold">Dataset terbaru</span>
                    <a href="{{ route('datasets.index') }}" class="small text-decoration-none">Lihat semua</a>
                </div>
                @forelse ($latestDatasets as $dataset)
                    <a href="{{ route('datasets.show', $dataset) }}"
                       class="d-flex justify-content-between align-items-center px-3 py-3 text-decoration-none text-body border-bottom">
                        <div class="overflow-hidden">
                            <div class="fw-medium text-truncate">{{ $dataset->name }}</div>
                            <div class="small text-secondary">
                                {{ number_format($dataset->total_rows) }} baris &middot; {{ $dataset->total_columns }} variabel
                                &middot; {{ $dataset->created_at->diffForHumans() }}
                            </div>
                        </div>
                        <span class="badge text-bg-{{ $dataset->status_color }} ms-3">{{ $dataset->status_label }}</span>
                    </a>
                @empty
                    <div class="empty-state">
                        <i class="bi bi-inbox"></i>
                        <p class="mt-2 mb-3">Belum ada dataset.</p>
                        <a href="{{ route('datasets.create') }}" class="btn btn-outline-primary btn-sm">Unggah dataset pertama</a>
                    </div>
                @endforelse
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center py-3">
                    <span class="fw-semibold">Riwayat terakhir</span>
                    <a href="{{ route('history.index') }}" class="small text-decoration-none">Lihat semua</a>
                </div>
                <div class="card-body">
                    @forelse ($latestActivities as $activity)
                        <div class="d-flex align-items-start gap-2 border-bottom py-2">
                            <span class="bg-soft-{{ $activity->color }} rounded-circle d-inline-flex align-items-center justify-content-center flex-shrink-0" style="width:28px;height:28px;font-size:.8rem">
                                <i class="bi {{ $activity->icon }}"></i>
                            </span>
                            <div class="flex-grow-1 overflow-hidden small">
                                <div class="text-truncate"><span class="fw-medium">{{ $activity->dataset_name }}</span></div>
                                <div class="text-secondary">{{ $activity->label }} &middot; {{ $activity->created_at->diffForHumans() }}</div>
                            </div>
                        </div>
                    @empty
                        <div class="empty-state py-4">
                            <i class="bi bi-clock-history"></i>
                            <p class="mt-2 mb-0">Belum ada riwayat.</p>
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
@endsection
