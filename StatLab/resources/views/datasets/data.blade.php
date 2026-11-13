@extends('layouts.app')

@section('title', 'Edit data - '.$dataset->name)

@php
    $totalRows = (int) $dataset->total_rows;
    $missingCells = (int) $columns->sum('missing_count');
    $cleanedActive = $dataset->isCleaned();
    $pageNumber = $page['page'] ?? 1;
    $pageCount = $page['pages'] ?? 1;
    $filteredTotal = $page['total'] ?? 0;

    $jsColumns = $columns->map(fn ($c) => [
        'name' => $c->column_name,
        'numeric' => \App\Services\Dataset\VariableFormatter::isNumericFamily($c->format_type) && $c->format_type !== 'restricted_numeric',
    ])->values();

    $urlFor = fn (int $n, bool $missing) => route('datasets.data', ['dataset' => $dataset, 'page' => $n] + ($missing ? ['missing' => 1] : []));
@endphp

@section('content')
    <div class="mb-3">
        <a href="{{ route('datasets.show', $dataset) }}#pratinjau" class="btn btn-light border btn-sm mb-3">
            <i class="bi bi-arrow-left me-1"></i> Kembali ke halaman dataset
        </a>

        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div>
                <h1 class="page-title h3 mb-1">Edit data</h1>
                <p class="page-sub mb-0">
                    {{ $dataset->name }} &middot; {{ number_format($totalRows) }} baris &middot; {{ $columns->count() }} variabel
                    &middot; <span class="{{ $missingCells > 0 ? 'text-warning-emphasis' : '' }}">{{ number_format($missingCells) }} sel kosong</span>
                </p>
            </div>

            <div class="d-flex flex-wrap gap-2 align-items-center">
                <span id="pendingBadge" class="badge text-bg-light border d-none"></span>
                <button type="button" id="btnDiscard" class="btn btn-light border btn-sm d-none">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Batalkan
                </button>
                <button type="button" id="btnSave" class="btn btn-primary btn-sm" disabled>
                    <i class="bi bi-check2-circle me-1"></i> <span>Simpan perubahan</span>
                </button>
            </div>
        </div>
    </div>

    <div id="alertBox" class="alert alert-danger d-none align-items-start gap-2" role="alert">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <div class="flex-grow-1">
            <div id="alertText"></div>
            <a id="alertReload" href="{{ url()->current() }}" class="d-none small">Muat ulang halaman</a>
        </div>
    </div>

    <div class="alert alert-light border small d-flex gap-2 align-items-start">
        <i class="bi bi-info-circle text-primary mt-1"></i>
        <div>
            <strong>Cara memakai</strong>
            <ul class="mb-2 mt-1 ps-3">
                <li><strong>Mengubah isi:</strong> klik kotak yang ingin diubah, lalu ketik nilai barunya.</li>
                <li><strong>Mengosongkan isi:</strong> hapus semua tulisan di kotak itu.</li>
                <li><strong>Melengkapi data yang bolong:</strong> kotak berwarna kuning berarti datanya masih kosong. Klik lalu isi saja.</li>
                <li><strong>Menambah baris:</strong> tekan <i class="bi bi-plus-lg"></i> untuk menyisipkan baris baru tepat di bawah baris itu.</li>
                <li><strong>Menghapus baris:</strong> tekan <i class="bi bi-trash"></i> untuk menandai baris yang tidak diperlukan. Baris baru benar-benar hilang setelah Anda menyimpan.</li>
                <li><strong>Menyimpan:</strong> semua perubahan baru dipakai setelah Anda menekan <strong>Simpan perubahan</strong>. Kalau berubah pikiran, tekan <strong>Batalkan</strong> (tombol ini muncul setelah ada yang Anda ubah).</li>
            </ul>
            <div class="text-secondary">
                Tenang, file asli yang Anda unggah tidak ikut berubah. Hasil edit disimpan sebagai salinan terpisah.
                @if ($cleanedActive)
                    Data ini sudah pernah dibersihkan, jadi hasil edit akan ditulis ke hasil pembersihan dan akan terganti bila Anda menjalankan pembersihan lagi.
                @endif
                Mau mengisi data kosong secara otomatis (pakai rata-rata, median, atau nilai yang paling sering muncul)? Gunakan tab <em>Pembersihan</em>.
            </div>
        </div>
    </div>

    @if ($error)
        <div class="alert alert-danger">{{ $error }}</div>
    @else
        <div class="card">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 py-2">
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <a href="{{ $urlFor(1, false) }}" class="btn btn-sm {{ $onlyMissing ? 'btn-light border' : 'btn-primary' }}">Semua baris</a>
                    <a href="{{ $urlFor(1, true) }}" class="btn btn-sm {{ $onlyMissing ? 'btn-warning' : 'btn-light border' }}">
                        <i class="bi bi-exclamation-circle me-1"></i> Hanya baris dengan sel kosong
                    </a>
                    <span class="small text-secondary">
                        @if ($onlyMissing)
                            {{ number_format($filteredTotal) }} baris memiliki sel kosong
                        @else
                            Halaman {{ $pageNumber }} dari {{ $pageCount }}
                        @endif
                    </span>
                </div>
                <button type="button" id="btnAddEnd" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-plus-lg me-1"></i> Tambah baris di akhir dataset
                </button>
            </div>

            <div class="table-scroll editor-scroll">
                <table class="table table-sm mb-0 editor-table" id="editorTable">
                    <thead>
                        <tr>
                            <th class="rownum">#</th>
                            <th class="row-actions"></th>
                            @foreach ($columns as $column)
                                <th>
                                    <div>{{ $column->column_name }}</div>
                                    <div class="fw-normal text-lowercase text-secondary" style="font-size:.7rem; letter-spacing:0">
                                        {{ \App\Models\DatasetColumn::TYPES[$column->format_type] ?? $column->format_type }}
                                        @if ($column->missing_count > 0)
                                            &middot; <span class="text-warning-emphasis">{{ number_format($column->missing_count) }} kosong</span>
                                        @endif
                                    </div>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody id="editorBody">
                        @forelse ($page['rows'] as $index => $row)
                            <tr data-row="{{ $index }}">
                                <td class="rownum">{{ number_format($index + 1) }}</td>
                                <td class="row-actions text-nowrap">
                                    <button type="button" class="btn btn-link btn-sm p-0 me-1 js-insert" title="Sisipkan baris baru di bawah"><i class="bi bi-plus-lg"></i></button>
                                    <button type="button" class="btn btn-link btn-sm p-0 text-danger js-delete" title="Hapus baris ini"><i class="bi bi-trash"></i></button>
                                </td>
                                @foreach ($columns as $c => $column)
                                    @php
                                        $raw = $row[$c] ?? null;
                                        $rawText = $raw === null ? '' : (string) $raw;
                                        $isMissing = \App\Services\Dataset\ColumnProfiler::isMissing($rawText);
                                        $shown = $isMissing ? $rawText : \App\Services\Dataset\VariableFormatter::display($rawText, $column);
                                        $numeric = \App\Services\Dataset\VariableFormatter::isNumericFamily($column->format_type) && $column->format_type !== 'restricted_numeric';
                                    @endphp
                                    <td class="cell {{ $isMissing ? 'cell-missing' : '' }}">
                                        <input type="text" autocomplete="off" spellcheck="false"
                                               class="cell-input {{ $numeric ? 'text-end' : '' }}"
                                               value="{{ $shown }}" placeholder="kosong"
                                               data-row="{{ $index }}" data-col="{{ $c }}"
                                               data-raw="{{ $rawText }}" data-display="{{ $shown }}"
                                               @if ($shown !== trim($rawText)) title="Nilai asli: {{ $rawText }}" @endif>
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr id="emptyRow">
                                <td colspan="{{ $columns->count() + 2 }}" class="text-center text-secondary py-5">
                                    @if ($onlyMissing)
                                        <i class="bi bi-check-circle text-success fs-3 d-block mb-1"></i>
                                        Tidak ada baris dengan sel kosong. Data sudah lengkap.
                                    @else
                                        Tidak ada baris.
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($pageCount > 1)
                @php
                    $from = max(1, $pageNumber - 2);
                    $to = min($pageCount, $pageNumber + 2);
                @endphp
                <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span class="small text-secondary">{{ $perPage }} baris per halaman &middot; {{ number_format($filteredTotal) }} baris{{ $onlyMissing ? ' (terfilter)' : '' }}</span>
                    <nav aria-label="Halaman data">
                        <ul class="pagination pagination-sm mb-0">
                            <li class="page-item {{ $pageNumber <= 1 ? 'disabled' : '' }}"><a class="page-link" href="{{ $urlFor(max(1, $pageNumber - 1), $onlyMissing) }}">&laquo;</a></li>
                            @if ($from > 1)
                                <li class="page-item"><a class="page-link" href="{{ $urlFor(1, $onlyMissing) }}">1</a></li>
                                @if ($from > 2) <li class="page-item disabled"><span class="page-link">&hellip;</span></li> @endif
                            @endif
                            @for ($n = $from; $n <= $to; $n++)
                                <li class="page-item {{ $n === $pageNumber ? 'active' : '' }}"><a class="page-link" href="{{ $urlFor($n, $onlyMissing) }}">{{ $n }}</a></li>
                            @endfor
                            @if ($to < $pageCount)
                                @if ($to < $pageCount - 1) <li class="page-item disabled"><span class="page-link">&hellip;</span></li> @endif
                                <li class="page-item"><a class="page-link" href="{{ $urlFor($pageCount, $onlyMissing) }}">{{ $pageCount }}</a></li>
                            @endif
                            <li class="page-item {{ $pageNumber >= $pageCount ? 'disabled' : '' }}"><a class="page-link" href="{{ $urlFor(min($pageCount, $pageNumber + 1), $onlyMissing) }}">&raquo;</a></li>
                        </ul>
                    </nav>
                </div>
            @endif
        </div>
    @endif
