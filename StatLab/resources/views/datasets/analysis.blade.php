@extends('layouts.app')

@section('title', 'Analisis · '.$dataset->name)

@php
    $fmt = fn ($v, $d = 2) => \App\Services\Dataset\StatisticsCalculator::format($v, $d);
    $columnList = isset($columns) ? $columns->values() : collect();
@endphp

@section('content')
    {{-- Header --}}
    <div class="mb-4">
        <a href="{{ route('datasets.show', $dataset) }}" class="text-decoration-none small no-print">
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
                <div class="dropdown no-print">
                    <button class="btn btn-primary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-download me-1"></i> Simpan hasil
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                        <li>
                            <a id="export-link" class="dropdown-item d-flex align-items-center gap-2 py-2" href="{{ route('datasets.analysis.export', ['dataset' => $dataset] + request()->query()) }}">
                                <i class="bi bi-file-earmark-excel text-success fs-5"></i>
                                <span><span class="d-block fw-medium">Excel (.xlsx)</span><span class="d-block small text-secondary">Angka dan data lengkap</span></span>
                            </a>
                        </li>
                        <li>
                            <a id="word-link" class="dropdown-item d-flex align-items-center gap-2 py-2" href="{{ route('datasets.analysis.word', ['dataset' => $dataset] + request()->query()) }}">
                                <i class="bi bi-file-earmark-word text-primary fs-5"></i>
                                <span><span class="d-block fw-medium">Word (.docx)</span><span class="d-block small text-secondary">Laporan siap diedit</span></span>
                            </a>
                        </li>
                        <li>
                            <button type="button" class="dropdown-item d-flex align-items-center gap-2 py-2" onclick="window.print()">
                                <i class="bi bi-file-earmark-pdf text-danger fs-5"></i>
                                <span class="text-start"><span class="d-block fw-medium">PDF</span><span class="d-block small text-secondary">Simpan lewat jendela cetak</span></span>
                            </button>
                        </li>
                    </ul>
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

            // Data kecil untuk skrip halaman; dikodekan aman supaya teks dari file pengguna tidak bisa menutup tag <script>.
            $pageData = [
                'filterMeta' => $filterMeta,
                'filterInitial' => $filterInitial,
                'maxFilters' => \App\Services\Dataset\DatasetFilter::MAX_FILTERS,
                'groups' => collect($compareMeans['groupable'])->map(fn ($g) => $g['values'])->all(),
                'charts' => $charts,
            ];
        @endphp

        <div id="analysis-root">
        <script type="application/json" id="analysis-data">{!! json_encode($pageData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>

        @if ($filtered)
            <p class="print-only small mb-3"><strong>Filter aktif:</strong> {{ implode('; ', $filterDescriptions) }}</p>
        @endif

        <form id="analysis-form" method="GET" action="{{ route('datasets.analysis', $dataset) }}"></form>

        {{-- ====================================================== Filter --}}
        <div class="card mb-4 no-print">
            <button type="button" class="card-header filter-toggle d-flex justify-content-between align-items-center py-3 w-100 text-start border-0"
                    data-bs-toggle="collapse" data-bs-target="#filter-body" aria-expanded="{{ $filtered ? 'true' : 'false' }}" aria-controls="filter-body">
                <span class="fw-semibold"><i class="bi bi-funnel me-1"></i> Saring data <span class="text-secondary fw-normal small">(opsional)</span></span>
                <span class="d-flex align-items-center gap-2">
                    @if ($filtered)
                        <span class="badge bg-soft-primary">{{ count($filterDescriptions) }} filter aktif</span>
                    @endif
                    <i class="bi bi-chevron-down filter-chevron"></i>
                </span>
            </button>
            <div id="filter-body" class="collapse {{ $filtered ? 'show' : '' }}">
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
                            <a href="{{ route('datasets.analysis', $dataset) }}" data-ajax-link class="btn btn-light border btn-sm">Reset filter</a>
                        @endif
                    </div>
                @endif
            </div>
            </div>
        </div>

        @if ($filteredCount === 0)
            <div class="alert alert-warning">
                <i class="bi bi-exclamation-triangle me-1"></i>
                Tidak ada baris yang cocok dengan filter ini. Longgarkan filter lalu coba lagi.
            </div>
        @endif

        <div class="section-head" id="sec-ringkasan">
            <span class="section-num">1</span>
            <div>
                <h2 class="section-title">Ringkasan data</h2>
                <p class="section-hint">Gambaran singkat: berapa baris, berapa variabel, dan berapa sel yang masih kosong.</p>
            </div>
        </div>

        {{-- ================================================ Kartu ringkasan --}}
        <div class="row g-3 mb-3">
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

        @include('datasets.partials.explanation', ['sections' => $explain['summary'] ?? [], 'heading' => 'Penjelasan ringkasan data', 'class' => 'mb-5'])

        <div class="section-head" id="sec-statistik">
            <span class="section-num">2</span>
            <div>
                <h2 class="section-title">Statistik</h2>
                <p class="section-hint">Angka-angka ringkasan (rata-rata, nilai tengah, sebaran) untuk variabel angka. Pilih variabel di kanan.</p>
            </div>
        </div>

        {{-- ================================================== Statistik fokus --}}
        @if ($hasNumeric)
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <h2 class="h6 fw-semibold mb-0">Statistik variabel</h2>
                <select name="hist" form="analysis-form" class="form-select form-select-sm no-print" style="max-width:260px" onchange="this.form.requestSubmit()" aria-label="Variabel numerik">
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

        @if ($hasNumeric)
            @include('datasets.partials.explanation', ['sections' => $explain['variable'] ?? [], 'heading' => 'Penjelasan statistik: '.$focusColumn->column_name, 'class' => 'mb-4'])
        @endif

        {{-- ================================================= Tabel statistik --}}
        <div class="card mb-3">
            <div class="card-header py-3 fw-semibold">Statistik semua variabel numerik</div>
            @if ($stats === [])
                <div class="empty-state py-4"><i class="bi bi-calculator"></i><p class="mt-2 mb-0">Belum ada variabel numerik.</p></div>
            @else
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0 text-nowrap">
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
                <div class="px-3 py-2 small text-secondary border-top">
                    Varians dan simpangan baku memakai rumus sampel (n − 1). Modus "-" berarti tidak ada nilai yang berulang. Sel kosong diabaikan.
                </div>
            @endif
        </div>

        @include('datasets.partials.explanation', ['sections' => $explain['statsOverview'] ?? [], 'heading' => 'Penjelasan tabel statistik', 'class' => 'mb-5'])

        <div class="section-head" id="sec-grafik">
            <span class="section-num">3</span>
            <div>
                <h2 class="section-title">Grafik</h2>
                <p class="section-hint">Gambar dari data Anda supaya pola lebih mudah dilihat.</p>
            </div>
        </div>

        {{-- ======================================================= Grafik --}}
        <div class="row g-3 mb-5">
            {{-- Histogram --}}
            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header py-3 d-flex flex-wrap justify-content-between align-items-baseline gap-1">
                        <span class="fw-semibold">Histogram{{ $charts['histogram'] ? ': '.$charts['histogram']['column'] : '' }}</span>
                        <span class="small text-secondary no-print">variabel dipilih di bagian Statistik</span>
                    </div>
                    <div class="card-body">
                        @if ($charts['histogram'] && $charts['histogram']['counts'])
                            <div class="chart-box"><canvas id="chart-hist"></canvas></div>
                            @include('datasets.partials.explanation', ['sections' => $explain['histogram'] ?? [], 'heading' => 'Penjelasan histogram', 'class' => 'mt-3 mb-0'])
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
                        <span class="fw-semibold">Bar chart</span>
                        @if ($hasCategorical)
                            <select name="cat" form="analysis-form" class="form-select form-select-sm no-print" style="max-width:220px" onchange="this.form.requestSubmit()" aria-label="Variabel kategorik">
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
                            @include('datasets.partials.explanation', ['sections' => $explain['bar'] ?? [], 'heading' => 'Penjelasan bar chart', 'class' => 'mt-3 mb-0'])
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
                    <div class="card-header py-3 fw-semibold">Pie chart{{ $charts['category'] ? ': '.$charts['category']['column'] : '' }}</div>
                    <div class="card-body">
                        @if ($charts['category'] && $charts['category']['items'])
                            <div class="chart-box"><canvas id="chart-pie"></canvas></div>
                            @include('datasets.partials.explanation', ['sections' => $explain['pie'] ?? [], 'heading' => 'Penjelasan pie chart', 'class' => 'mt-3 mb-0'])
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
                        <span class="fw-semibold">Scatter plot</span>
                        @if ($numericColumns->count() >= 2)
                            <span class="d-flex align-items-center gap-1 no-print">
                                <select name="x" form="analysis-form" class="form-select form-select-sm" style="max-width:150px" onchange="this.form.requestSubmit()" aria-label="Sumbu X">
                                    @foreach ($numericColumns as $c)
                                        <option value="{{ $c->id }}" @selected($selected['x'] === $c->id)>{{ $c->column_name }}</option>
                                    @endforeach
                                </select>
                                <span class="small text-secondary">vs</span>
                                <select name="y" form="analysis-form" class="form-select form-select-sm" style="max-width:150px" onchange="this.form.requestSubmit()" aria-label="Sumbu Y">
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
                            @include('datasets.partials.explanation', ['sections' => $explain['scatter'] ?? [], 'heading' => 'Penjelasan scatter plot', 'class' => 'mt-3 mb-0'])
                        @else
                            <div class="empty-state py-4"><i class="bi bi-graph-up"></i><p class="mt-2 mb-0">Butuh minimal dua variabel numerik.</p></div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="section-head" id="sec-uji">
            <span class="section-num">4</span>
            <div>
                <h2 class="section-title">Uji statistik</h2>
                <p class="section-hint">Pilih satu uji, atur variabelnya, lalu tekan Jalankan. Hasilnya muncul di kartu yang sama, tanpa memuat ulang halaman.</p>
            </div>
        </div>

        {{-- Compare Means --}}
        @include('datasets.partials.compare-means', ['cm' => $compareMeans])

        {{-- ================================================== Correlate --}}
        @include('datasets.partials.correlate', ['co' => $correlate])

        {{-- ================================================== Loglinear --}}
        @include('datasets.partials.loglinear', ['lo' => $loglinear])

        <div class="section-head" id="sec-data">
            <span class="section-num">5</span>
            <div>
                <h2 class="section-title">Data</h2>
                <p class="section-hint">Isi tabel lengkap, 100 baris per halaman. Halaman bertambah otomatis bila data lebih banyak.</p>
            </div>
        </div>

        @php
            $linkQuery = request()->query();
            foreach (['co', 'lo', 'cm'] as $prefix) {
                if (isset($linkQuery[$prefix.'_run'])) {
                    $linkQuery[$prefix.'_prev'] = $linkQuery[$prefix.'_run'];
                    unset($linkQuery[$prefix.'_run']);
                }
            }
            $dataUrl = fn (int $n) => route('datasets.analysis', ['dataset' => $dataset] + array_merge($linkQuery, ['dp' => $n]));
            $dFirst = $filteredCount === 0 ? 0 : $dataOffset + 1;
            $dLast = $filteredCount === 0 ? 0 : $dataOffset + count($dataRows);
            $dFrom = max(1, $dataPage - 2);
            $dTo = min($dataPages, $dataPage + 2);
        @endphp
        <div class="card mb-4" id="data-table-card">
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
                        @foreach ($dataRows as $i => $row)
                            <tr>
                                <td class="rownum">{{ number_format($dataOffset + $i + 1) }}</td>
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
            <div class="px-3 py-2 border-top d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="small text-secondary">
                    Menampilkan baris {{ number_format($dFirst) }}&ndash;{{ number_format($dLast) }} dari {{ number_format($filteredCount) }} baris
                    @if ($dataPages > 1) &middot; halaman {{ $dataPage }} dari {{ $dataPages }} @endif
                </span>

                @if ($dataPages > 1)
                    <nav aria-label="Halaman data" class="no-print">
                        <ul class="pagination pagination-sm mb-0">
                            <li class="page-item {{ $dataPage <= 1 ? 'disabled' : '' }}"><a class="page-link" data-ajax-link data-scroll-to="#data-table-card" href="{{ $dataUrl(max(1, $dataPage - 1)) }}">&laquo;</a></li>
                            @if ($dFrom > 1)
                                <li class="page-item"><a class="page-link" data-ajax-link data-scroll-to="#data-table-card" href="{{ $dataUrl(1) }}">1</a></li>
                                @if ($dFrom > 2) <li class="page-item disabled"><span class="page-link">&hellip;</span></li> @endif
                            @endif
                            @for ($n = $dFrom; $n <= $dTo; $n++)
                                <li class="page-item {{ $n === $dataPage ? 'active' : '' }}"><a class="page-link" data-ajax-link data-scroll-to="#data-table-card" href="{{ $dataUrl($n) }}">{{ $n }}</a></li>
                            @endfor
                            @if ($dTo < $dataPages)
                                @if ($dTo < $dataPages - 1) <li class="page-item disabled"><span class="page-link">&hellip;</span></li> @endif
                                <li class="page-item"><a class="page-link" data-ajax-link data-scroll-to="#data-table-card" href="{{ $dataUrl($dataPages) }}">{{ $dataPages }}</a></li>
                            @endif
                            <li class="page-item {{ $dataPage >= $dataPages ? 'disabled' : '' }}"><a class="page-link" data-ajax-link data-scroll-to="#data-table-card" href="{{ $dataUrl(min($dataPages, $dataPage + 1)) }}">&raquo;</a></li>
                        </ul>
                    </nav>
                @endif
            </div>
        </div>
        </div>{{-- /#analysis-root --}}
    @endif
@endsection

@push('styles')
<style>
    .chart-box { position: relative; height: 300px; }
    .filter-values { max-height: 140px; overflow: auto; }
    .print-only { display: none; }

    /* ---------- Urutan halaman ---------- */
    .section-head { display: flex; align-items: flex-start; gap: .75rem; margin: 2.25rem 0 1rem; padding-top: 1.25rem;
        border-top: 1px solid var(--bs-border-color); scroll-margin-top: 1rem; }
    .section-num { flex: none; display: inline-flex; align-items: center; justify-content: center; width: 1.9rem; height: 1.9rem; border-radius: 50%;
        background: var(--bs-primary); color: #fff; font-weight: 600; font-size: .9rem; }
    .section-title { font-size: 1.15rem; font-weight: 600; margin: 0; line-height: 1.3; }
    .section-hint { margin: .1rem 0 0; font-size: .85rem; color: var(--bs-secondary-color); }

    .filter-toggle { background: transparent; cursor: pointer; }
    .filter-toggle .filter-chevron { transition: transform .2s ease; }
    .filter-toggle[aria-expanded="true"] .filter-chevron { transform: rotate(180deg); }

    /* ---------- Pembaruan tanpa muat ulang: lembut, tanpa lompatan ---------- */
    #analysis-root { transition: opacity .2s ease; }
    #analysis-root.is-loading { opacity: .6; cursor: progress; }
    #analysis-root.is-loading * { pointer-events: none; }
    .result-enter { animation: resultIn .4s ease both; }
    @keyframes resultIn { from { opacity: 0; } to { opacity: 1; } }
    @media (prefers-reduced-motion: reduce) {
        #analysis-root, .filter-toggle .filter-chevron { transition: none; }
        .result-enter { animation: none; }
    }

    @media print {
        .sidebar, .navbar, .offcanvas, .no-print { display: none !important; }
        .print-only { display: block; }
        span.print-only { display: inline; }
        main { padding: 0 !important; }
        body { background: #fff; }
        .card { break-inside: avoid; box-shadow: none; }
        .table-scroll { max-height: none; overflow: visible; }
        .section-head { margin-top: 1rem; }
    }
</style>
@endpush

@push('scripts')
@unless ($error)
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
(() => {
    const readData = () => {
        const node = document.getElementById('analysis-data');
        try { return node ? JSON.parse(node.textContent) : {}; } catch (e) { return {}; }
    };

    // ------------------------------------------------------------ Filter
    function initFilter(data) {
        const box = document.getElementById('filter-rows');
        if (!box) return;

        const meta = data.filterMeta || {};
        const initial = data.filterInitial || [];
        const MAX = data.maxFilters || 5;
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
                select.append(new Option(`${meta[id].name} (${meta[id].type === 'numeric' ? 'angka' : 'kategori'})`, id));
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
    }

    // ------------------------------------------------------------ Compare Means
    function initCompareMeans(data) {
        const groups = data.groups || {};

        // Teks dari data pengguna dimasukkan lewat konstruktor Option (bukan innerHTML).
        const fill = (select, values, index) => {
            if (!select) return;
            select.replaceChildren();
            values.forEach((v) => select.append(new Option(`${v.value} (n=${v.count})`, v.value)));
            select.value = values[index] ? values[index].value : '';
        };

        const groupSelect = document.getElementById('cm_ind_group');
        if (groupSelect) {
            groupSelect.addEventListener('change', () => {
                const values = groups[groupSelect.value] || [];
                fill(document.getElementById('cm_ind_g1'), values, 0);
                fill(document.getElementById('cm_ind_g2'), values, 1);
            });
        }

        // Enter pada kolom nilai uji = klik tombol Jalankan uji tersebut (bukan tombol filter).
        const mu = document.getElementById('cm_one_mu');
        if (mu) {
            mu.addEventListener('keydown', (e) => {
                if (e.key !== 'Enter') return;
                e.preventDefault();
                document.querySelector('[data-run-btn="one"]')?.click();
            });
        }
    }

    // ------------------------------------------------------------ Correlate
    function initCorrelate() {
        // Variabel kontrol (Partial) tidak boleh sama dengan variabel 1 atau 2: kotaknya dinonaktifkan.
        const x = document.getElementById('co_pa_x');
        const y = document.getElementById('co_pa_y');
        const boxes = [...document.querySelectorAll('input[data-ctrl]')];
        if (!x || !y || boxes.length === 0) return;

        const sync = () => {
            boxes.forEach((box) => {
                const blocked = box.dataset.ctrl === x.value || box.dataset.ctrl === y.value;
                box.disabled = blocked;
                if (blocked) box.checked = false;
            });
        };
        x.addEventListener('change', sync);
        y.addEventListener('change', sync);
        sync();
    }

    // ------------------------------------------------------------ Loglinear
    function initLoglinear() {
        // Logit: variabel dependen tidak boleh ikut sebagai faktor independen: kotaknya dinonaktifkan.
        const dep = document.getElementById('lo_lg_dep');
        const boxes = [...document.querySelectorAll('input[data-lgind]')];
        if (!dep || boxes.length === 0) return;

        const sync = () => {
            boxes.forEach((box) => {
                const blocked = box.dataset.lgind === dep.value;
                box.disabled = blocked;
                if (blocked) box.checked = false;
            });
        };
        dep.addEventListener('change', sync);
        sync();
    }

    // ------------------------------------------------------------ Grafik
    function initCharts(data) {
        const charts = data.charts || {};
        const primary = getComputedStyle(document.documentElement).getPropertyValue('--bs-primary').trim() || '#4f46e5';
        const palette = ['#4f46e5', '#0ea5e9', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#14b8a6', '#ec4899', '#84cc16', '#f97316', '#64748b'];
        const colorFor = (item, i) => item.label === 'Lainnya' ? '#cbd5e1' : palette[i % palette.length];

        Chart.defaults.font.family = "'Inter', system-ui, sans-serif";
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
    }

    function init() {
        const data = readData();
        initFilter(data);
        initCompareMeans(data);
        initCorrelate();
        initLoglinear();
        initCharts(data);
    }

    // ------------------------------------------------------------ Pembaruan tanpa muat ulang
    // Menjalankan uji, menerapkan filter, ganti variabel grafik, dan pindah halaman data memakai satu jalur:
    // hanya isi dasbor yang diganti, posisi gulir tetap, tanpa lompat ke atas. Bila gagal, kembali ke cara biasa.
    const RESULT_CARD = { co_run: '#correlate', lo_run: '#loglinear', cm_run: '#compare-means' };
    let busy = false;

    const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const smoothTo = (top) => window.scrollTo({ top, left: 0, behavior: reducedMotion() ? 'auto' : 'smooth' });

    function setBusy(on, submitter) {
        busy = on;
        document.getElementById('analysis-root')?.classList.toggle('is-loading', on);
        if (!submitter || submitter.tagName !== 'BUTTON') return;
        if (on) {
            submitter.dataset.label = submitter.innerHTML;
            submitter.disabled = true;
            submitter.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Menghitung…';
        } else if (submitter.dataset.label) {
            submitter.innerHTML = submitter.dataset.label;
            submitter.disabled = false;
        }
    }

    async function load(url, { submitter = null, scrollTo = null, runName = null } = {}) {
        if (busy) return;
        setBusy(true, submitter);
        const keepY = window.scrollY;

        try {
            const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' }, credentials: 'same-origin' });
            if (!res.ok) throw new Error('HTTP ' + res.status);

            const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
            const fresh = doc.getElementById('analysis-root');
            if (!fresh) throw new Error('Tampilan tidak dikenali');

            const old = document.getElementById('analysis-root');
            old.querySelectorAll('canvas').forEach((c) => window.Chart && Chart.getChart(c)?.destroy());
            old.replaceWith(document.importNode(fresh, true));

            ['export-link', 'word-link'].forEach((id) => {
                const link = doc.getElementById(id);
                if (link) document.getElementById(id)?.setAttribute('href', link.getAttribute('href'));
            });
            history.replaceState(null, '', url.pathname + url.search);

            init();
            busy = false;
            window.scrollTo({ top: keepY, left: 0, behavior: 'instant' }); // tetap di tempat, tanpa lompatan

            if (scrollTo) {
                const target = document.querySelector(scrollTo);
                if (target) smoothTo(window.scrollY + target.getBoundingClientRect().top - 16);
            } else if (runName && RESULT_CARD[runName]) {
                const result = document.querySelector(RESULT_CARD[runName] + ' .result-block, ' + RESULT_CARD[runName] + ' .alert-warning');
                if (result) {
                    result.classList.add('result-enter');
                    const top = result.getBoundingClientRect().top;
                    // Hanya bergeser (pelan) bila hasil berada di luar layar.
                    if (top < 80 || top > window.innerHeight - 160) smoothTo(window.scrollY + top - 100);
                }
            }
        } catch (e) {
            busy = false;
            setBusy(false, submitter);
            window.location.assign(url); // cadangan: muat halaman seperti biasa
        }
    }

    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || form.id !== 'analysis-form') return;
        e.preventDefault();

        const submitter = e.submitter || null;
        let data;
        try { data = submitter ? new FormData(form, submitter) : new FormData(form); }
        catch (err) { data = new FormData(form); if (submitter?.name) data.append(submitter.name, submitter.value); }

        const url = new URL(submitter?.formAction || form.action, window.location.href);
        url.hash = '';
        url.search = new URLSearchParams(data).toString();
        load(url, { submitter, runName: submitter?.name || null });
    });

    document.addEventListener('click', (e) => {
        const link = e.target.closest('a[data-ajax-link]');
        if (!link || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        if (link.closest('.disabled')) { e.preventDefault(); return; }
        e.preventDefault();
        const url = new URL(link.href, window.location.href);
        url.hash = '';
        load(url, { scrollTo: link.dataset.scrollTo || null });
    });

    init();
})();
</script>
@endunless
@endpush
