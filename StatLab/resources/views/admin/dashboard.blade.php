@extends('layouts.admin')

@section('title', 'Ringkasan')

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3">Ringkasan sistem</h1>
        <p class="page-sub">Pantau pengguna, dataset, dan aktivitas seluruh researcher.</p>
    </div>

    <div class="row g-3 mb-4">
        @foreach ([
            ['Researcher', $researcherCount, 'bi-people', 'primary'],
            ['Total dataset', $datasetCount, 'bi-collection', 'info'],
            ['Sudah dibersihkan', $cleanedCount, 'bi-patch-check', 'success'],
            ['Total record', $totalRows, 'bi-list-ol', 'warning'],
        ] as [$label, $value, $icon, $color])
            <div class="col-6 col-xl-3">
                <div class="card stat-card accent h-100">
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

    <div class="row g-3 mb-3">
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center py-3">
                    <span class="fw-semibold">Dataset terbaru</span>
                    <a href="{{ route('admin.datasets.index') }}" class="small text-decoration-none">Lihat semua</a>
                </div>
                @forelse ($latestDatasets as $dataset)
                    <a href="{{ route('datasets.show', $dataset) }}"
                       class="d-flex justify-content-between align-items-center px-3 py-3 text-decoration-none text-body border-bottom">
                        <div class="overflow-hidden">
                            <div class="fw-medium text-truncate">{{ $dataset->name }}</div>
                            <div class="small text-secondary">
                                <i class="bi bi-person"></i> {{ $dataset->user->name }}
                                &middot; {{ number_format($dataset->total_rows) }} baris
                                &middot; {{ $dataset->created_at->diffForHumans() }}
                            </div>
                        </div>
                        <span class="badge text-bg-{{ $dataset->status_color }} ms-3">{{ $dataset->status_label }}</span>
                    </a>
                @empty
                    <div class="empty-state"><i class="bi bi-inbox"></i><p class="mt-2 mb-0">Belum ada dataset.</p></div>
                @endforelse
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center py-3">
                    <span class="fw-semibold">Researcher terbaru</span>
                    <a href="{{ route('admin.users.index') }}" class="small text-decoration-none">Kelola</a>
                </div>
                @forelse ($latestUsers as $user)
                    <div class="d-flex justify-content-between align-items-center px-3 py-3 border-bottom">
                        <div class="overflow-hidden">
                            <div class="fw-medium text-truncate">{{ $user->name }}</div>
                            <div class="small text-secondary text-truncate">{{ $user->email }}</div>
                        </div>
                        <a href="{{ route('admin.datasets.index', ['user' => $user->id]) }}" class="badge text-bg-light border text-decoration-none ms-3">
                            {{ $user->datasets_count }} dataset
                        </a>
                    </div>
                @empty
                    <div class="empty-state"><i class="bi bi-people"></i><p class="mt-2 mb-0">Belum ada researcher.</p></div>
                @endforelse
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center py-3">
            <span class="fw-semibold">Aktivitas terbaru</span>
            <span class="small text-secondary">Penyimpanan terpakai: <strong>{{ $storage }}</strong></span>
        </div>
        @forelse ($latestActivities as $activity)
            <div class="d-flex align-items-start gap-3 px-3 py-3 border-bottom">
                <span class="icon bg-soft-{{ $activity->color }} rounded-circle d-inline-flex align-items-center justify-content-center flex-shrink-0" style="width:34px;height:34px">
                    <i class="bi {{ $activity->icon }}"></i>
                </span>
                <div class="flex-grow-1 overflow-hidden">
                    <div><span class="fw-medium">{{ $activity->user->name }}</span> <span class="text-secondary">{{ Str::lower($activity->label) }}</span> <span class="fw-medium">{{ $activity->dataset_name }}</span></div>
                    @if ($activity->description) <div class="small text-secondary text-truncate">{{ $activity->description }}</div> @endif
                </div>
                <span class="small text-secondary text-nowrap">{{ $activity->created_at->diffForHumans() }}</span>
            </div>
        @empty
            <div class="empty-state"><i class="bi bi-activity"></i><p class="mt-2 mb-0">Belum ada aktivitas.</p></div>
        @endforelse
    </div>
@endsection
