@extends('layouts.app')

@section('title', 'Dashboard')

@php
    $firstName = Str::before(auth()->user()->name, ' ');
    $hour = now()->hour;
    $greeting = $hour < 11 ? 'Selamat pagi' : ($hour < 15 ? 'Selamat siang' : ($hour < 19 ? 'Selamat sore' : 'Selamat malam'));
    $nowStep = $datasetCount === 0 ? 1 : ($cleanedCount === 0 ? 3 : 4);
    $steps = [
        [1, 'Impor data', 'Unggah CSV atau Excel hasil penelitian.', $datasetCount > 0, route('datasets.create')],
        [2, 'Atur variabel', 'Tentukan tipe, skala, dan peran tiap variabel.', false, route('datasets.index')],
        [3, 'Bersihkan', 'Rapikan spasi, duplikat, dan data kosong.', $cleanedCount > 0, route('datasets.index')],
        [4, 'Analisis & tabel', 'Statistik deskriptif, grafik, dan kalimat hasil.', false, route('datasets.index')],
    ];
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1 class="page-title">{{ $greeting }}, {{ $firstName }}</h1>
            <p class="page-sub">
                @if ($datasetCount === 0)
                    Mulai dari data penelitian Anda. Setelah diunggah, StatLab menyiapkan statistik, grafik, dan tabel yang siap masuk naskah.
                @else
                    Anda punya {{ number_format($datasetCount) }} dataset. Lanjutkan pengolahan atau buka analisis untuk menyusun hasil naskah.
                @endif
            </p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('history.index') }}" class="btn btn-light">
                <i class="bi bi-journal-text me-1"></i> Jejak kerja
            </a>
            <a href="{{ route('datasets.create') }}" class="btn btn-primary">
                <i class="bi bi-cloud-arrow-up me-1"></i> Unggah dataset
            </a>
        </div>
    </div>

    {{-- Alur kerja --}}
    <div class="card mb-4">
        <div class="card-body p-4">
            <h2 class="section-title mb-3">Alur pengolahan data</h2>
            <ol class="pipeline">
                @foreach ($steps as [$no, $title, $desc, $done, $url])
                    <li class="{{ $done ? 'done' : '' }} {{ $nowStep === $no ? 'now' : '' }}">
                        <a href="{{ $url }}">
                            <span class="dot" aria-hidden="true"></span>
                            <span class="t">{{ $title }}@if ($done) <span class="visually-hidden">(selesai)</span>@endif</span>
                            <span class="d">{{ $desc }}</span>
                        </a>
                    </li>
                @endforeach
            </ol>
        </div>
    </div>

    {{-- Angka ringkas --}}
    <div class="ledger mb-4">
        @foreach ([
            ['Dataset', $datasetCount, 'file penelitian'],
            ['Sudah dibersihkan', $cleanedCount, 'siap dianalisis'],
            ['Total observasi', $totalRecords, 'baris data'],
            ['Total variabel', $totalColumns, 'kolom pada semua dataset'],
        ] as [$label, $value, $hint])
            <div>
                <div class="k">{{ $label }}</div>
                <div class="v">{{ number_format($value) }}</div>
                <div class="h">{{ $hint }}</div>
            </div>
        @endforeach
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center py-3">
                    <span class="section-title">Dataset terbaru</span>
                    <a href="{{ route('datasets.index') }}" class="small text-decoration-none">Lihat semua</a>
                </div>
                @forelse ($latestDatasets as $dataset)
                    <a href="{{ route('datasets.show', $dataset) }}" class="row-link">
                        <div class="overflow-hidden">
                            <div class="name text-truncate">{{ $dataset->name }}</div>
                            <div class="small text-secondary">
                                <span class="text-uppercase">{{ $dataset->file_format }}</span>
                                &middot; n = {{ number_format($dataset->total_rows) }}
                                &middot; {{ $dataset->total_columns }} variabel
                                &middot; {{ $dataset->created_at->diffForHumans() }}
                            </div>
                        </div>
                        <span class="badge text-bg-{{ $dataset->status_color }} flex-shrink-0">{{ $dataset->status_label }}</span>
                    </a>
                @empty
                    <div class="empty-state">
                        <i class="bi bi-inbox"></i>
                        <p class="mt-2 mb-3">Belum ada dataset. Unggah file pertama Anda untuk memulai.</p>
                        <a href="{{ route('datasets.create') }}" class="btn btn-primary btn-sm">Unggah dataset</a>
                    </div>
                @endforelse
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center py-3">
                    <span class="section-title">Jejak kerja terakhir</span>
                    <a href="{{ route('history.index') }}" class="small text-decoration-none">Lihat semua</a>
                </div>
                <div class="card-body">
                    @if ($latestActivities->isEmpty())
                        <div class="empty-state py-4">
                            <i class="bi bi-journal-text"></i>
                            <p class="mt-2 mb-0">Belum ada aktivitas.</p>
                        </div>
                    @else
                        <ul class="timeline compact">
                            @foreach ($latestActivities as $activity)
                                <li>
                                    <span class="pin bg-soft-{{ $activity->color }}"><i class="bi {{ $activity->icon }}"></i></span>
                                    <div class="overflow-hidden small">
                                        <div class="fw-semibold text-truncate">{{ $activity->dataset_name }}</div>
                                        <div class="text-secondary">{{ $activity->label }} &middot; {{ $activity->created_at->diffForHumans() }}</div>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
