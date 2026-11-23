{{--
    Menu "Loglinear": General Loglinear, Logit Loglinear, Model Selection Loglinear.
    Semua kontrol terhubung ke form #analysis-form (atribut `form`) sehingga filter data ikut terbawa.
    Variabel: $lo (hasil LoglinearAnalyzer::build)
--}}
@php
    $alpha = 1 - $lo['conf'] / 100;
    $sel = $lo['selected'];
    $factors = $lo['factors'];
    $levelCounts = $lo['levelCounts'];
    $canRun = $factors->count() >= 2;
    $anchor = '#loglinear';
    $actionUrl = route('datasets.analysis', $dataset).$anchor;

    $tabMeta = [
        'general' => ['General Loglinear', 'bi-grid-3x3-gap'],
        'logit' => ['Logit Loglinear', 'bi-percent'],
        'selection' => ['Model Selection', 'bi-funnel'],
    ];

    $fmtCell = function ($v, bool $isP) {
        if ($v === null) return '-';
        if (is_string($v)) return $v;
        if ($isP) return $v < 0.001 ? '< 0.001' : number_format($v, 3, '.', '');
        if (is_int($v)) return number_format($v);
        $text = number_format($v, 3, '.', '');
        return $text === '-0.000' ? '0.000' : $text;
    };
@endphp