@endsection

@push('styles')
<style>
    .editor-scroll { max-height: calc(100vh - 360px); min-height: 320px; }
    .editor-table th, .editor-table td { vertical-align: middle; }
    .editor-table > :not(caption) > * > * { padding: .2rem .35rem; }
    .editor-table thead th { padding: .55rem .6rem; }
    .editor-table .row-actions { width: 1%; padding-left: .5rem; padding-right: .5rem; }
    .editor-table td.cell { min-width: 120px; padding: 0; }
    .cell-input { width: 100%; min-width: 110px; border: 1px solid transparent; background: transparent; padding: .35rem .5rem; font-size: .875rem; border-radius: .35rem; }
    .cell-input:hover { border-color: #cbd5e1; background: #fff; }
    .cell-input:focus { outline: 0; border-color: #2748e0; background: #fff; box-shadow: 0 0 0 .15rem rgba(39, 72, 224, .2); }
    .cell-input::placeholder { color: #94a3b8; font-style: italic; }
    td.cell-missing { background: #fef9c3; }
    td.cell-changed { background: #dbeafe; }
    td.cell-changed.cell-missing { background: #dbeafe; }
    .cell-input.is-invalid { border-color: #dc2626; background: #fee2e2; }
    tr.row-deleted td { background: #fee2e2 !important; }
    tr.row-deleted .cell-input { text-decoration: line-through; color: #94a3b8; pointer-events: none; }
    tr.row-new td { background: #dcfce7; }
    tr.row-new .cell-input { background: #f0fdf4; }
    tr.row-new .rownum { color: #16a34a; font-size: .7rem; font-weight: 600; white-space: nowrap; }
    .row-actions .btn-link { text-decoration: none; }
</style>
@endpush

@push('scripts')
<script>
(() => {
    const config = {
        url: @json(route('datasets.data.update', $dataset)),
        csrf: @json(csrf_token()),
        version: @json($version),
        totalRows: @json($totalRows),
        perPage: @json($perPage),
        onlyMissing: @json($onlyMissing),
        columns: @json($jsColumns),
        lastIndex: @json($totalRows - 1),
    };

    const body = document.getElementById('editorBody');
    if (!body) return;

    const btnSave = document.getElementById('btnSave');
    const btnDiscard = document.getElementById('btnDiscard');
    const badge = document.getElementById('pendingBadge');
    const alertBox = document.getElementById('alertBox');
    const alertText = document.getElementById('alertText');
    const alertReload = document.getElementById('alertReload');

    const pending = new Map();   // "row:col" -> nilai baru
    const deleted = new Set();   // nomor baris yang ditandai hapus
    let newCounter = 0;
    let saving = false;

    const keyOf = (input) => `${input.dataset.row}:${input.dataset.col}`;

    function showAlert(message, reloadLink = false) {
        alertText.textContent = message;
        alertReload.classList.toggle('d-none', !reloadLink);
        alertBox.classList.remove('d-none');
        alertBox.classList.add('d-flex');
        alertBox.scrollIntoView({behavior: 'smooth', block: 'nearest'});
    }

    function hideAlert() {
        alertBox.classList.add('d-none');
        alertBox.classList.remove('d-flex');
    }

    function newRows() {
        return [...body.querySelectorAll('tr.row-new')];
    }

    function refresh() {
        const total = pending.size + deleted.size + newRows().length;
        btnSave.disabled = saving || total === 0;
        // Tombol "Batalkan" baru muncul setelah ada yang diubah.
        btnDiscard.classList.toggle('d-none', total === 0);
        btnDiscard.disabled = saving;
        badge.classList.toggle('d-none', total === 0);
        badge.textContent = total + ' perubahan belum disimpan';
    }

    // ----------------------------------------------------------- Sel yang sudah ada
    body.addEventListener('focusin', (e) => {
        const input = e.target.closest('.cell-input[data-raw]');
        if (!input) return;
        const key = keyOf(input);
        input.value = pending.has(key) ? pending.get(key) : input.dataset.raw;
        input.select();
    });

    body.addEventListener('focusout', (e) => {
        const input = e.target.closest('.cell-input[data-raw]');
        if (!input) return;
        commit(input);
    });

    function commit(input) {
        const key = keyOf(input);
        const td = input.closest('td');
        input.classList.remove('is-invalid');
        input.removeAttribute('data-error');

        if (input.value.trim() === input.dataset.raw.trim()) {
            pending.delete(key);
            input.value = input.dataset.display;
            td.classList.remove('cell-changed');
        } else {
            pending.set(key, input.value);
            td.classList.add('cell-changed');
        }
        refresh();
    }

    body.addEventListener('keydown', (e) => {
        const input = e.target.closest('.cell-input');
        if (!input) return;

        if (e.key === 'Escape' && input.dataset.raw !== undefined) {
            // Kembalikan sel ke nilai aslinya.
            pending.delete(keyOf(input));
            input.value = input.dataset.raw;
            input.closest('td').classList.remove('cell-changed');
            input.blur();
            refresh();
            return;
        }

        if (e.key === 'Enter' || e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            const goUp = e.key === 'ArrowUp' || (e.key === 'Enter' && e.shiftKey);
            const cellIndex = input.closest('td').cellIndex;
            let tr = input.closest('tr');
            do {
                tr = goUp ? tr.previousElementSibling : tr.nextElementSibling;
            } while (tr && tr.classList.contains('row-deleted'));
            const next = tr && tr.cells[cellIndex] && tr.cells[cellIndex].querySelector('.cell-input');
            if (next) {
                e.preventDefault();
                next.focus();
            }
        }
    });

    // ----------------------------------------------------------- Hapus & sisipkan baris
    body.addEventListener('click', (e) => {
        const tr = e.target.closest('tr');
        if (!tr) return;

        if (e.target.closest('.js-delete')) {
            if (tr.classList.contains('row-new')) {
                tr.remove();
            } else {
                const row = Number(tr.dataset.row);
                const marked = !deleted.has(row);
                marked ? deleted.add(row) : deleted.delete(row);
                tr.classList.toggle('row-deleted', marked);
                const icon = tr.querySelector('.js-delete i');
                icon.className = marked ? 'bi bi-arrow-counterclockwise' : 'bi bi-trash';
                tr.querySelector('.js-delete').title = marked ? 'Batalkan penghapusan' : 'Hapus baris ini';
            }
            refresh();
            return;
        }

        if (e.target.closest('.js-insert')) {
            const after = tr.classList.contains('row-new') ? Number(tr.dataset.after) : Number(tr.dataset.row);
            // Letakkan setelah baris ini dan setelah baris-baru lain yang sudah ada di bawahnya.
            let anchor = tr;
            while (anchor.nextElementSibling && anchor.nextElementSibling.classList.contains('row-new')
                   && Number(anchor.nextElementSibling.dataset.after) === after) {
                anchor = anchor.nextElementSibling;
            }
            addNewRow(after, anchor);
        }
    });

    function addNewRow(after, anchor, label = 'baru') {
        document.getElementById('emptyRow')?.remove();

        const tr = document.createElement('tr');
        tr.className = 'row-new';
        tr.dataset.key = 'n' + (++newCounter);
        tr.dataset.after = String(after);

        const num = document.createElement('td');
        num.className = 'rownum';
        num.textContent = label;
        tr.appendChild(num);

        const actions = document.createElement('td');
        actions.className = 'row-actions text-nowrap';
        actions.innerHTML = '<button type="button" class="btn btn-link btn-sm p-0 me-1 js-insert" title="Sisipkan baris baru di bawah"><i class="bi bi-plus-lg"></i></button>'
            + '<button type="button" class="btn btn-link btn-sm p-0 text-danger js-delete" title="Buang baris baru ini"><i class="bi bi-x-lg"></i></button>';
        tr.appendChild(actions);

        config.columns.forEach((column, c) => {
            const td = document.createElement('td');
            td.className = 'cell';
            const input = document.createElement('input');
            input.type = 'text';
            input.autocomplete = 'off';
            input.spellcheck = false;
            input.placeholder = 'kosong';
            input.className = 'cell-input' + (column.numeric ? ' text-end' : '');
            input.dataset.col = String(c);
            input.addEventListener('input', () => { input.classList.remove('is-invalid'); refresh(); });
            td.appendChild(input);
            tr.appendChild(td);
        });

        if (anchor) {
            anchor.after(tr);
        } else {
            body.appendChild(tr);
        }

        tr.querySelector('.cell-input').focus();
        tr.scrollIntoView({block: 'nearest'});
        refresh();
    }

    document.getElementById('btnAddEnd').addEventListener('click', () => {
        // Selalu di akhir dataset; setelah disimpan, halaman terakhir ditampilkan.
        const existing = newRows().filter((r) => Number(r.dataset.after) === config.lastIndex);
        addNewRow(config.lastIndex, existing.length ? existing[existing.length - 1] : body.lastElementChild, 'baru (akhir)');
    });

    // ----------------------------------------------------------- Batalkan
    btnDiscard.addEventListener('click', () => {
        if (!confirm('Buang semua perubahan yang belum disimpan?')) return;
        window.location.reload();
    });

    // ----------------------------------------------------------- Simpan
    btnSave.addEventListener('click', async () => {
        if (saving) return;
        hideAlert();
        body.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));

        // Baris baru yang semua selnya kosong dibuang, tidak ikut disimpan.
        const inserts = [];
        let skipped = 0;
        newRows().forEach((tr) => {
            const values = {};
            let any = false;
            tr.querySelectorAll('.cell-input').forEach((input) => {
                const v = input.value.trim();
                if (v !== '') { values[input.dataset.col] = input.value; any = true; }
            });
            if (!any) { skipped++; tr.remove(); return; }
            inserts.push({key: tr.dataset.key, after: Number(tr.dataset.after), values});
        });

        const cells = [...pending.entries()].map(([key, value]) => {
            const [row, col] = key.split(':').map(Number);
            return {row, col, value};
        });

        if (!cells.length && !deleted.size && !inserts.length) {
            refresh();
            showAlert(skipped ? 'Baris baru yang kosong tidak disimpan. Isi minimal satu sel.' : 'Tidak ada perubahan untuk disimpan.');
            return;
        }

        if (deleted.size && !confirm(`Hapus ${deleted.size} baris? File asli tetap utuh, tetapi baris ini hilang dari versi data yang dipakai analisis.`)) {
            return;
        }

        saving = true;
        refresh();
        btnSave.querySelector('span').textContent = 'Menyimpan...';

        try {
            const response = await fetch(config.url, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': config.csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({version: config.version, cells, deleted_rows: [...deleted], inserts}),
            });

            const data = await response.json().catch(() => ({}));

            if (!response.ok) {
                markErrors(data.errors || {});
                showAlert(data.message || 'Perubahan gagal disimpan.', response.status === 409);
                return;
            }

            // Pesan berhasil sudah di-flash oleh server; muat ulang agar nomor baris dan statistik segar.
            pending.clear(); deleted.clear();
            newRows().forEach((r) => r.remove());
            window.removeEventListener('beforeunload', warnUnsaved);

            const rowsAfter = data.summary ? data.summary.rows_after : config.totalRows;
            const addedAtEnd = inserts.some((i) => i.after === config.lastIndex);
            const target = new URL(window.location.href);

            if (addedAtEnd && !config.onlyMissing) {
                target.searchParams.set('page', String(Math.max(1, Math.ceil(rowsAfter / config.perPage))));
            }
            window.location.assign(target.toString());
        } catch (err) {
            showAlert('Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.');
        } finally {
            saving = false;
            btnSave.querySelector('span').textContent = 'Simpan perubahan';
            refresh();
        }
    });

    function markErrors(errors) {
        let first = null;
        Object.entries(errors).forEach(([key, message]) => {
            const parts = key.split(':');
            let input = null;
            if (parts[0] === 'cell') {
                input = body.querySelector(`.cell-input[data-row="${parts[1]}"][data-col="${parts[2]}"]`);
            } else if (parts[0] === 'new') {
                const tr = body.querySelector(`tr.row-new[data-key="${parts[1]}"]`);
                input = tr && parts[2] !== undefined ? tr.querySelector(`.cell-input[data-col="${parts[2]}"]`) : null;
            }
            if (input) {
                input.classList.add('is-invalid');
                input.title = message;
                first = first || input;
            }
        });
        if (first) first.focus({preventScroll: false});
    }

    // ----------------------------------------------------------- Peringatan belum disimpan
    function warnUnsaved(e) {
        if (pending.size + deleted.size + newRows().length > 0) {
            e.preventDefault();
            e.returnValue = '';
        }
    }
    window.addEventListener('beforeunload', warnUnsaved);

    refresh();
})();
</script>
@endpush
