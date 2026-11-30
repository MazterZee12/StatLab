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

        {{-- ====================================================== Menu (alur SPSS: Data > Analyze > Graphs > Output) --}}
        <div class="analyze-bar card mb-4 no-print">
            <div class="card-body py-2 d-flex flex-wrap align-items-center gap-2">
                <span class="small text-secondary me-1"><i class="bi bi-diagram-3 me-1"></i> Alur analisis</span>

                <div class="dropdown">
                    <button class="btn btn-light border btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-database me-1"></i> Data</button>
                    <ul class="dropdown-menu shadow-sm">
                        <li><button type="button" class="dropdown-item" data-bs-toggle="collapse" data-bs-target="#filter-body" data-open-filter><i class="bi bi-funnel me-2"></i> Select Cases… <span class="text-secondary small">(saring data)</span></button></li>
                        @can('update', $dataset)
                            <li><a class="dropdown-item" href="{{ route('datasets.data', $dataset) }}"><i class="bi bi-table me-2"></i> Data View</a></li>
                            <li><a class="dropdown-item" href="{{ route('datasets.columns', $dataset) }}"><i class="bi bi-list-columns-reverse me-2"></i> Variable View</a></li>
                        @endcan
                    </ul>
                </div>

                <div class="dropdown">
                    <button class="btn btn-primary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-calculator me-1"></i> Analyze</button>
                    <ul class="dropdown-menu shadow-sm">
                        <li><h6 class="dropdown-header">Descriptive Statistics</h6></li>
                        <li><a class="dropdown-item" href="#sec-statistik" data-goto="sec-statistik"><i class="bi bi-list-ol me-2"></i> Descriptives…</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><h6 class="dropdown-header">Compare Means</h6></li>
                        <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#dlg-cm-means"><i class="bi bi-table me-2"></i> Means…</button></li>
                        <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#dlg-cm-one"><i class="bi bi-bullseye me-2"></i> One-Sample T Test…</button></li>
                        <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#dlg-cm-independent"><i class="bi bi-people me-2"></i> Independent-Samples T Test…</button></li>
                        <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#dlg-cm-paired"><i class="bi bi-arrow-left-right me-2"></i> Paired-Samples T Test…</button></li>
                        <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#dlg-cm-anova"><i class="bi bi-bar-chart-steps me-2"></i> One-Way ANOVA…</button></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><h6 class="dropdown-header">Correlate</h6></li>
                        <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#dlg-co-bivariate"><i class="bi bi-graph-up-arrow me-2"></i> Bivariate…</button></li>
                        <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#dlg-co-partial"><i class="bi bi-link-45deg me-2"></i> Partial…</button></li>
                        <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#dlg-co-distance"><i class="bi bi-rulers me-2"></i> Distances…</button></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><h6 class="dropdown-header">Loglinear</h6></li>
                        <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#dlg-lo-general"><i class="bi bi-grid-3x3-gap me-2"></i> General…</button></li>
                        <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#dlg-lo-logit"><i class="bi bi-percent me-2"></i> Logit…</button></li>
                        <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#dlg-lo-selection"><i class="bi bi-funnel me-2"></i> Model Selection…</button></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><h6 class="dropdown-header">General Linear Model</h6></li>
                        <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#dlg-gl-univariate"><i class="bi bi-diagram-3 me-2"></i> Univariate…</button></li>
                        <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#dlg-gl-multivariate"><i class="bi bi-diagram-3-fill me-2"></i> Multivariate…</button></li>
                        <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#dlg-gl-repeated"><i class="bi bi-arrow-repeat me-2"></i> Repeated Measures…</button></li>
                    </ul>
                </div>

                <div class="dropdown">
                    <button class="btn btn-light border btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-bar-chart me-1"></i> Graphs</button>
                    <ul class="dropdown-menu shadow-sm">
                        <li><a class="dropdown-item" href="#sec-grafik" data-goto="chart-hist-card"><i class="bi bi-bar-chart me-2"></i> Histogram…</a></li>
                        <li><a class="dropdown-item" href="#sec-grafik" data-goto="chart-bar-card"><i class="bi bi-bar-chart-steps me-2"></i> Bar…</a></li>
                        <li><a class="dropdown-item" href="#sec-grafik" data-goto="chart-pie-card"><i class="bi bi-pie-chart me-2"></i> Pie…</a></li>
                        <li><a class="dropdown-item" href="#sec-grafik" data-goto="chart-scatter-card"><i class="bi bi-graph-up me-2"></i> Scatter/Dot…</a></li>
                    </ul>
                </div>

                <a class="btn btn-light border btn-sm ms-auto" href="#sec-uji" data-goto="sec-uji"><i class="bi bi-card-text me-1"></i> Lihat Output</a>
            </div>
        </div>

        {{-- ====================================================== Filter --}}
        <div class="card mb-4 no-print">
            <button type="button" class="card-header filter-toggle d-flex justify-content-between align-items-center py-3 w-100 text-start border-0"
                    data-bs-toggle="collapse" data-bs-target="#filter-body" aria-expanded="{{ $filtered ? 'true' : 'false' }}" aria-controls="filter-body">
                <span class="fw-semibold"><i class="bi bi-funnel me-1"></i> Saring data <span class="text-secondary fw-normal small">(Select Cases, opsional)</span></span>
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
                <div class="card h-100" id="chart-hist-card">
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
                <div class="card h-100" id="chart-bar-card">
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
                <div class="card h-100" id="chart-pie-card">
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
                <div class="card h-100" id="chart-scatter-card">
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
                <h2 class="section-title">Output uji statistik</h2>
                <p class="section-hint">Seperti di SPSS: pilih uji lewat menu <strong>Analyze</strong>, atur variabel di kotak dialog, tekan <strong>OK</strong>. Hasilnya muncul di sini, tanpa memuat ulang halaman.</p>
            </div>
        </div>

        @php
            $hasOutput = ($compareMeans['error'] || $compareMeans['result'])
                || ($correlate['error'] || $correlate['result'])
                || ($loglinear['error'] || $loglinear['result'])
                || ($glm['error'] || $glm['result']);
        @endphp

        @unless ($hasOutput)
            <div class="card mb-4 no-print">
                <div class="card-body empty-state py-4 text-center">
                    <i class="bi bi-calculator fs-2"></i>
                    <p class="mt-2 mb-0">Belum ada uji yang dijalankan. Buka menu <strong>Analyze</strong> di bagian atas, pilih uji, lalu tekan OK.</p>
                </div>
            </div>
        @endunless

        @include('datasets.partials.compare-means', ['cm' => $compareMeans, 'part' => 'output'])
        @include('datasets.partials.correlate', ['co' => $correlate, 'part' => 'output'])
        @include('datasets.partials.loglinear', ['lo' => $loglinear, 'part' => 'output'])
        @include('datasets.partials.general-linear-model', ['gl' => $glm, 'part' => 'output'])

        <div class="section-head" id="sec-data">
            <span class="section-num">5</span>
            <div>
                <h2 class="section-title">Data</h2>
                <p class="section-hint">Isi tabel lengkap, 100 baris per halaman. Halaman bertambah otomatis bila data lebih banyak.</p>
            </div>
        </div>

        @php
            $linkQuery = request()->query();
            foreach (['co', 'lo', 'cm', 'gl'] as $prefix) {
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
        {{-- Kotak dialog uji (dibuka dari menu Analyze) --}}
        @include('datasets.partials.compare-means', ['cm' => $compareMeans, 'part' => 'dialogs'])
        @include('datasets.partials.correlate', ['co' => $correlate, 'part' => 'dialogs'])
        @include('datasets.partials.loglinear', ['lo' => $loglinear, 'part' => 'dialogs'])
        @include('datasets.partials.general-linear-model', ['gl' => $glm, 'part' => 'dialogs'])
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

    .analyze-bar { position: sticky; top: .5rem; z-index: 1020; }
    .analyze-bar .dropdown-menu { max-height: 70vh; overflow: auto; }
    .modal .form-select, .modal .form-control { min-width: 0; }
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
        .sidebar, .navbar, .offcanvas, .modal, .no-print { display: none !important; }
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


    // General Linear Model: (1) satu variabel hanya boleh punya satu peran di dialog; (2) Define Factor(s) pada Repeated Measures
    // membuat kotak pilihan variabel sesuai jumlah level.
    function initGlm() {
        document.querySelectorAll('[data-glm-dialog]').forEach((dialog) => {
            const roles = () => [...dialog.querySelectorAll('[data-glm-role]')];
            const controls = (w) => (w.tagName === 'SELECT' ? [...w.options] : [...w.querySelectorAll('input[data-glv]')]);
            const chosen = (w) => (w.tagName === 'SELECT'
                ? (w.selectedOptions[0] ? [w.selectedOptions[0].dataset.glv] : [])
                : controls(w).filter((c) => c.checked).map((c) => c.dataset.glv));

            const sync = () => {
                const all = roles();
                all.forEach((w) => {
                    const used = new Set();
                    all.forEach((o) => { if (o !== w) chosen(o).forEach((id) => used.add(id)); });
                    controls(w).forEach((c) => {
                        const blocked = used.has(c.dataset.glv);
                        c.disabled = blocked;
                        if (blocked && c.type === 'checkbox') c.checked = false;
                    });
                });
            };
            dialog.addEventListener('change', sync);
            sync();
            dialog._glmSync = sync;
        });

        const box = document.getElementById('gl-rm-slots');
        if (!box) return;
        const options = JSON.parse(box.dataset.options || '[]');
        const max = parseInt(box.dataset.max || '12', 10);
        const val = (id) => document.getElementById(id);
        const defs = () => {
            const defs = [{ name: (val('gl_rm_f1_name').value || 'faktor1').trim() || 'faktor1', levels: parseInt(val('gl_rm_f1_lv').value, 10) || 0 }];
            const l2 = parseInt(val('gl_rm_f2_lv').value, 10) || 0;
            if (l2 >= 2) defs.push({ name: (val('gl_rm_f2_name').value || 'faktor2').trim() || 'faktor2', levels: l2 });
            return defs;
        };
        const rebuild = () => {
            const d = defs();
            if (d[0].levels < 2) return;
            const combos = d.reduce((acc, f) => acc.flatMap((c) => Array.from({ length: f.levels }, (_, i) => [...c, i])), [[]]);
            if (combos.length > max) { combos.length = max; }
            const old = [...box.querySelectorAll('select')].map((s) => s.value);
            const taken = new Set(old);
            const spare = options.map((o) => String(o[0])).filter((id) => !taken.has(id));
            const pick = (i) => old[i] ?? spare.shift() ?? String(options[0]?.[0] ?? '');
            box.innerHTML = '';
            combos.forEach((idx, s) => {
                const col = document.createElement('div');
                col.className = 'col-sm-6 col-md-4';
                const label = document.createElement('label');
                label.className = 'form-label small mb-0 text-secondary';
                label.htmlFor = 'gl_rm_slot_' + s;
                label.textContent = idx.map((i, f) => `${d[f].name}=${i + 1}`).join(', ');
                const select = document.createElement('select');
                select.id = 'gl_rm_slot_' + s;
                select.name = 'gl_rm_slots[]';
                select.className = 'form-select form-select-sm';
                select.setAttribute('form', 'analysis-form');
                select.dataset.glmRole = 'slot';
                const chosenId = pick(s);
                options.forEach(([id, text]) => {
                    const o = document.createElement('option');
                    o.value = id; o.dataset.glv = id; o.textContent = text;
                    o.selected = String(id) === chosenId;
                    select.appendChild(o);
                });
                col.append(label, select);
                box.appendChild(col);
            });
            const names = val('gl-rm-names');
            if (names) names.textContent = d.map((f) => f.name).join(',');
            box.closest('[data-glm-dialog]')?._glmSync?.();
        };
        document.querySelectorAll('[data-rm-def]').forEach((el) => el.addEventListener('input', rebuild));
        document.querySelectorAll('[data-rm-def]').forEach((el) => el.addEventListener('change', rebuild));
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
        initGlm();
        initCharts(data);
    }

    // ------------------------------------------------------------ Pembaruan tanpa muat ulang
    // Menjalankan uji, menerapkan filter, ganti variabel grafik, dan pindah halaman data memakai satu jalur:
    // hanya isi dasbor yang diganti, posisi gulir tetap, tanpa lompat ke atas. Bila gagal, kembali ke cara biasa.
    const RESULT_CARD = { co_run: '#correlate', lo_run: '#loglinear', cm_run: '#compare-means', gl_run: '#general-linear-model' };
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

    // Dialog (modal) ikut terganti bersama isi dasbor, jadi tutup dan bersihkan lapisan gelapnya lebih dulu.
    function closeModals() {
        document.querySelectorAll('.modal').forEach((m) => { window.bootstrap?.Modal.getInstance(m)?.dispose(); });
        document.querySelectorAll('.modal-backdrop').forEach((b) => b.remove());
        document.body.classList.remove('modal-open');
        document.body.style.removeProperty('overflow');
        document.body.style.removeProperty('padding-right');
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

            closeModals();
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

    // ------------------------------------------------------------ Perilaku dialog ala SPSS
    // Options…: pilihan tingkat kepercayaan di tiap dialog hanya cermin dari satu input tersembunyi per kelompok uji.
    document.addEventListener('change', (e) => {
        const mirror = e.target.closest?.('[data-conf-mirror]');
        if (!mirror) return;
        const family = mirror.dataset.confMirror;
        const hidden = document.getElementById(family + '-conf');
        if (hidden) hidden.value = mirror.value;
        document.querySelectorAll(`[data-conf-mirror="${family}"]`).forEach((s) => { s.value = mirror.value; });
    });

    // Reset: kosongkan pilihan di dialog itu (kotak centang dilepas, pilihan kembali ke yang pertama).
    document.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-dlg-reset]');
        if (!btn) return;
        const modal = btn.closest('.modal');
        modal.querySelectorAll('input:not([type="hidden"]), select').forEach((c) => {
            if (c.type === 'checkbox') c.checked = false;
            else if (c.tagName === 'SELECT' && !c.hasAttribute('data-conf-mirror')) c.selectedIndex = 0;
            else if (c.type === 'text') c.value = c.dataset.reset ?? '';
            else return;
            c.dispatchEvent(new Event('change', { bubbles: true }));
        });
    });

    // Enter pada kolom isian dialog = tekan OK dialog itu (bukan tombol lain di form).
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter' || !e.target.matches?.('.modal input[type="text"]')) return;
        e.preventDefault();
        const ok = e.target.closest('.modal').querySelector('.modal-footer .btn-primary');
        if (ok && !ok.disabled) ok.click();
    });

    // Menu Analyze / Graphs: lompat ke bagian halaman.
    document.addEventListener('click', (e) => {
        const link = e.target.closest('[data-goto]');
        if (!link) return;
        e.preventDefault();
        const target = document.getElementById(link.dataset.goto);
        if (target) smoothTo(window.scrollY + target.getBoundingClientRect().top - 80);
    });

    init();
})();
</script>
@endunless
@endpush
