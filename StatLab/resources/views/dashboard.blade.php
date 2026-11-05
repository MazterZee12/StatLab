@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    <h3 class="mb-4">Dashboard</h3>

    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card shadow-sm"><div class="card-body">
                <div class="text-muted small">Total dataset</div>
                <div class="fs-3 fw-bold">{{ $datasetCount }}</div>
            </div></div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm"><div class="card-body">
                <div class="text-muted small">Total record</div>
                <div class="fs-3 fw-bold">{{ number_format($totalRecords) }}</div>
            </div></div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm"><div class="card-body">
                <div class="text-muted small">Total variabel</div>
                <div class="fs-3 fw-bold">{{ number_format($totalColumns) }}</div>
            </div></div>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header bg-white fw-semibold">Analisis terbaru</div>
        <div class="card-body">
            @forelse ($latestRuns as $run)
                <div class="d-flex justify-content-between border-bottom py-2">
                    <span>{{ $run->dataset->name }} · {{ $run->analysis_type }}</span>
                    <span class="text-muted small">{{ $run->created_at->format('d M Y H:i') }}</span>
                </div>
            @empty
                <p class="text-muted mb-0">Belum ada analisis.</p>
            @endforelse
        </div>
    </div>
@endsection