<div class="card mb-4 test-card" id="loglinear">
    <div class="card-header py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="fw-semibold"><i class="bi bi-table me-1"></i> Loglinear
            <span class="text-secondary fw-normal small ms-1">hubungan antar variabel kategorik pada tabel kontingensi</span></span>
        <span class="d-flex align-items-center gap-2 small no-print">
            <label for="lo-conf" class="text-secondary mb-0">Tingkat kepercayaan</label>
            <select id="lo-conf" name="lo_conf" form="analysis-form" class="form-select form-select-sm" style="width:auto">
                @foreach ($lo['confLevels'] as $level)
                    <option value="{{ $level }}" @selected($lo['conf'] === $level)>{{ $level }}%</option>
                @endforeach
            </select>
        </span>
    </div>

    <div class="card-body">
        @if ($lo['ran'] !== null)
            <input type="hidden" name="lo_prev" value="{{ $lo['ran'] }}" form="analysis-form">
        @endif

        <ul class="nav nav-pills gap-1 mb-3 no-print" role="tablist">
            @foreach ($tabMeta as $key => [$label, $icon])
                <li class="nav-item" role="presentation">
                    <button type="button" class="nav-link py-1 px-3 small {{ $lo['tab'] === $key ? 'active' : '' }}"
                            data-bs-toggle="pill" data-bs-target="#lo-{{ $key }}" role="tab"
                            aria-selected="{{ $lo['tab'] === $key ? 'true' : 'false' }}">
                        <i class="bi {{ $icon }} me-1"></i>{{ $label }}
                    </button>
                </li>
            @endforeach
        </ul>

        <div class="tab-content">
            @foreach ($tabMeta as $key => [$label, $icon])
                <div class="tab-pane fade {{ $lo['tab'] === $key ? 'show active' : '' }}" id="lo-{{ $key }}" role="tabpanel">

                    {{-- ----------------------------------------------- Kontrol --}}
                    <div class="no-print">
                        @switch($key)
                            @case('general')
                                <p class="small text-secondary">Memodelkan <strong>frekuensi sel</strong> tabel silang dua sampai empat variabel kategorik dan menguji efek utama serta interaksinya. Cocok untuk melihat apakah variabel-variabel saling berasosiasi.</p>
                                @if ($canRun)
                                    <div class="row g-2 align-items-end">
                                        <div class="col-md-6">
                                            <div class="form-label small mb-1">Faktor (pilih 2–{{ $lo['maxFactors'] }})</div>
                                            <div class="border rounded-2 p-2 overflow-auto" style="max-height:140px">
                                                @foreach ($factors as $c)
                                                    <label class="form-check form-check-inline small mb-1">
                                                        <input type="checkbox" class="form-check-input" name="lo_ge_vars[]" value="{{ $c->id }}" form="analysis-form"
                                                               @checked(in_array((int) $c->id, $sel['ge_vars'], true))>
                                                        <span class="form-check-label">{{ $c->column_name }} <span class="text-secondary">({{ $levelCounts[(int) $c->id] }})</span></span>
                                                    </label>
                                                @endforeach
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small mb-1" for="lo_ge_model">Model</label>
                                            <select id="lo_ge_model" name="lo_ge_model" form="analysis-form" class="form-select form-select-sm">
                                                @foreach ($lo['generalModels'] as $value => $text)
                                                    <option value="{{ $value }}" @selected($sel['ge_model'] === $value)>{{ $text }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-auto">
                                            <button type="submit" name="lo_run" value="general" form="analysis-form" formaction="{{ $actionUrl }}" class="btn btn-primary btn-sm">
                                                <i class="bi bi-play-fill me-1"></i> Jalankan
                                            </button>
                                        </div>
                                    </div>
                                @else
                                    <div class="alert alert-secondary small mb-0">Butuh minimal dua variabel kategorik, masing-masing dengan 2–{{ $lo['maxLevels'] }} kategori.</div>
                                @endif
                                @break

                            @case('logit')
                                <p class="small text-secondary">Memodelkan <strong>peluang kategori satu variabel dependen</strong> berdasarkan faktor independen, mis. status kelulusan menurut jurusan dan jenis kelamin. Hasilnya berupa rasio odds (Exp(B)).</p>
                                @if ($canRun)
                                    <div class="row g-2 align-items-end">
                                        <div class="col-md-3">
                                            <label class="form-label small mb-1" for="lo_lg_dep">Variabel dependen</label>
                                            <select id="lo_lg_dep" name="lo_lg_dep" form="analysis-form" class="form-select form-select-sm">
                                                @foreach ($factors as $c)
                                                    <option value="{{ $c->id }}" @selected($sel['lg_dep'] === $c->id)>{{ $c->column_name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-5">
                                            <div class="form-label small mb-1">Faktor independen (pilih 1–{{ $lo['maxFactors'] - 1 }})</div>
                                            <div class="border rounded-2 p-2 overflow-auto" style="max-height:110px">
                                                @foreach ($factors as $c)
                                                    <label class="form-check form-check-inline small mb-1">
                                                        <input type="checkbox" class="form-check-input" name="lo_lg_ind[]" value="{{ $c->id }}" form="analysis-form"
                                                               data-lgind="{{ $c->id }}" @checked(in_array((int) $c->id, $sel['lg_ind'], true))>
                                                        <span class="form-check-label">{{ $c->column_name }} <span class="text-secondary">({{ $levelCounts[(int) $c->id] }})</span></span>
                                                    </label>
                                                @endforeach
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small mb-1" for="lo_lg_model">Model</label>
                                            <select id="lo_lg_model" name="lo_lg_model" form="analysis-form" class="form-select form-select-sm">
                                                @foreach ($lo['logitModels'] as $value => $text)
                                                    <option value="{{ $value }}" @selected($sel['lg_model'] === $value)>{{ $text }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-auto">
                                            <button type="submit" name="lo_run" value="logit" form="analysis-form" formaction="{{ $actionUrl }}" class="btn btn-primary btn-sm">
                                                <i class="bi bi-play-fill me-1"></i> Jalankan
                                            </button>
                                        </div>
                                    </div>
                                @else
                                    <div class="alert alert-secondary small mb-0">Butuh minimal dua variabel kategorik (satu dependen dan satu independen), masing-masing dengan 2–{{ $lo['maxLevels'] }} kategori.</div>
                                @endif
                                @break

                            @case('selection')
                                <p class="small text-secondary">Mencari <strong>model paling sederhana yang masih cocok</strong> dengan data lewat eliminasi mundur: mulai dari semua interaksi, lalu efek yang tidak signifikan dihapus satu per satu.</p>
                                @if ($canRun)
                                    <div class="row g-2 align-items-end">
                                        <div class="col-md-8">
                                            <div class="form-label small mb-1">Faktor (pilih 2–{{ $lo['maxFactors'] }})</div>
                                            <div class="border rounded-2 p-2 overflow-auto" style="max-height:140px">
                                                @foreach ($factors as $c)
                                                    <label class="form-check form-check-inline small mb-1">
                                                        <input type="checkbox" class="form-check-input" name="lo_ms_vars[]" value="{{ $c->id }}" form="analysis-form"
                                                               @checked(in_array((int) $c->id, $sel['ms_vars'], true))>
                                                        <span class="form-check-label">{{ $c->column_name }} <span class="text-secondary">({{ $levelCounts[(int) $c->id] }})</span></span>
                                                    </label>
                                                @endforeach
                                            </div>
                                        </div>
                                        <div class="col-auto">
                                            <button type="submit" name="lo_run" value="selection" form="analysis-form" formaction="{{ $actionUrl }}" class="btn btn-primary btn-sm">
                                                <i class="bi bi-play-fill me-1"></i> Jalankan
                                            </button>
                                        </div>
                                    </div>
                                @else
                                    <div class="alert alert-secondary small mb-0">Butuh minimal dua variabel kategorik, masing-masing dengan 2–{{ $lo['maxLevels'] }} kategori.</div>
                                @endif
                                @break
                        @endswitch

                        @if ($key === 'general' && $lo['skipped'] !== [])
                            <div class="small text-secondary mt-2">
                                <i class="bi bi-info-circle me-1"></i> Tidak ditampilkan karena lebih dari {{ $lo['maxLevels'] }} kategori: {{ implode(', ', $lo['skipped']) }}.
                            </div>
                        @endif
                        @if ($canRun)
                            <div class="small text-secondary mt-1">Angka dalam kurung = jumlah kategori. Hanya variabel bertipe kategorik yang tampil.</div>
                        @endif
                    </div>

                    {{-- ----------------------------------------------- Hasil --}}
                    @if ($lo['tab'] === $key)
                        @if ($lo['error'])
                            <div class="alert alert-warning mt-3 mb-0 small"><i class="bi bi-exclamation-triangle me-1"></i> {{ $lo['error'] }}</div>
                        @elseif ($lo['result'])
                            @php $res = $lo['result']; @endphp
                            <div class="mt-3 result-block">
                                <h3 class="h6 fw-semibold mb-3">Hasil {{ $res['title'] }}</h3>

                                @foreach ($res['tables'] as $table)
                                    @php
                                        $pcols = $table['pcols'] ?? [];   // kolom Sig. yang disorot bila signifikan
                                        $pfmt = $table['pfmt'] ?? [];     // kolom Sig. yang hanya diformat (tanpa sorotan)
                                        // Kolom dianggap angka bila ada sel bukan-teks di dalamnya (rata kanan).
                                        $numberCols = [];
                                        foreach ($table['rows'] as $cells) {
                                            foreach ($cells as $i => $value) {
                                                if ($value !== null && ! is_string($value)) $numberCols[$i] = $i;
                                            }
                                        }
                                    @endphp
                                    <div class="fw-medium small mb-1">{{ $table['title'] }}</div>
                                    <div class="table-responsive mb-3">
                                        <table class="table table-sm table-bordered mb-0 text-nowrap align-middle">
                                            <thead class="table-light">
                                                <tr>
                                                    @foreach ($table['headers'] as $i => $header)
                                                        <th class="{{ in_array($i, $numberCols, true) ? 'text-end' : '' }}">{{ $header }}</th>
                                                    @endforeach
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($table['rows'] as $cells)
                                                    <tr>
                                                        @foreach ($cells as $i => $value)
                                                            @php
                                                                $isP = in_array($i, $pcols, true) || in_array($i, $pfmt, true);
                                                                $sig = in_array($i, $pcols, true) && is_float($value) && $value < $alpha;
                                                            @endphp
                                                            <td class="{{ in_array($i, $numberCols, true) ? 'text-end' : '' }} {{ $sig ? 'fw-bold text-primary' : '' }}">{{ $fmtCell($value, $isP) }}</td>
                                                        @endforeach
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @endforeach

                                <div class="alert alert-primary py-2 small mb-2">
                                    <i class="bi bi-lightbulb me-1"></i> <strong>Kesimpulan.</strong> {{ $res['conclusion'] }}
                                </div>
                                @include('datasets.partials.explanation', ['sections' => $res['explanation'] ?? [], 'heading' => 'Penjelasan hasil: mengapa hasilnya begini?'])
                                <ul class="small text-secondary mb-0 ps-3">
                                    @foreach ($res['notes'] as $note)
                                        <li>{{ $note }}</li>
                                    @endforeach
                                    <li>Sig. yang tercetak tebal berwarna biru berarti signifikan pada α = {{ rtrim(rtrim(number_format($alpha, 2, '.', ''), '0'), '.') }} (pada uji efek/parameter, artinya efek itu nyata). Hasil dihitung dari baris yang lolos filter.</li>
                                </ul>
                            </div>
                        @endif
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</div>
