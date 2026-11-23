{{--
    Menu "Correlate": Bivariate Correlations, Partial Correlations, Distances.
    Semua kontrol terhubung ke form #analysis-form (atribut `form`) sehingga filter data ikut terbawa.
    Variabel: $co (hasil CorrelateAnalyzer::build)
--}}
@php
    $alpha = 1 - $co['conf'] / 100;
    $sel = $co['selected'];
    $numericCols = $co['numeric'];
    $canBivariate = $numericCols->count() >= 2;
    $canPartial = $numericCols->count() >= 3;
    $anchor = '#correlate';
    $actionUrl = route('datasets.analysis', $dataset).$anchor;

    $tabMeta = [
        'bivariate' => ['Bivariate Correlations', 'bi-graph-up-arrow'],
        'partial' => ['Partial Correlations', 'bi-link-45deg'],
        'distance' => ['Distances', 'bi-rulers'],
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

<div class="card mb-4 test-card" id="correlate">
    <div class="card-header py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="fw-semibold"><i class="bi bi-diagram-2 me-1"></i> Correlate
            <span class="text-secondary fw-normal small ms-1">korelasi, korelasi parsial, dan jarak</span></span>
        <span class="d-flex align-items-center gap-2 small no-print">
            <label for="co-conf" class="text-secondary mb-0">Tingkat kepercayaan</label>
            <select id="co-conf" name="co_conf" form="analysis-form" class="form-select form-select-sm" style="width:auto">
                @foreach ($co['confLevels'] as $level)
                    <option value="{{ $level }}" @selected($co['conf'] === $level)>{{ $level }}%</option>
                @endforeach
            </select>
        </span>
    </div>

    <div class="card-body">
        @if ($co['ran'] !== null)
            <input type="hidden" name="co_prev" value="{{ $co['ran'] }}" form="analysis-form">
        @endif

        <ul class="nav nav-pills gap-1 mb-3 no-print" role="tablist">
            @foreach ($tabMeta as $key => [$label, $icon])
                <li class="nav-item" role="presentation">
                    <button type="button" class="nav-link py-1 px-3 small {{ $co['tab'] === $key ? 'active' : '' }}"
                            data-bs-toggle="pill" data-bs-target="#co-{{ $key }}" role="tab"
                            aria-selected="{{ $co['tab'] === $key ? 'true' : 'false' }}">
                        <i class="bi {{ $icon }} me-1"></i>{{ $label }}
                    </button>
                </li>
            @endforeach
        </ul>

        <div class="tab-content">
            @foreach ($tabMeta as $key => [$label, $icon])
                <div class="tab-pane fade {{ $co['tab'] === $key ? 'show active' : '' }}" id="co-{{ $key }}" role="tabpanel">

                    {{-- ----------------------------------------------- Kontrol --}}
                    <div class="no-print">
                        @switch($key)
                            @case('bivariate')
                                <p class="small text-secondary">Mengukur <strong>kekuatan dan arah hubungan</strong> antar dua variabel numerik. Pilih dua variabel atau lebih untuk mendapatkan matriks korelasi.</p>
                                @if ($canBivariate)
                                    <div class="row g-2 align-items-end">
                                        <div class="col-md-7">
                                            <div class="form-label small mb-1">Variabel (pilih 2 atau lebih)</div>
                                            <div class="border rounded-2 p-2 overflow-auto" style="max-height:140px">
                                                @foreach ($numericCols as $c)
                                                    <label class="form-check form-check-inline small mb-1">
                                                        <input type="checkbox" class="form-check-input" name="co_bi_vars[]" value="{{ $c->id }}" form="analysis-form"
                                                               @checked(in_array((int) $c->id, $sel['bi_vars'], true))>
                                                        <span class="form-check-label">{{ $c->column_name }}</span>
                                                    </label>
                                                @endforeach
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label small mb-1" for="co_bi_method">Koefisien korelasi</label>
                                            <select id="co_bi_method" name="co_bi_method" form="analysis-form" class="form-select form-select-sm">
                                                @foreach ($co['methods'] as $value => $text)
                                                    <option value="{{ $value }}" @selected($sel['bi_method'] === $value)>{{ $text }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-auto">
                                            <button type="submit" name="co_run" value="bivariate" form="analysis-form" formaction="{{ $actionUrl }}" class="btn btn-primary btn-sm">
                                                <i class="bi bi-play-fill me-1"></i> Jalankan
                                            </button>
                                        </div>
                                    </div>
                                @else
                                    <div class="alert alert-secondary small mb-0">Butuh minimal dua variabel numerik.</div>
                                @endif
                                @break

                            @case('partial')
                                <p class="small text-secondary">Mengukur hubungan <strong>dua variabel setelah pengaruh variabel lain (kontrol) dihilangkan</strong>, mis. hubungan nilai ujian dan IPK dengan jam belajar dikendalikan.</p>
                                @if ($canPartial)
                                    <div class="row g-2 align-items-end">
                                        <div class="col-md-3">
                                            <label class="form-label small mb-1" for="co_pa_x">Variabel 1</label>
                                            <select id="co_pa_x" name="co_pa_x" form="analysis-form" class="form-select form-select-sm">
                                                @foreach ($numericCols as $c)
                                                    <option value="{{ $c->id }}" @selected($sel['pa_x'] === $c->id)>{{ $c->column_name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label small mb-1" for="co_pa_y">Variabel 2</label>
                                            <select id="co_pa_y" name="co_pa_y" form="analysis-form" class="form-select form-select-sm">
                                                @foreach ($numericCols as $c)
                                                    <option value="{{ $c->id }}" @selected($sel['pa_y'] === $c->id)>{{ $c->column_name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-label small mb-1">Variabel kontrol (controlling for)</div>
                                            <div class="border rounded-2 p-2 overflow-auto" style="max-height:96px" id="co-ctrl-box">
                                                @foreach ($numericCols as $c)
                                                    <label class="form-check form-check-inline small mb-1">
                                                        <input type="checkbox" class="form-check-input" name="co_pa_ctrl[]" value="{{ $c->id }}" form="analysis-form"
                                                               data-ctrl="{{ $c->id }}" @checked(in_array((int) $c->id, $sel['pa_ctrl'], true))>
                                                        <span class="form-check-label">{{ $c->column_name }}</span>
                                                    </label>
                                                @endforeach
                                            </div>
                                        </div>
                                        <div class="col-auto">
                                            <button type="submit" name="co_run" value="partial" form="analysis-form" formaction="{{ $actionUrl }}" class="btn btn-primary btn-sm">
                                                <i class="bi bi-play-fill me-1"></i> Jalankan
                                            </button>
                                        </div>
                                    </div>
                                @else
                                    <div class="alert alert-secondary small mb-0">Butuh minimal tiga variabel numerik (dua yang dikorelasikan dan satu kontrol).</div>
                                @endif
                                @break

                            @case('distance')
                                <p class="small text-secondary">Menghitung <strong>jarak atau kemiripan antar kasus (baris)</strong> berdasarkan variabel terpilih. Makin kecil jarak, makin mirip dua kasus.</p>
                                @if ($canBivariate)
                                    <div class="row g-2 align-items-end">
                                        <div class="col-md-6">
                                            <div class="form-label small mb-1">Variabel (pilih 2 atau lebih)</div>
                                            <div class="border rounded-2 p-2 overflow-auto" style="max-height:110px">
                                                @foreach ($numericCols as $c)
                                                    <label class="form-check form-check-inline small mb-1">
                                                        <input type="checkbox" class="form-check-input" name="co_di_vars[]" value="{{ $c->id }}" form="analysis-form"
                                                               @checked(in_array((int) $c->id, $sel['di_vars'], true))>
                                                        <span class="form-check-label">{{ $c->column_name }}</span>
                                                    </label>
                                                @endforeach
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label small mb-1" for="co_di_measure">Ukuran</label>
                                            <select id="co_di_measure" name="co_di_measure" form="analysis-form" class="form-select form-select-sm">
                                                @foreach ($co['measures'] as $value => $text)
                                                    <option value="{{ $value }}" @selected($sel['di_measure'] === $value)>{{ $text }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label small mb-1" for="co_di_label">Label kasus</label>
                                            <select id="co_di_label" name="co_di_label" form="analysis-form" class="form-select form-select-sm">
                                                <option value="0" @selected($sel['di_label'] === 0)>Nomor baris</option>
                                                @foreach ($co['labelColumns'] as $c)
                                                    <option value="{{ $c->id }}" @selected($sel['di_label'] === $c->id)>{{ $c->column_name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-6 col-md-2">
                                            <label class="form-label small mb-1" for="co_di_n">Jumlah kasus</label>
                                            <select id="co_di_n" name="co_di_n" form="analysis-form" class="form-select form-select-sm">
                                                @foreach ($co['caseOptions'] as $n)
                                                    <option value="{{ $n }}" @selected($sel['di_n'] === $n)>{{ $n }} pertama</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-6 col-md-3">
                                            <label class="form-check small mb-1 mt-3">
                                                <input type="checkbox" class="form-check-input" name="co_di_std" value="1" form="analysis-form" @checked($sel['di_std'])>
                                                <span class="form-check-label">Standarkan (z-score)</span>
                                            </label>
                                        </div>
                                        <div class="col-auto">
                                            <button type="submit" name="co_run" value="distance" form="analysis-form" formaction="{{ $actionUrl }}" class="btn btn-primary btn-sm">
                                                <i class="bi bi-play-fill me-1"></i> Jalankan
                                            </button>
                                        </div>
                                    </div>
                                @else
                                    <div class="alert alert-secondary small mb-0">Butuh minimal dua variabel numerik.</div>
                                @endif
                                @break
                        @endswitch
                    </div>

                    {{-- ----------------------------------------------- Hasil --}}
                    @if ($co['tab'] === $key)
                        @if ($co['error'])
                            <div class="alert alert-warning mt-3 mb-0 small"><i class="bi bi-exclamation-triangle me-1"></i> {{ $co['error'] }}</div>
                        @elseif ($co['result'])
                            @php $res = $co['result']; @endphp
                            <div class="mt-3 result-block">
                                <h3 class="h6 fw-semibold mb-3">Hasil {{ $res['title'] }}</h3>

                                @foreach ($res['tables'] as $table)
                                    @php
                                        $pcols = $table['pcols'] ?? [];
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
                                                                $isP = in_array($i, $pcols, true);
                                                                $sig = $isP && is_float($value) && $value < $alpha;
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
                                    @if ($res['test'] !== 'distance')
                                        <li>Sig. yang tercetak tebal berwarna biru berarti signifikan pada α = {{ rtrim(rtrim(number_format($alpha, 2, '.', ''), '0'), '.') }}. Hasil dihitung dari baris yang lolos filter.</li>
                                    @else
                                        <li>Hasil dihitung dari baris yang lolos filter.</li>
                                    @endif
                                </ul>
                            </div>
                        @endif
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</div>
