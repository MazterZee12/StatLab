@extends('layouts.app')

@section('title', 'Atur Variabel - '.$dataset->name)

@php
    $limitMap = collect(array_keys(\App\Models\DatasetColumn::TYPES))
        ->mapWithKeys(fn ($t) => [$t => \App\Services\Dataset\VariableFormatter::limits($t)])
        ->all();

    $blankRow = [
        'key' => '__KEY__', 'is_new' => true, 'deleted' => false, 'detected_type' => null,
        'column_name' => '', 'format_type' => 'numeric', 'width' => 12, 'decimals' => 2,
        'currency_symbol' => null, 'measurement_scale' => 'scale', 'variable_role' => \App\Models\DatasetColumn::DEFAULT_ROLE,
    ];
@endphp

@section('content')
    <div class="mb-4 head-block">
        <a href="{{ route('datasets.show', $dataset) }}#variabel" class="text-decoration-none small back-link"><i class="bi bi-arrow-left"></i> Kembali ke dataset</a>
        <h1 class="page-title h3 mt-1">Atur variabel</h1>
        <p class="page-sub">
            {{ $dataset->name }} &middot; <span id="variable-count">{{ count($rows) }}</span> variabel.
            Ubah nama, tipe, lebar, desimal, dan skala; hapus atau tambah variabel. File yang Anda unggah tidak berubah.
        </p>
    </div>

    @include('partials.errors')

    <form method="POST" action="{{ route('datasets.columns.update', $dataset) }}" class="card" id="variable-form">
        @csrf
        @method('PUT')

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th style="width:48px" class="text-center">#</th>
                        <th>Nama</th>
                        <th>Tipe</th>
                        <th class="text-end">Lebar</th>
                        <th class="text-end">Desimal</th>
                        <th>Skala</th>
                        <th>Peran</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody id="variable-rows">
                    @foreach ($rows as $row)
                        @include('datasets.partials.variable-row', ['row' => $row])
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="p-3 border-top">
            <button type="button" id="add-variable" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-plus-lg me-1"></i> Tambah variabel
            </button>
        </div>

        <details class="border-top">
            <summary class="px-3 py-3 small fw-medium" style="cursor:pointer"><i class="bi bi-info-circle me-1"></i> Panduan tipe, lebar, desimal, dan skala</summary>
            <div class="px-3 pb-3 small">
                <div class="table-responsive mb-3">
                    <table class="table table-sm mb-0" style="max-width: 640px">
                        <thead><tr><th>Tipe</th><th>Contoh tampilan</th></tr></thead>
                        <tbody>
                            @foreach (\App\Models\DatasetColumn::TYPES as $value => $label)
                                <tr><td>{{ $label }}</td><td class="font-monospace">{{ \App\Models\DatasetColumn::TYPE_EXAMPLES[$value] }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <ul class="text-secondary mb-0 ps-3">
                    <li class="mb-1"><strong>Lebar</strong>: jumlah karakter maksimum yang ditampilkan, termasuk tanda minus, titik/koma, dan simbol. Angka yang tidak muat tampil sebagai <span class="font-monospace">****</span> (nilai aslinya tetap ada); teks yang lebih panjang dari lebar dipotong saat ditampilkan.</li>
                    <li class="mb-1"><strong>Desimal</strong>: jumlah angka di belakang koma yang ditampilkan. Hanya mengatur tampilan, nilai di file tidak dibulatkan. Berlaku untuk Numeric, Comma, Dot, Scientific, Dollar, dan Custom currency.</li>
                    <li class="mb-1"><strong>Date</strong> selalu tampil <span class="font-monospace">dd-mm-yyyy</span> (lebar 10); tanggal <span class="font-monospace">31/12/2026</span> dibaca hari lebih dulu. <strong>Restricted numeric</strong> hanya untuk bilangan bulat tak negatif, ditampilkan dengan nol di depan sampai selebar Lebar (maks. 16).</li>
                    <li class="mb-1"><strong>Custom currency</strong> memakai simbol yang Anda isi dengan gaya angka Indonesia (<span class="font-monospace">Rp 1.234,56</span>).</li>
                    <li class="mb-1"><strong>Scale</strong> dianalisis sebagai angka (rata-rata, histogram, scatter, filter rentang). <strong>Nominal</strong> dan <strong>Ordinal</strong> dianalisis sebagai kategori (frekuensi, bar/pie chart, filter kategori). Tipe String tidak bisa berskala Scale.</li>
                    <li><strong>Variabel baru</strong> dibuat dengan semua sel kosong. <strong>Menghapus</strong> variabel hanya mengeluarkannya dari dataset ini; file unggahan asli tetap utuh dan bisa diunduh.</li>
                </ul>
            </div>
        </details>

        <div class="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
            <div class="small text-secondary" id="variable-summary" aria-live="polite"></div>
            <div class="d-flex gap-2">
                <a href="{{ route('datasets.show', $dataset) }}#variabel" class="btn btn-light border">Batal</a>
                <button class="btn btn-primary px-4" id="save-variables"><i class="bi bi-check2 me-1"></i> Simpan pengaturan</button>
            </div>
        </div>
    </form>

    <template id="variable-row-template">
        @include('datasets.partials.variable-row', ['row' => $blankRow])
    </template>
@endsection

@push('styles')
<style>
    .var-row.is-deleted td { background: #fff5f5; }
    .var-row.is-deleted .js-name { text-decoration: line-through; }
    .var-row.is-new td { background: #f6fef9; }
    .var-row input[readonly] { background-color: #f1f5f9; color: #64748b; }
    #variable-rows .form-text { min-height: 1.1rem; }
    .role-toggle { display: flex; align-items: center; gap: .4rem; text-align: left; background: #fff; border: 1px solid var(--bs-border-color, #dee2e6); }
    .role-toggle:disabled { opacity: .65; }
    /* Menu ringkas ala SPSS: lebar secukupnya, bukan selebar layar. */
    .role-menu { --bs-dropdown-min-width: 0; min-width: 0; width: 8.5rem; padding: .15rem 0; font-size: .8rem; border-radius: 3px; border: 1px solid #7a96b8; box-shadow: 0 2px 6px rgba(0,0,0,.18); }
    .role-menu .dropdown-item { display: flex; align-items: center; gap: .45rem; padding: .2rem .55rem; line-height: 1.3; }
    .role-menu .dropdown-item:hover, .role-menu .dropdown-item:focus { background: #fff0b8; color: inherit; }
    .role-menu .dropdown-item.active { background: #ffe38a; color: inherit; }
    .role-icon { width: 1rem; text-align: center; font-size: .9rem; }
</style>
@endpush

@push('scripts')
<script>
(() => {
    const LIMITS = @json($limitMap);
    const form = document.getElementById('variable-form');
    const body = document.getElementById('variable-rows');
    const template = document.getElementById('variable-row-template');
    const summary = document.getElementById('variable-summary');
    const countLabel = document.getElementById('variable-count');
    const saveButton = document.getElementById('save-variables');

    let newCounter = 0;
    body.querySelectorAll('tr[data-new="1"]').forEach((tr) => {
        const match = /^new_(\d+)$/.exec(tr.dataset.key);
        if (match) newCounter = Math.max(newCounter, Number(match[1]));
    });

    const $ = (tr, selector) => tr.querySelector(selector);
    const rows = () => Array.from(body.querySelectorAll('tr.var-row'));

    // Menyesuaikan isian satu baris dengan tipenya.
    function applyType(tr, fromUser) {
        const type = $(tr, '.js-type').value;
        const limit = LIMITS[type];
        const previous = tr.dataset.type;
        const width = $(tr, '.js-width');
        const decimals = $(tr, '.js-decimals');
        const symbol = $(tr, '.js-symbol');
        const scale = $(tr, '.js-scale');
        const deleted = tr.classList.contains('is-deleted');

        width.min = limit.min;
        width.max = limit.max;
        width.readOnly = !limit.uses_width;
        decimals.readOnly = !limit.uses_decimals;

        if (!limit.uses_width) {
            width.value = limit.default;
        } else if (fromUser && previous !== type
            && (previous === 'string' || type === 'string' || Number(width.value) > limit.max || Number(width.value) < limit.min)) {
            width.value = limit.default; // mis. dari String (255) ke angka, atau sebaliknya: hindari teks terpotong
        }
        if (!limit.uses_decimals) decimals.value = 0;

        const isCurrency = type === 'custom_currency';
        symbol.classList.toggle('d-none', !isCurrency);
        symbol.disabled = deleted || !isCurrency;

        scale.querySelector('option[value="scale"]').disabled = type === 'string';
        if (type === 'string' && scale.value === 'scale') scale.value = 'nominal';

        tr.dataset.type = type;
    }

    function refresh() {
        let kept = 0, added = 0, removed = 0;
        rows().forEach((tr) => {
            if (tr.classList.contains('is-deleted')) { removed++; return; }
            kept++;
            if (tr.dataset.new === '1') added++;
            $(tr, '.row-number').textContent = kept;
        });
        rows().filter((tr) => tr.classList.contains('is-deleted')).forEach((tr) => { $(tr, '.row-number').textContent = ''; });

        countLabel.textContent = kept;
        const parts = [`${kept} variabel`];
        if (added) parts.push(`${added} baru`);
        if (removed) parts.push(`${removed} akan dihapus`);
        summary.textContent = parts.join(' · ');
        summary.classList.toggle('text-danger', kept === 0);
        if (kept === 0) summary.textContent = 'Minimal harus ada satu variabel.';
        saveButton.disabled = kept === 0;
    }

    function toggleRemove(tr) {
        if (tr.dataset.new === '1') {
            tr.remove();
        } else {
            const deleted = tr.classList.toggle('is-deleted');
            $(tr, '.js-delete-flag').value = deleted ? 1 : 0;
            tr.querySelectorAll('input:not(.js-delete-flag), select, .js-role-toggle').forEach((el) => { el.disabled = deleted; });
            if (!deleted) applyType(tr, false);

            const button = $(tr, '.js-remove');
            button.title = deleted ? 'Batalkan hapus' : 'Hapus variabel';
            $(button, 'i').className = 'bi ' + (deleted ? 'bi-arrow-counterclockwise' : 'bi-trash');
        }
        refresh();
    }

    function uniqueName() {
        const used = new Set(rows().map((tr) => $(tr, '.js-name').value.trim().toLowerCase()));
        let n = rows().length + 1;
        while (used.has(`variabel_${n}`)) n++;
        return `variabel_${n}`;
    }

    body.addEventListener('change', (event) => {
        const tr = event.target.closest('tr.var-row');
        if (!tr) return;

        if (event.target.classList.contains('js-type')) {
            applyType(tr, true);
        } else if (event.target.classList.contains('js-decimals')) {
            // Lebar harus lebih besar dari desimal.
            const limit = LIMITS[$(tr, '.js-type').value];
            const width = $(tr, '.js-width');
            const decimals = Number(event.target.value) || 0;
            if (limit.uses_width && limit.uses_decimals && decimals >= Number(width.value)) {
                width.value = Math.min(limit.max, decimals + 1);
            }
        }
    });

    // Pilihan Peran (dropdown dengan ikon).
    body.addEventListener('click', (event) => {
        const item = event.target.closest('.js-role-item');
        if (!item) return;
        const tr = item.closest('tr.var-row');
        $(tr, '.js-role-value').value = item.dataset.value;
        const toggle = $(tr, '.js-role-toggle');
        $(toggle, '.role-icon').outerHTML = $(item, '.role-icon').outerHTML;
        $(toggle, '.role-label').textContent = item.dataset.label;
        tr.querySelectorAll('.js-role-item').forEach((el) => el.classList.toggle('active', el === item));
    });

    body.addEventListener('click', (event) => {
        const button = event.target.closest('.js-remove');
        if (button) toggleRemove(button.closest('tr.var-row'));
    });

    document.getElementById('add-variable').addEventListener('click', () => {
        newCounter++;
        const holder = document.createElement('tbody');
        holder.innerHTML = template.innerHTML.replaceAll('__KEY__', `new_${newCounter}`);
        const tr = holder.querySelector('tr.var-row');

        $(tr, '.js-name').value = uniqueName();
        body.appendChild(tr);
        applyType(tr, false);
        refresh();

        tr.scrollIntoView({ block: 'center', behavior: 'smooth' });
        $(tr, '.js-name').focus();
        $(tr, '.js-name').select();
    });

    form.addEventListener('submit', (event) => {
        const removed = rows().filter((tr) => tr.classList.contains('is-deleted')).length;
        if (removed > 0 && !confirm(`Hapus ${removed} variabel dari dataset ini?\n\nFile yang Anda unggah tidak berubah, tetapi variabel ini tidak akan muncul lagi di dataset.`)) {
            event.preventDefault();
        }
    });

    rows().forEach((tr) => applyType(tr, false));
    refresh();
})();
</script>
@endpush
