@extends('layouts.app')

@section('title', 'Atur Variabel - '.$dataset->name)

@section('content')
    <div class="mb-4">
        <a href="{{ route('datasets.show', $dataset) }}#variabel" class="text-decoration-none small"><i class="bi bi-arrow-left"></i> Kembali ke dataset</a>
        <h1 class="page-title h3 mt-1">Atur variabel</h1>
        <p class="page-sub">{{ $dataset->name }} &middot; {{ $columns->count() }} variabel. Tipe data sudah ditebak otomatis; koreksi bila perlu.</p>
    </div>

    @include('partials.errors')

    <form method="POST" action="{{ route('datasets.columns.update', $dataset) }}" class="card">
        @csrf
        @method('PUT')

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th style="width:48px">#</th>
                        <th>Variabel</th>
                        <th>Terdeteksi</th>
                        <th style="min-width:150px">Tipe data</th>
                        <th style="min-width:150px">Skala pengukuran</th>
                        <th style="min-width:190px">Peran</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($columns as $column)
                        <tr>
                            <td class="rownum">{{ $column->position }}</td>
                            <td class="fw-medium">{{ $column->column_name }}</td>
                            <td><span class="badge text-bg-light border">{{ $column->detected_type }}</span></td>
                            @foreach ([
                                'assigned_type' => \App\Models\DatasetColumn::TYPES,
                                'measurement_scale' => \App\Models\DatasetColumn::SCALES,
                                'variable_role' => \App\Models\DatasetColumn::ROLES,
                            ] as $field => $options)
                                <td>
                                    <select name="columns[{{ $column->id }}][{{ $field }}]" class="form-select form-select-sm">
                                        @foreach ($options as $value => $label)
                                            <option value="{{ $value }}" @selected(old("columns.{$column->id}.{$field}", $column->{$field}) === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="card-footer bg-white d-flex justify-content-end gap-2 py-3">
            <a href="{{ route('datasets.show', $dataset) }}#variabel" class="btn btn-light border">Batal</a>
            <button class="btn btn-primary px-4"><i class="bi bi-check2 me-1"></i> Simpan pengaturan</button>
        </div>
    </form>
@endsection
