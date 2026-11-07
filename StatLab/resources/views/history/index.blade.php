@extends('layouts.app')

@section('title', 'Riwayat')

@php
    use App\Models\Activity;
    $dayLabel = function (string $date) {
        $d = \Illuminate\Support\Carbon::parse($date);
        return $d->isToday() ? 'Hari ini' : ($d->isYesterday() ? 'Kemarin' : $d->format('d M Y'));
    };
@endphp

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3">Riwayat</h1>
        <p class="page-sub">Jejak semua dataset yang pernah Anda buat, termasuk yang sudah dihapus.</p>
    </div>

    <div class="row g-3 mb-4">
        @foreach ([
            ['Pernah diunggah', $summary['created'], 'bi-cloud-arrow-up', 'primary'],
            ['Masih tersedia', $summary['active'], 'bi-database-check', 'success'],
            ['Pernah dibersihkan', $summary['cleaned'], 'bi-magic', 'info'],
            ['Sudah dihapus', $summary['deleted'], 'bi-trash', 'warning'],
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

    <form method="GET" class="row g-2 mb-3">
        <div class="col-md-6 col-lg-5">
            <div class="input-group">
                <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                <input type="text" name="q" value="{{ request('q') }}" class="form-control" placeholder="Cari nama dataset...">
            </div>
        </div>
        <div class="col-md-3">
            <select name="action" class="form-select" onchange="this.form.submit()">
                <option value="">Semua aktivitas</option>
                @foreach (Activity::ACTIONS as $value => [$label])
                    <option value="{{ $value }}" @selected(request('action') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-auto d-flex gap-2">
            <button class="btn btn-outline-primary">Cari</button>
            @if (request()->hasAny(['q', 'action']))
                <a href="{{ route('history.index') }}" class="btn btn-light border">Reset</a>
            @endif
        </div>
    </form>

    @if ($activities->isEmpty())
        <div class="card">
            <div class="empty-state">
                <i class="bi bi-clock-history"></i>
                <p class="mt-2 mb-3">{{ request()->hasAny(['q', 'action']) ? 'Tidak ada riwayat yang cocok.' : 'Belum ada riwayat. Unggah dataset pertama Anda.' }}</p>
                @unless (request()->hasAny(['q', 'action']))
                    <a href="{{ route('datasets.create') }}" class="btn btn-primary btn-sm">Unggah dataset</a>
                @endunless
            </div>
        </div>
    @else
        @foreach ($grouped as $date => $items)
            <div class="text-secondary small fw-semibold text-uppercase mb-2 mt-3" style="letter-spacing:.06em">{{ $dayLabel($date) }}</div>
            <div class="card mb-2">
                @foreach ($items as $activity)
                    <div class="d-flex align-items-start gap-3 px-3 py-3 {{ ! $loop->last ? 'border-bottom' : '' }}">
                        <span class="bg-soft-{{ $activity->color }} rounded-circle d-inline-flex align-items-center justify-content-center flex-shrink-0" style="width:36px;height:36px">
                            <i class="bi {{ $activity->icon }}"></i>
                        </span>
                        <div class="flex-grow-1 overflow-hidden">
                            <div class="fw-medium">{{ $activity->label }}</div>
                            <div>
                                @if ($activity->dataset)
                                    <a href="{{ route('datasets.show', $activity->dataset_id) }}#riwayat" class="text-decoration-none">{{ $activity->dataset_name }}</a>
                                @else
                                    <span>{{ $activity->dataset_name }}</span>
                                    <span class="badge text-bg-light border ms-1">dihapus</span>
                                @endif
                            </div>
                            @if ($activity->description)
                                <div class="small text-secondary text-truncate">{{ $activity->description }}</div>
                            @endif
                        </div>
                        <span class="small text-secondary text-nowrap" title="{{ $activity->created_at->format('d M Y H:i:s') }}">{{ $activity->created_at->format('H:i') }}</span>
                    </div>
                @endforeach
            </div>
        @endforeach

        @if ($activities->hasPages())
            <div class="mt-3">{{ $activities->links('pagination::bootstrap-5') }}</div>
        @endif
    @endif
@endsection
