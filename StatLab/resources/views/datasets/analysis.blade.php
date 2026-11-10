@extends(auth()->user()->isAdmin() ? 'layouts.admin' : 'layouts.app')

@section('title', 'Analisis · '.$dataset->name)

@php
    $isAdminView = auth()->user()->isAdmin();
    $fmt = fn ($v, $d = 2) => \App\Services\Dataset\StatisticsCalculator::format($v, $d);
    $columnList = isset($columns) ? $columns->values() : collect();
@endphp

@section('content')
    {{-- Header --}}
    <div class="mb-4 head-block">
        <a href="{{ route('datasets.show', $dataset) }}" class="text-decoration-none small no-print back-link">
            <i class="bi bi-arrow-left"></i> Kembali ke dataset
        </a>

        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mt-1">
            <div>
                <h1 class="page-title h3">Analisis: {{ $dataset->name }}</h1>
                <p class="page-sub">
                    {{ $dataset->original_filename }}
                    &middot; versi {{ mb_strtolower($dataset->version_label) }}
                    <span class="print-only">&middot; dicetak {{ now()->format('d M Y H:i') }}</span>
                </p>
            </div>

            @unless ($error)
                <div class="d-flex flex-wrap gap-2 no-print">
                    <a href="{{ route('datasets.analysis.export', ['dataset' => $dataset] + request()->query()) }}" class="btn btn-primary btn-sm">
                        <i class="bi bi-file-earmark-excel me-1"></i> Unduh Excel
                    </a>
                    <button type="button" class="btn btn-light border btn-sm" onclick="window.print()">
                        <i class="bi bi-file-earmark-pdf me-1"></i> Simpan PDF
                    </button>
                </div>
            @endunless
        </div>
    </div>

    @if ($error)
        <div class="alert alert-danger">{{ $error }}</div>
    @else
        @php
            $hasNumeric = $numericColumns->isNotEmpty();
            $hasCategorical = $categoricalColumns->isNotEmpty();
            $filtered = $filterDescriptions !== [];
            $totalCells = max(1, $filteredCount * $dataset->total_columns);
        @endphp

        @if ($filtered)
            <p class="print-only small mb-3"><strong>Filter aktif:</strong> {{ implode('; ', $filterDescriptions) }}</p>
        @endif

        {{-- ====================================================== Filter --}}
        <form id="analysis-form" method="GET" action="{{ route('datasets.analysis', $dataset) }}"></form>

        <div class="card mb-4 no-print">
            <div class="card-header d-flex justify-content-between align-items-center py-3">
                <span class="fw-semibold"><i class="bi bi-funnel me-1"></i> Filter data</span>
                @if ($filtered)
                    <span class="badge bg-soft-primary">{{ count($filterDescriptions) }} filter aktif</span>
                @endif
            </div>
            <div class="card-body">
                @if (empty($filterMeta))
                    <p class="text-secondary small mb-0">
                        Belum ada variabel numerik atau kategorik yang bisa difilter.
                        @can('update', $dataset)
                            Atur tipe variabel di <a href="{{ route('datasets.columns', $dataset) }}">halaman Atur variabel</a>.
                        @endcan
                    </p>
                @else
                    <p class="small text-secondary">
                        Pilih kolom, lalu pilih kategori (untuk kolom kategorik) atau isi rentang nilai (untuk kolom numerik).
                        Beberapa filter digabung dengan <strong>DAN</strong>.
                    </p>
                    <div id="filter-rows"></div>
                    <div class="d-flex flex-wrap gap-2 mt-2">
                        <button type="button" id="add-filter" class="btn btn-outline-primary btn-sm">
                            <i class="bi bi-plus-lg me-1"></i> Tambah filter
                        </button>
                        <button type="submit" form="analysis-form" class="btn btn-primary btn-sm">
                            <i class="bi bi-check2 me-1"></i> Terapkan
                        </button>
                        @if ($filtered)
                            <a href="{{ route('datasets.analysis', $dataset) }}" class="btn btn-light border btn-sm">Reset filter</a>
                        @endif
                    </div>
                @endif
            </div>
        </div>

        @if ($filteredCount === 0)
            <div class="alert alert-warning">
                <i class="bi bi-exclamation-triangle me-1"></i>
                Tidak ada baris yang cocok dengan filter ini. Longgarkan filter lalu coba lagi.
            </div>
        @endif

        {{-- ================================================ Kartu ringkasan --}}
        <div class="row g-3 mb-4">
            @foreach ([
                ['Baris', number_format($filteredCount).($filtered ? ' / '.number_format($totalCount) : ''), $filtered ? 'dari total setelah filter' : 'seluruh data', 'bi-list-ol', 'primary'],
                ['Variabel', number_format($dataset->total_columns), 'kolom pada dataset', 'bi-columns-gap', 'info'],
                ['Numerik · Kategorik', $numericColumns->count().' · '.$categoricalColumns->count(), 'jenis variabel yang dianalisis', 'bi-123', 'success'],
                ['Sel kosong', number_format($missingCells), round($missingCells / $totalCells * 100, 1).'% dari seluruh sel', 'bi-exclamation-circle', $missingCells > 0 ? 'warning' : 'success'],
            ] as [$label, $value, $hint, $icon, $color])
                <div class="col-6 col-xl-3">
                    <div class="card stat-card h-100">
                        <div class="card-body d-flex align-items-center gap-3">
                            <span class="icon bg-soft-{{ $color }}"><i class="bi {{ $icon }}"></i></span>
                            <div class="overflow-hidden">
                                <div class="text-secondary small">{{ $label }}</div>
                                <div class="fw-bold fs-5 text-truncate">{{ $value }}</div>
                                <div class="text-secondary" style="font-size:.75rem">{{ $hint }}</div>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- ================================================== Statistik fokus --}}
        @if ($hasNumeric)
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <h2 class="h6 fw-semibold mb-0 section-title">Statistik variabel</h2>
                <select name="hist" form="analysis-form" class="form-select form-select-sm no-print" style="max-width:260px" onchange="this.form.submit()" aria-label="Variabel numerik">
                    @foreach ($numericColumns as $c)
                        <option value="{{ $c->id }}" @selected($selected['hist'] === $c->id)>{{ $c->column_name }}</option>
                    @endforeach
                </select>
                <span class="print-only fw-semibold">{{ $focusColumn->column_name }}</span>
            </div>

            <div class="row g-3 mb-4">
                @foreach ([
                    ['Mean (rata-rata)', $fmt($focus['mean'])],
                    ['Median', $fmt($focus['median'])],
                    ['Modus', $focus['modes'] === [] ? ($focus['n'] ? 'Tidak ada' : '-') : implode(', ', array_map(fn ($m) => $fmt($m), array_slice($focus['modes'], 0, 3))).(count($focus['modes']) > 3 ? ', …' : '')],
                    ['Std. deviasi', $fmt($focus['std_dev'], 3)],
                    ['Min', $fmt($focus['min'])],
                    ['Max', $fmt($focus['max'])],
                    ['Range', $fmt($focus['range'])],
                    ['Varians', $fmt($focus['variance'], 3)],
                ] as [$label, $value])
                    <div class="col-6 col-md-3">
                        <div class="card h-100">
                            <div class="card-body py-3">
                                <div class="text-secondary small">{{ $label }}</div>
                                <div class="fw-bold fs-4 text-truncate" title="{{ $value }}">{{ $value }}</div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        {{-- ============================================ Draf kalimat hasil --}}
        @if ($hasNumeric && ! $isAdminView && $focus['n'] > 0)
            @php
                $idn = fn ($v, $d = 2) => str_replace('.', ',', $fmt($v, $d));
                $scatter = $charts['scatter'] ?? null;
            @endphp
            <div class="draft-sheet mb-4" id="draft-sheet">
                <div class="label"><span class="chip">Draf</span> Kalimat hasil untuk naskah</div>
                <div id="draft-text">
                    <p>
                        Variabel <i>{{ $focusColumn->column_name }}</i> memiliki rata-rata <i>M</i> = {{ $idn($focus['mean']) }}
                        dengan simpangan baku <i>SD</i> = {{ $idn($focus['std_dev']) }} (<i>N</i> = {{ number_format($focus['n'], 0, ',', '.') }}).
                        Nilai terendah adalah {{ $idn($focus['min']) }} dan tertinggi {{ $idn($focus['max']) }}
                        (rentang {{ $idn($focus['range']) }}), dengan median {{ $idn($focus['median']) }}.
                        @if ($filtered) Analisis memakai data setelah penyaringan ({{ number_format($filteredCount, 0, ',', '.') }} dari {{ number_format($totalCount, 0, ',', '.') }} baris). @endif
                    </p>
                    @if ($scatter && $scatter['r'] !== null)
                        <p>
                            Korelasi Pearson antara <i>{{ $scatter['x'] }}</i> dan <i>{{ $scatter['y'] }}</i> sebesar
                            <i>r</i> = {{ $idn($scatter['r'], 3) }} (<i>n</i> = {{ number_format($scatter['n'], 0, ',', '.') }}).
                        </p>
                    @endif
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 mt-2 no-print">
                    <button type="button" class="btn btn-light btn-sm copy-btn" data-copy-text="#draft-text"><i class="bi bi-clipboard me-1"></i> Salin kalimat</button>
                    <span class="small text-secondary">Ini draf otomatis dari angka di layar. Periksa sebelum dipakai; belum memuat uji signifikansi.</span>
                </div>
            </div>
        @endif

        {{-- ======================================================= Grafik --}}
        <div class="row g-3 mb-4">
            {{-- Histogram --}}
            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header py-3 fw-semibold">@unless ($isAdminView)<span class="fig-no">Gambar 1.</span> @endunless<span class="fig-title">Histogram{{ $charts['histogram'] ? ': '.$charts['histogram']['column'] : '' }}</span></div>
                    <div class="card-body">
                        @if ($charts['histogram'] && $charts['histogram']['counts'])
                            <div class="chart-box"><canvas id="chart-hist"></canvas></div>
                        @else
                            <div class="empty-state py-4"><i class="bi bi-bar-chart"></i><p class="mt-2 mb-0">Butuh variabel numerik dengan data.</p></div>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Bar chart --}}
            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header py-3 d-flex justify-content-between align-items-center gap-2">
                        <span class="fw-semibold">@unless ($isAdminView)<span class="fig-no">Gambar 2.</span> @endunless<span class="fig-title">Diagram batang</span></span>
                        @if ($hasCategorical)
                            <select name="cat" form="analysis-form" class="form-select form-select-sm no-print" style="max-width:220px" onchange="this.form.submit()" aria-label="Variabel kategorik">
                                @foreach ($categoricalColumns as $c)
                                    <option value="{{ $c->id }}" @selected($selected['cat'] === $c->id)>{{ $c->column_name }}</option>
                                @endforeach
                            </select>
                            <span class="print-only">{{ $charts['category']['column'] }}</span>
                        @endif
                    </div>
                    <div class="card-body">
                        @if ($charts['category'] && $charts['category']['items'])
                            <div class="chart-box"><canvas id="chart-bar"></canvas></div>
                        @else
                            <div class="empty-state py-4"><i class="bi bi-bar-chart-steps"></i>
                                <p class="mt-2 mb-0">Belum ada variabel kategorik.
                                    @can('update', $dataset) Ubah tipe variabel di <a href="{{ route('datasets.columns', $dataset) }}">Atur variabel</a>. @endcan
                                </p>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Pie chart --}}
            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header py-3 fw-semibold">@unless ($isAdminView)<span class="fig-no">Gambar 3.</span> @endunless<span class="fig-title">Diagram lingkaran{{ $charts['category'] ? ': '.$charts['category']['column'] : '' }}</span></div>
                    <div class="card-body">
                        @if ($charts['category'] && $charts['category']['items'])
                            <div class="chart-box"><canvas id="chart-pie"></canvas></div>
                        @else
                            <div class="empty-state py-4"><i class="bi bi-pie-chart"></i><p class="mt-2 mb-0">Butuh variabel kategorik.</p></div>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Scatter plot --}}
            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <span class="fw-semibold">@unless ($isAdminView)<span class="fig-no">Gambar 4.</span> @endunless<span class="fig-title">Diagram pencar</span></span>
                        @if ($numericColumns->count() >= 2)
                            <span class="d-flex align-items-center gap-1 no-print">
                                <select name="x" form="analysis-form" class="form-select form-select-sm" style="max-width:150px" onchange="this.form.submit()" aria-label="Sumbu X">
                                    @foreach ($numericColumns as $c)
                                        <option value="{{ $c->id }}" @selected($selected['x'] === $c->id)>{{ $c->column_name }}</option>
                                    @endforeach
                                </select>
                                <span class="small text-secondary">vs</span>
                                <select name="y" form="analysis-form" class="form-select form-select-sm" style="max-width:150px" onchange="this.form.submit()" aria-label="Sumbu Y">
                                    @foreach ($numericColumns as $c)
                                        <option value="{{ $c->id }}" @selected($selected['y'] === $c->id)>{{ $c->column_name }}</option>
                                    @endforeach
                                </select>
                            </span>
                        @endif
                    </div>
                    <div class="card-body">
                        @if ($charts['scatter'] && $charts['scatter']['points'])
                            <div class="chart-box"><canvas id="chart-scatter"></canvas></div>
                            <div class="small text-secondary mt-2">
                                {{ $charts['scatter']['x'] }} vs {{ $charts['scatter']['y'] }} &middot; n = {{ number_format($charts['scatter']['n']) }}
                                @if ($charts['scatter']['r'] !== null) &middot; korelasi Pearson r = <strong>{{ $fmt($charts['scatter']['r'], 3) }}</strong> @endif
                                @if ($charts['scatter']['sampled']) &middot; titik ditampilkan sebagai sampel ({{ number_format(count($charts['scatter']['points'])) }}), r dihitung dari semua data @endif
                            </div>
                        @else
                            <div class="empty-state py-4"><i class="bi bi-graph-up"></i><p class="mt-2 mb-0">Butuh minimal dua variabel numerik.</p></div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        {{-- ================================================= Tabel statistik --}}
        <div class="card mb-4">
            @if ($isAdminView)
                <div class="card-header py-3 fw-semibold">Statistik semua variabel numerik</div>
            @else
                <div class="ms-caption d-flex flex-wrap justify-content-between align-items-start gap-2">
                    <div><b>Tabel 1</b><i>Statistik deskriptif variabel numerik</i></div>
                    @if ($stats !== [])
                        <button type="button" class="btn btn-light btn-sm copy-btn no-print" data-copy-table="#tabel-statistik"><i class="bi bi-clipboard me-1"></i> Salin tabel</button>
                    @endif
                </div>
            @endif
            @if ($stats === [])
                <div class="empty-state py-4"><i class="bi bi-calculator"></i><p class="mt-2 mb-0">Belum ada variabel numerik.</p></div>
            @else
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0 text-nowrap" id="tabel-statistik">
                        <thead>
                            <tr>
                                <th>Variabel</th>
                                <th class="text-end">N</th><th class="text-end">Mean</th><th class="text-end">Median</th>
                                <th class="text-end">Modus</th><th class="text-end">Min</th><th class="text-end">Max</th>
                                <th class="text-end">Range</th><th class="text-end">Varians</th><th class="text-end">Std. dev</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($stats as ['column' => $c, 'stats' => $s])
                                <tr>
                                    <td class="fw-medium">{{ $c->column_name }}</td>
                                    <td class="text-end">{{ number_format($s['n']) }}</td>
                                    <td class="text-end">{{ $fmt($s['mean']) }}</td>
                                    <td class="text-end">{{ $fmt($s['median']) }}</td>
                                    <td class="text-end">{{ $s['modes'] === [] ? '-' : implode(', ', array_map(fn ($m) => $fmt($m), array_slice($s['modes'], 0, 3))).(count($s['modes']) > 3 ? ', …' : '') }}</td>
                                    <td class="text-end">{{ $fmt($s['min']) }}</td>
                                    <td class="text-end">{{ $fmt($s['max']) }}</td>
                                    <td class="text-end">{{ $fmt($s['range']) }}</td>
                                    <td class="text-end">{{ $fmt($s['variance'], 3) }}</td>
                                    <td class="text-end">{{ $fmt($s['std_dev'], 3) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="{{ $isAdminView ? 'px-3 py-2 small text-secondary border-top' : 'ms-note' }}">
                    @unless ($isAdminView)<em>Catatan.</em>@endunless
                    Varians dan simpangan baku memakai rumus sampel (n − 1). Modus "-" berarti tidak ada nilai yang berulang. Sel kosong diabaikan.
                </div>
            @endif
        </div>

        {{-- ================================================== Data terfilter --}}
        <div class="card mb-4">
            <div class="card-header py-3 fw-semibold">Data{{ $filtered ? ' hasil filter' : '' }}</div>
            <div class="table-scroll">
                <table class="table table-sm table-hover mb-0">
                    <thead>
                        <tr>
                            <th class="rownum">#</th>
                            @foreach ($headers as $header)
                                <th>{{ $header }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($previewRows as $i => $row)
                            <tr>
                                <td class="rownum">{{ $i + 1 }}</td>
                                @foreach ($row as $c => $cell)
                                    @if ($cell === null || trim($cell) === '')
                                        <td class="text-secondary fst-italic">kosong</td>
                                    @else
                                        @php $shown = \App\Services\Dataset\VariableFormatter::display($cell, $columnList[$c] ?? new \stdClass); @endphp
                                        <td class="text-nowrap" @if ($shown !== trim($cell)) title="Nilai asli: {{ $cell }}" @endif>{{ \Illuminate\Support\Str::limit($shown, 60) }}</td>
                                    @endif
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="px-3 py-2 small text-secondary border-top">
                Menampilkan {{ count($previewRows) }} dari {{ number_format($filteredCount) }} baris.
            </div>
        </div>
    @endif
@endsection

@push('styles')
<style>
    .chart-box { position: relative; height: 300px; }
    .filter-values { max-height: 140px; overflow: auto; }
    .print-only { display: none; }
    @media print {
        .sidebar, .navbar, .offcanvas, .no-print { display: none !important; }
        .print-only { display: block; }
        span.print-only { display: inline; }
        main { padding: 0 !important; }
        body { background: #fff; }
        .card { break-inside: avoid; box-shadow: none; }
        .table-scroll { max-height: none; overflow: visible; }
    }
</style>
@endpush

@push('scripts')
@unless ($error)
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
    // ------------------------------------------------------------ Filter
    (() => {
        const box = document.getElementById('filter-rows');
        if (!box) return;

        const meta = @json($filterMeta);
        const initial = @json($filterInitial);
        const MAX = {{ \App\Services\Dataset\DatasetFilter::MAX_FILTERS }};
        const ids = Object.keys(meta);
        const addBtn = document.getElementById('add-filter');
        let counter = 0;

        // Semua teks dari data pengguna dimasukkan lewat textContent/value (bukan innerHTML).
        const el = (tag, attrs = {}, ...children) => {
            const node = document.createElement(tag);
            Object.entries(attrs).forEach(([k, v]) => node.setAttribute(k, v));
            // Kontrol dibuat dinamis di luar <form>, jadi dikaitkan ke form analisis lewat atribut `form`.
            if (tag === 'input' || tag === 'select') node.setAttribute('form', 'analysis-form');
            children.forEach((c) => node.append(c));
            return node;
        };

        const used = () => [...box.querySelectorAll('select[data-role="col"]')].map((s) => s.value);

        function refresh() {
            const taken = used();
            box.querySelectorAll('select[data-role="col"]').forEach((select) => {
                [...select.options].forEach((o) => { o.disabled = taken.includes(o.value) && o.value !== select.value; });
            });
            addBtn.disabled = box.children.length >= MAX || box.children.length >= ids.length;
        }

        function renderBody(body, i, colId, preset) {
            body.replaceChildren();
            const m = meta[colId];

            if (m.type === 'categorical') {
                const list = el('div', { class: 'filter-values border rounded-2 p-2' });
                m.values.forEach((value) => {
                    const input = el('input', { type: 'checkbox', class: 'form-check-input', name: `filters[${i}][values][]` });
                    input.value = value;
                    input.checked = !!preset && preset.values.includes(value);
                    const label = el('label', { class: 'form-check form-check-inline small mb-1' }, input, el('span', { class: 'form-check-label' }));
                    label.querySelector('span').textContent = value;
                    list.append(label);
                });
                body.append(list);
                if (m.truncated) body.append(el('div', { class: 'small text-secondary mt-1' }, `Menampilkan ${m.values.length} kategori tersering.`));
            } else {
                const lo = el('input', { type: 'text', inputmode: 'decimal', class: 'form-control form-control-sm', name: `filters[${i}][min]`, placeholder: 'Min' + (m.min !== null ? ` (${m.min})` : '') });
                const hi = el('input', { type: 'text', inputmode: 'decimal', class: 'form-control form-control-sm', name: `filters[${i}][max]`, placeholder: 'Maks' + (m.max !== null ? ` (${m.max})` : '') });
                if (preset) { lo.value = preset.min ?? ''; hi.value = preset.max ?? ''; }
                body.append(el('div', { class: 'd-flex align-items-center gap-2' }, lo, el('span', { class: 'text-secondary small' }, 's/d'), hi));
            }
        }

        function addRow(preset = null) {
            const i = counter++;
            const taken = used();
            const colId = preset ? String(preset.column) : ids.find((id) => !taken.includes(id));
            if (colId === undefined || !meta[colId]) return;

            const select = el('select', { class: 'form-select form-select-sm', 'data-role': 'col', name: `filters[${i}][column]`, 'aria-label': 'Kolom filter' });
            ids.forEach((id) => {
                const option = new Option(`${meta[id].name} (${meta[id].type === 'numeric' ? 'angka' : 'kategori'})`, id);
                select.append(option);
            });
            select.value = colId;

            const body = el('div', { class: 'mt-2' });
            const remove = el('button', { type: 'button', class: 'btn-close', 'aria-label': 'Hapus filter' });
            const row = el('div', { class: 'border rounded-3 p-2 mb-2' },
                el('div', { class: 'd-flex align-items-center gap-2' }, select, remove), body);

            select.addEventListener('change', () => { renderBody(body, i, select.value, null); refresh(); });
            remove.addEventListener('click', () => { row.remove(); refresh(); });

            renderBody(body, i, colId, preset);
            box.append(row);
            refresh();
        }

        addBtn.addEventListener('click', () => addRow());
        initial.forEach((preset) => addRow(preset));
    })();

    // ------------------------------------------------------------ Salin ke naskah
    (() => {
        const done = (btn) => {
            const old = btn.innerHTML;
            btn.innerHTML = '<i class="bi bi-check2 me-1"></i> Tersalin';
            setTimeout(() => { btn.innerHTML = old; }, 1800);
        };
        const put = async (btn, text, html) => {
            try {
                if (html && window.ClipboardItem) {
                    await navigator.clipboard.write([new ClipboardItem({
                        'text/plain': new Blob([text], { type: 'text/plain' }),
                        'text/html': new Blob([html], { type: 'text/html' }),
                    })]);
                } else {
                    await navigator.clipboard.writeText(text);
                }
                done(btn);
            } catch (e) {
                btn.textContent = 'Gagal menyalin';
            }
        };
        document.querySelectorAll('[data-copy-table]').forEach((btn) => btn.addEventListener('click', () => {
            const table = document.querySelector(btn.dataset.copyTable);
            if (!table) return;
            const text = [...table.rows].map((r) => [...r.cells].map((c) => c.innerText.trim()).join('\t')).join('\n');
            put(btn, text, table.outerHTML);
        }));
        document.querySelectorAll('[data-copy-text]').forEach((btn) => btn.addEventListener('click', () => {
            const box = document.querySelector(btn.dataset.copyText);
            if (box) put(btn, box.innerText.trim(), box.innerHTML);
        }));
    })();

    // ------------------------------------------------------------ Grafik
    (() => {
        const charts = @json($charts);
        const primary = getComputedStyle(document.documentElement).getPropertyValue('--bs-primary').trim() || '#4f46e5';
        const palette = ['#2748e0', '#e07b00', '#1f9d6b', '#c2410c', '#7c5cd6', '#0a8fb5', '#b8860b', '#d63d79', '#5f8a1e', '#475569', '#8c6bb1'];
        const colorFor = (item, i) => item.label === 'Lainnya' ? '#cbd5e1' : palette[i % palette.length];

        Chart.defaults.font.family = "'IBM Plex Sans', 'Inter', system-ui, sans-serif";
        Chart.defaults.color = '#3b4760';
        Chart.defaults.borderColor = '#e3e7f0';
        Chart.defaults.animation = false; // supaya hasil cetak/PDF langsung utuh
        const base = { responsive: true, maintainAspectRatio: false };
        const axisTitle = (text) => ({ display: true, text });

        const canvas = (id) => document.getElementById(id);

        if (charts.histogram && canvas('chart-hist')) {
            new Chart(canvas('chart-hist'), {
                type: 'bar',
                data: { labels: charts.histogram.labels, datasets: [{ data: charts.histogram.counts, backgroundColor: primary, borderRadius: 3, barPercentage: 1, categoryPercentage: 0.96 }] },
                options: { ...base, plugins: { legend: { display: false } },
                    scales: { x: { title: axisTitle(charts.histogram.column), ticks: { maxRotation: 50, autoSkip: true } }, y: { beginAtZero: true, title: axisTitle('Frekuensi'), ticks: { precision: 0 } } } },
            });
        }

        if (charts.category && canvas('chart-bar')) {
            const items = charts.category.items;
            new Chart(canvas('chart-bar'), {
                type: 'bar',
                data: { labels: items.map((x) => x.label), datasets: [{ data: items.map((x) => x.count), backgroundColor: items.map(colorFor), borderRadius: 4 }] },
                options: { ...base, indexAxis: items.length > 6 ? 'y' : 'x', plugins: { legend: { display: false } },
                    scales: { [items.length > 6 ? 'x' : 'y']: { beginAtZero: true, ticks: { precision: 0 }, title: axisTitle('Jumlah') } } },
            });

            new Chart(canvas('chart-pie'), {
                type: 'pie',
                data: { labels: items.map((x) => x.label), datasets: [{ data: items.map((x) => x.count), backgroundColor: items.map(colorFor), borderColor: '#fff', borderWidth: 2 }] },
                options: { ...base, plugins: { legend: { position: 'right', labels: { boxWidth: 12 } },
                    tooltip: { callbacks: { label: (ctx) => ` ${ctx.label}: ${ctx.parsed} (${items[ctx.dataIndex].percent}%)` } } } },
            });
        }

        if (charts.scatter && canvas('chart-scatter')) {
            new Chart(canvas('chart-scatter'), {
                type: 'scatter',
                data: { datasets: [{ data: charts.scatter.points, backgroundColor: primary + '99', pointRadius: 3 }] },
                options: { ...base, plugins: { legend: { display: false } },
                    scales: { x: { title: axisTitle(charts.scatter.x) }, y: { title: axisTitle(charts.scatter.y) } } },
            });
        }
    })();
</script>
@endunless
@endpush
