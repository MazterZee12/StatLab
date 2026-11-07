@extends('layouts.app')

@section('title', 'Dataset')

@php $filtered = request()->hasAny(['q', 'status']); @endphp

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="page-title h3">Dataset saya</h1>
            <p class="page-sub">Kelola data penelitian yang sudah Anda unggah.</p>
        </div>
        <a href="{{ route('datasets.create') }}" class="btn btn-primary">
            <i class="bi bi-cloud-arrow-up me-1"></i> Unggah dataset
        </a>
    </div>

    <form method="GET" class="row g-2 mb-3">
        <div class="col-md-6 col-lg-5">
            <div class="input-group">
                <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                <input type="text" name="q" value="{{ request('q') }}" class="form-control" placeholder="Cari nama dataset atau file...">
            </div>
        </div>
        <div class="col-md-3 col-lg-3">
            <select name="status" class="form-select" onchange="this.form.submit()">
                <option value="">Semua status</option>
                @foreach (\App\Models\Dataset::STATUS_LABELS as $value => $label)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-auto d-flex gap-2">
            <button class="btn btn-outline-primary">Cari</button>
            @if ($filtered)
                <a href="{{ route('datasets.index') }}" class="btn btn-light border">Reset</a>
            @endif
        </div>
    </form>

    <div class="card">
        @if ($datasets->isEmpty())
            <div class="empty-state">
                <i class="bi bi-database-add"></i>
                <p class="mt-2 mb-3">
                    {{ $filtered ? 'Tidak ada dataset yang cocok dengan pencarian.' : 'Belum ada dataset. Unggah file CSV atau Excel untuk memulai.' }}
                </p>
                @unless ($filtered)
                    <a href="{{ route('datasets.create') }}" class="btn btn-primary btn-sm">Unggah dataset</a>
                @endunless
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Nama</th>
                            <th>Format</th>
                            <th class="text-end">Baris</th>
                            <th class="text-end">Variabel</th>
                            <th>Ukuran</th>
                            <th>Status</th>
                            <th>Diunggah</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($datasets as $dataset)
                            <tr>
                                <td>
                                    <a href="{{ route('datasets.show', $dataset) }}" class="fw-medium text-decoration-none">{{ $dataset->name }}</a>
                                    <div class="small text-secondary text-truncate" style="max-width: 280px">{{ $dataset->original_filename }}</div>
                                </td>
                                <td><span class="badge text-bg-light border text-uppercase">{{ $dataset->file_format }}</span></td>
                                <td class="text-end">{{ number_format($dataset->total_rows) }}</td>
                                <td class="text-end">{{ $dataset->total_columns }}</td>
                                <td class="text-nowrap">{{ $dataset->formatted_size }}</td>
                                <td><span class="badge text-bg-{{ $dataset->status_color }}">{{ $dataset->status_label }}</span></td>
                                <td class="text-secondary small text-nowrap">{{ $dataset->created_at->format('d M Y') }}</td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('datasets.analysis', $dataset) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-bar-chart-line me-1"></i> Analisis</a>
                                    <a href="{{ route('datasets.show', $dataset) }}" class="btn btn-sm btn-light border">Buka</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($datasets->hasPages())
                <div class="card-footer bg-white border-top-0 pt-3">
                    {{ $datasets->links('pagination::bootstrap-5') }}
                </div>
            @endif
        @endif
    </div>
@endsection
