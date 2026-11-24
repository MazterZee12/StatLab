{{-- Daftar variabel dengan kotak centang (pilihan banyak). $columns: koleksi DatasetColumn. --}}
@props([
    'name',
    'columns',
    'checked' => [],
    'label' => null,
    'dkey' => null,
    'suffix' => [],
])
@php $checked = array_map('intval', (array) $checked); @endphp

<div>
    @if ($label)
        <div class="form-label small mb-1">{{ $label }}</div>
    @endif
    <div class="border rounded-2 p-2" style="max-height: 11rem; overflow: auto" role="group" @if ($label) aria-label="{{ $label }}" @endif>
        @foreach ($columns as $c)
            <label class="form-check small mb-1 d-block">
                <input type="checkbox" class="form-check-input" name="{{ $name }}" value="{{ $c->id }}" form="analysis-form"
                       @if ($dkey) data-{{ $dkey }}="{{ $c->id }}" @endif
                       @checked(in_array((int) $c->id, $checked, true))>
                <span class="form-check-label">{{ $c->column_name }}@if (isset($suffix[(int) $c->id])) <span class="text-secondary">({{ $suffix[(int) $c->id] }})</span>@endif</span>
            </label>
        @endforeach
    </div>
</div>
