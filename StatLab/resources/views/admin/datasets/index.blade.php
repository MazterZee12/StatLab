@extends('layouts.admin')

@section('title', 'Semua dataset')

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3">Semua dataset</h1>
        <p class="page-sub">
            @if ($filterUser)
                Dataset milik <strong>{{ $filterUser->name }}</strong>.
                <a href="{{ route('admin.datasets.index') }}" class="text-decoration-none">Tampilkan semua</a>
            @else
                Dataset dari seluruh researcher. Admin dapat melihat, mengunduh, dan menghapus.
            @endif
        </p>
    </div>

    <form method="GET" class="row g-2 mb-3">
        @if ($filterUser) <input type="hidden" name="user" value="{{ $filterUser->id }}"> @endif
        <div class="col-md-6 col-lg-5">
            <div class="input-group">
                <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                <input type="text" name="q" value="{{ request('q') }}" class="form-control" placeholder="Cari dataset, file, atau nama pemilik...">
            </div>
        </div>
        <div class="col-md-3">
            <select name="status" class="form-select" onchange="this.form.submit()">
                <option value="">Semua status</option>
                @foreach (\App\Models\Dataset::STATUS_LABELS as $value => $label)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-auto d-flex gap-2">
            <button class="btn btn-outline-primary">Cari</button>
            @if (request()->hasAny(['q', 'status', 'user']))
                <a href="{{ route('admin.datasets.index') }}" class="btn btn-light border">Reset</a>
            @endif
        </div>
    </form>

    <div class="card">
        @if ($datasets->isEmpty())
            <div class="empty-state">
                <i class="bi bi-collection"></i>
                <p class="mt-2 mb-0">Tidak ada dataset yang cocok.</p>
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Dataset</th>
                            <th>Pemilik</th>
                            <th>Format</th>
                            <th class="text-end">Baris</th>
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
                                    <div class="small text-secondary text-truncate" style="max-width: 260px">{{ $dataset->original_filename }}</div>
                                </td>
                                <td class="small text-nowrap">
                                    <a href="{{ route('admin.datasets.index', ['user' => $dataset->user_id]) }}" class="text-decoration-none text-body">{{ $dataset->user->name }}</a>
                                </td>
                                <td><span class="badge text-bg-light border text-uppercase">{{ $dataset->file_format }}</span></td>
                                <td class="text-end">{{ number_format($dataset->total_rows) }}</td>
                                <td class="text-nowrap">{{ $dataset->formatted_size }}</td>
                                <td><span class="badge text-bg-{{ $dataset->status_color }}">{{ $dataset->status_label }}</span></td>
                                <td class="text-secondary small text-nowrap">{{ $dataset->created_at->format('d M Y') }}</td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('datasets.analysis', $dataset) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-bar-chart-line me-1"></i> Analisis</a>
                                    <a href="{{ route('datasets.show', $dataset) }}" class="btn btn-sm btn-light border">Lihat</a>
                                    <form method="POST" action="{{ route('datasets.destroy', $dataset) }}" class="d-inline"
                                          onsubmit="return confirm('Hapus dataset {{ e($dataset->name) }} milik {{ e($dataset->user->name) }}? Tindakan ini tidak dapat dibatalkan.')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                    </form>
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
