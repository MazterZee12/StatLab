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
    <div class="page-head">
        <div>
            <h1 class="page-title">Jejak kerja</h1>
            <p class="page-sub">Catatan semua pengolahan data Anda, termasuk dataset yang sudah dihapus. Berguna untuk bagian metode penelitian.</p>
        </div>
    </div>

    <div class="ledger mb-4">
        @foreach ([
            ['Pernah diunggah', $summary['created'], 'dataset'],
            ['Masih tersedia', $summary['active'], 'dataset aktif'],
            ['Pernah dibersihkan', $summary['cleaned'], 'kali pembersihan'],
            ['Sudah dihapus', $summary['deleted'], 'dataset'],
        ] as [$label, $value, $hint])
            <div>
                <div class="k">{{ $label }}</div>
                <div class="v">{{ number_format($value) }}</div>
                <div class="h">{{ $hint }}</div>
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
            <h2 class="day-label">{{ $dayLabel($date) }}</h2>
            <div class="card mb-2">
                <div class="card-body py-2">
                    <ul class="timeline">
                        @foreach ($items as $activity)
                            <li>
                                <span class="pin bg-soft-{{ $activity->color }}"><i class="bi {{ $activity->icon }}"></i></span>
                                <div class="flex-grow-1 overflow-hidden">
                                    <div class="d-flex justify-content-between gap-2">
                                        <div class="fw-semibold">{{ $activity->label }}</div>
                                        <span class="small text-secondary text-nowrap" title="{{ $activity->created_at->format('d M Y H:i:s') }}">{{ $activity->created_at->format('H:i') }}</span>
                                    </div>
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
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endforeach

        @if ($activities->hasPages())
            <div class="mt-3">{{ $activities->links('pagination::bootstrap-5') }}</div>
        @endif
    @endif
@endsection
