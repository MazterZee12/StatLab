{{--
    Satu baris Variable View. Dipakai untuk variabel yang sudah ada dan sebagai template baris baru (key "__KEY__").
    $row: key, is_new, deleted, detected_type, column_name, format_type, width, decimals, currency_symbol,
          measurement_scale, variable_role
--}}
@php
    $key = $row['key'];
    $field = "columns[{$key}]";
    $err = "columns.{$key}";
    $type = $row['format_type'];
    $limits = \App\Services\Dataset\VariableFormatter::limits($type);
    $isNew = $row['is_new'];
    $deleted = $row['deleted'];
@endphp
<tr class="var-row {{ $deleted ? 'is-deleted' : '' }} {{ $isNew ? 'is-new' : '' }}" data-key="{{ $key }}" data-new="{{ $isNew ? 1 : 0 }}" data-type="{{ $type }}">
    <td class="rownum text-center"><span class="row-number"></span></td>

    {{-- Nama --}}
    <td style="min-width: 190px">
        <input type="hidden" name="{{ $field }}[delete]" value="{{ $deleted ? 1 : 0 }}" class="js-delete-flag">
        <input type="text" name="{{ $field }}[column_name]" value="{{ $row['column_name'] }}" maxlength="100" required
               placeholder="Nama variabel" aria-label="Nama variabel" @disabled($deleted)
               class="form-control form-control-sm fw-medium js-name @error($err.'.column_name') is-invalid @enderror">
        @error($err.'.column_name')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror
        <div class="form-text mt-1">
            @if ($isNew)
                <span class="badge bg-soft-success">baru &middot; semua sel kosong</span>
            @elseif ($row['detected_type'])
                terdeteksi: {{ $row['detected_type'] }}
            @endif
        </div>
    </td>

    {{-- Tipe --}}
    <td style="min-width: 250px">
        <select name="{{ $field }}[format_type]" aria-label="Tipe" @disabled($deleted)
                class="form-select form-select-sm js-type @error($err.'.format_type') is-invalid @enderror">
            @foreach (\App\Models\DatasetColumn::TYPES as $value => $label)
                <option value="{{ $value }}" @selected($type === $value)>{{ $label }}</option>
            @endforeach
        </select>
        @error($err.'.format_type')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror
        <input type="text" name="{{ $field }}[currency_symbol]" value="{{ $row['currency_symbol'] }}" maxlength="10"
               placeholder="Simbol mata uang, mis. Rp" aria-label="Simbol mata uang" @disabled($deleted || $type !== 'custom_currency')
               class="form-control form-control-sm mt-1 js-symbol {{ $type === 'custom_currency' ? '' : 'd-none' }} @error($err.'.currency_symbol') is-invalid @enderror">
        @error($err.'.currency_symbol')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror
    </td>

    {{-- Lebar --}}
    <td style="width: 100px">
        <input type="number" name="{{ $field }}[width]" value="{{ $row['width'] }}" min="{{ $limits['min'] }}" max="{{ $limits['max'] }}"
               aria-label="Lebar" @readonly(! $limits['uses_width']) @disabled($deleted)
               class="form-control form-control-sm text-end js-width @error($err.'.width') is-invalid @enderror">
        @error($err.'.width')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror
    </td>

    {{-- Desimal --}}
    <td style="width: 100px">
        <input type="number" name="{{ $field }}[decimals]" value="{{ $row['decimals'] }}" min="0" max="{{ \App\Services\Dataset\VariableFormatter::MAX_DECIMALS }}"
               aria-label="Desimal" @readonly(! $limits['uses_decimals']) @disabled($deleted)
               class="form-control form-control-sm text-end js-decimals @error($err.'.decimals') is-invalid @enderror">
        @error($err.'.decimals')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror
    </td>

    {{-- Skala --}}
    <td style="min-width: 130px">
        <select name="{{ $field }}[measurement_scale]" aria-label="Skala" @disabled($deleted)
                class="form-select form-select-sm js-scale @error($err.'.measurement_scale') is-invalid @enderror">
            @foreach (\App\Models\DatasetColumn::SCALES as $value => $label)
                <option value="{{ $value }}" @selected($row['measurement_scale'] === $value) @disabled($type === 'string' && $value === 'scale')>{{ $label }}</option>
            @endforeach
        </select>
        @error($err.'.measurement_scale')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror
    </td>

    {{-- Peran --}}
    <td style="min-width: 130px">
        @php
            $roleKey = array_key_exists($row['variable_role'], \App\Models\DatasetColumn::ROLES) ? $row['variable_role'] : \App\Models\DatasetColumn::DEFAULT_ROLE;
        @endphp
        <input type="hidden" name="{{ $field }}[variable_role]" value="{{ $roleKey }}" class="js-role-value" @disabled($deleted)>
        <div class="dropdown">
            <button type="button" class="btn btn-sm w-100 dropdown-toggle role-toggle js-role-toggle @error($err.'.variable_role') border-danger @enderror"
                    data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-label="Peran" aria-expanded="false" @disabled($deleted)>
                <i class="bi {{ \App\Models\DatasetColumn::ROLE_ICONS[$roleKey][0] }} role-icon" style="color: {{ \App\Models\DatasetColumn::ROLE_ICONS[$roleKey][1] }}"></i>
                <span class="role-label flex-grow-1">{{ \App\Models\DatasetColumn::ROLES[$roleKey] }}</span>
            </button>
            <ul class="dropdown-menu role-menu">
                @foreach (\App\Models\DatasetColumn::ROLES as $value => $label)
                    <li>
                        <button type="button" class="dropdown-item js-role-item {{ $roleKey === $value ? 'active' : '' }}" data-value="{{ $value }}" data-label="{{ $label }}">
                            <i class="bi {{ \App\Models\DatasetColumn::ROLE_ICONS[$value][0] }} role-icon" style="color: {{ \App\Models\DatasetColumn::ROLE_ICONS[$value][1] }}"></i>
                            {{ $label }}
                        </button>
                    </li>
                @endforeach
            </ul>
        </div>
        @error($err.'.variable_role')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror
    </td>

    {{-- Hapus --}}
    <td class="text-end" style="width: 56px">
        <button type="button" class="btn btn-sm btn-outline-danger js-remove" title="{{ $deleted ? 'Batalkan hapus' : ($isNew ? 'Buang baris ini' : 'Hapus variabel') }}">
            <i class="bi {{ $deleted ? 'bi-arrow-counterclockwise' : 'bi-trash' }}"></i>
        </button>
    </td>
</tr>
