{{-- Pilihan tunggal. $options: daftar pasangan [nilai, teks]. --}}
@props([
    'name',
    'options' => [],
    'selected' => null,
    'label' => null,
    'id' => null,
])
@php $id = $id ?? $name; @endphp

<div>
    @if ($label)
        <label class="form-label small mb-1" for="{{ $id }}">{{ $label }}</label>
    @endif
    <select id="{{ $id }}" name="{{ $name }}" form="analysis-form" class="form-select form-select-sm">
        @foreach ($options as [$value, $text])
            <option value="{{ $value }}" @selected((string) $selected === (string) $value)>{{ $text }}</option>
        @endforeach
    </select>
</div>
