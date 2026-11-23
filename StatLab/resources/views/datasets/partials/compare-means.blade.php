{{--
    Menu "Compare Means": One-Sample T Test, Independent-Samples T Test, Paired-Samples T Test, One-Way ANOVA.
    Semua kontrol terhubung ke form #analysis-form (atribut `form`) sehingga filter data ikut terbawa.
    Variabel: $cm (hasil CompareMeansAnalyzer::build)
--}}
@php
    $alpha = 1 - $cm['conf'] / 100;
    $sel = $cm['selected'];
    $numericCols = $cm['numeric'];
    $groupable = $cm['groupable'];
    $canNumeric = $numericCols->isNotEmpty();
    $canPair = $numericCols->count() >= 2;
    $canGroup = $numericCols->isNotEmpty() && $groupable !== [];
    $anchor = '#compare-means';
    $actionUrl = route('datasets.analysis', $dataset).$anchor;

    $tabMeta = [
        'one' => ['One-Sample T Test', 'bi-bullseye'],
        'independent' => ['Independent-Samples T Test', 'bi-people'],
        'paired' => ['Paired-Samples T Test', 'bi-arrow-left-right'],
        'anova' => ['One-Way ANOVA', 'bi-bar-chart-steps'],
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

<div class="card mb-4 test-card" id="compare-means">
    <div class="card-header py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="fw-semibold"><i class="bi bi-arrow-left-right me-1"></i> Compare Means
            <span class="text-secondary fw-normal small ms-1">uji beda rata-rata</span></span>
        <span class="d-flex align-items-center gap-2 small no-print">
            <label for="cm-conf" class="text-secondary mb-0">Tingkat kepercayaan</label>
            <select id="cm-conf" name="cm_conf" form="analysis-form" class="form-select form-select-sm" style="width:auto">
                @foreach ($cm['confLevels'] as $level)
                    <option value="{{ $level }}" @selected($cm['conf'] === $level)>{{ $level }}%</option>
                @endforeach
            </select>
        </span>
    </div>

    <div class="card-body">
        @if ($cm['ran'] !== null)
            <input type="hidden" name="cm_prev" value="{{ $cm['ran'] }}" form="analysis-form">
        @endif

        <ul class="nav nav-pills gap-1 mb-3 no-print" role="tablist">
            @foreach ($tabMeta as $key => [$label, $icon])
                <li class="nav-item" role="presentation">
                    <button type="button" class="nav-link py-1 px-3 small {{ $cm['tab'] === $key ? 'active' : '' }}"
                            data-bs-toggle="pill" data-bs-target="#cm-{{ $key }}" role="tab"
                            aria-selected="{{ $cm['tab'] === $key ? 'true' : 'false' }}">
                        <i class="bi {{ $icon }} me-1"></i>{{ $label }}
                    </button>
                </li>
            @endforeach
        </ul>

        <div class="tab-content">
            @foreach ($tabMeta as $key => [$label, $icon])
                <div class="tab-pane fade {{ $cm['tab'] === $key ? 'show active' : '' }}" id="cm-{{ $key }}" role="tabpanel">

                    {{-- ----------------------------------------------- Kontrol --}}
                    <div class="no-print">
                        @switch($key)
                            @case('one')
                                <p class="small text-secondary">Membandingkan rata-rata <strong>satu variabel</strong> dengan sebuah nilai acuan (test value).</p>
                                @if ($canNumeric)
                                    <div class="row g-2 align-items-end">
                                        <div class="col-md-5">
                                            <label class="form-label small mb-1" for="cm_one_var">Variabel yang diuji</label>
                                            <select id="cm_one_var" name="cm_one_var" form="analysis-form" class="form-select form-select-sm">
                                                @foreach ($numericCols as $c)
                                                    <option value="{{ $c->id }}" @selected($sel['one_var'] === $c->id)>{{ $c->column_name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label small mb-1" for="cm_one_mu">Nilai uji (test value)</label>
                                            <input id="cm_one_mu" type="text" inputmode="decimal" name="cm_one_mu" form="analysis-form"
                                                   value="{{ $sel['one_mu'] }}" class="form-control form-control-sm" data-run="one">
                                        </div>
                                        <div class="col-auto">
                                            <button type="submit" name="cm_run" value="one" form="analysis-form" formaction="{{ $actionUrl }}" class="btn btn-primary btn-sm" data-run-btn="one">
                                                <i class="bi bi-play-fill me-1"></i> Jalankan
                                            </button>
                                        </div>
                                    </div>
                                @else
                                    <div class="alert alert-secondary small mb-0">Belum ada variabel numerik.</div>
                                @endif
                                @break

                            @case('independent')
                                <p class="small text-secondary">Membandingkan rata-rata <strong>satu variabel numerik</strong> antara <strong>dua kelompok</strong> yang saling bebas (mis. IPK laki-laki vs perempuan).</p>
                                @if ($canGroup)
                                    <div class="row g-2 align-items-end">
                                        <div class="col-md-3">
                                            <label class="form-label small mb-1" for="cm_ind_var">Variabel numerik (test variable)</label>
                                            <select id="cm_ind_var" name="cm_ind_var" form="analysis-form" class="form-select form-select-sm">
                                                @foreach ($numericCols as $c)
                                                    <option value="{{ $c->id }}" @selected($sel['ind_var'] === $c->id)>{{ $c->column_name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label small mb-1" for="cm_ind_group">Variabel pengelompok</label>
                                            <select id="cm_ind_group" name="cm_ind_group" form="analysis-form" class="form-select form-select-sm">
                                                @foreach ($groupable as $g)
                                                    <option value="{{ $g['id'] }}" @selected($sel['ind_group'] === $g['id'])>{{ $g['name'] }} ({{ count($g['values']) }} kategori)</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-6 col-md-2">
                                            <label class="form-label small mb-1" for="cm_ind_g1">Kelompok 1</label>
                                            <select id="cm_ind_g1" name="cm_ind_g1" form="analysis-form" class="form-select form-select-sm">
                                                @foreach (($groupable[$sel['ind_group']]['values'] ?? []) as $v)
                                                    <option value="{{ $v['value'] }}" @selected($sel['ind_g1'] === $v['value'])>{{ $v['value'] }} (n={{ $v['count'] }})</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-6 col-md-2">
                                            <label class="form-label small mb-1" for="cm_ind_g2">Kelompok 2</label>
                                            <select id="cm_ind_g2" name="cm_ind_g2" form="analysis-form" class="form-select form-select-sm">
                                                @foreach (($groupable[$sel['ind_group']]['values'] ?? []) as $v)
                                                    <option value="{{ $v['value'] }}" @selected($sel['ind_g2'] === $v['value'])>{{ $v['value'] }} (n={{ $v['count'] }})</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-auto">
                                            <button type="submit" name="cm_run" value="independent" form="analysis-form" formaction="{{ $actionUrl }}" class="btn btn-primary btn-sm">
                                                <i class="bi bi-play-fill me-1"></i> Jalankan
                                            </button>
                                        </div>
                                    </div>
                                @else
                                    <div class="alert alert-secondary small mb-0">Butuh variabel numerik dan variabel pengelompok (kategorik dengan 2–20 kategori).
                                        @can('update', $dataset) Atur tipe variabel di <a href="{{ route('datasets.columns', $dataset) }}">Atur variabel</a>. @endcan</div>
                                @endif
                                @break

                            @case('paired')
                                <p class="small text-secondary">Membandingkan rata-rata <strong>dua variabel numerik pada subjek yang sama</strong> (mis. nilai sebelum vs sesudah). Selisih = variabel 1 − variabel 2.</p>
                                @if ($canPair)
                                    <div class="row g-2 align-items-end">
                                        <div class="col-md-4">
                                            <label class="form-label small mb-1" for="cm_pair_a">Variabel 1</label>
                                            <select id="cm_pair_a" name="cm_pair_a" form="analysis-form" class="form-select form-select-sm">
                                                @foreach ($numericCols as $c)
                                                    <option value="{{ $c->id }}" @selected($sel['pair_a'] === $c->id)>{{ $c->column_name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small mb-1" for="cm_pair_b">Variabel 2</label>
                                            <select id="cm_pair_b" name="cm_pair_b" form="analysis-form" class="form-select form-select-sm">
                                                @foreach ($numericCols as $c)
                                                    <option value="{{ $c->id }}" @selected($sel['pair_b'] === $c->id)>{{ $c->column_name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-auto">
                                            <button type="submit" name="cm_run" value="paired" form="analysis-form" formaction="{{ $actionUrl }}" class="btn btn-primary btn-sm">
                                                <i class="bi bi-play-fill me-1"></i> Jalankan
                                            </button>
                                        </div>
                                    </div>
                                @else
                                    <div class="alert alert-secondary small mb-0">Butuh minimal dua variabel numerik.</div>
                                @endif
                                @break

                            @case('anova')
                                <p class="small text-secondary">Membandingkan rata-rata <strong>satu variabel numerik</strong> pada <strong>dua kelompok atau lebih</strong>, lengkap dengan uji Levene, Welch, dan post hoc Bonferroni.</p>
                                @if ($canGroup)
                                    <div class="row g-2 align-items-end">
                                        <div class="col-md-4">
                                            <label class="form-label small mb-1" for="cm_anova_var">Variabel numerik (dependent)</label>
                                            <select id="cm_anova_var" name="cm_anova_var" form="analysis-form" class="form-select form-select-sm">
                                                @foreach ($numericCols as $c)
                                                    <option value="{{ $c->id }}" @selected($sel['anova_var'] === $c->id)>{{ $c->column_name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small mb-1" for="cm_anova_group">Variabel pengelompok (factor)</label>
                                            <select id="cm_anova_group" name="cm_anova_group" form="analysis-form" class="form-select form-select-sm">
                                                @foreach ($groupable as $g)
                                                    <option value="{{ $g['id'] }}" @selected($sel['anova_group'] === $g['id'])>{{ $g['name'] }} ({{ count($g['values']) }} kategori)</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-auto">
                                            <button type="submit" name="cm_run" value="anova" form="analysis-form" formaction="{{ $actionUrl }}" class="btn btn-primary btn-sm">
                                                <i class="bi bi-play-fill me-1"></i> Jalankan
                                            </button>
                                        </div>
                                    </div>
                                @else
                                    <div class="alert alert-secondary small mb-0">Butuh variabel numerik dan variabel pengelompok (kategorik dengan 2–20 kategori).
                                        @can('update', $dataset) Atur tipe variabel di <a href="{{ route('datasets.columns', $dataset) }}">Atur variabel</a>. @endcan</div>
                                @endif
                                @break
                        @endswitch
                    </div>

                    {{-- ----------------------------------------------- Hasil --}}
                    @if ($cm['tab'] === $key)
                        @if ($cm['error'])
                            <div class="alert alert-warning mt-3 mb-0 small"><i class="bi bi-exclamation-triangle me-1"></i> {{ $cm['error'] }}</div>
                        @elseif ($cm['result'])
                            @php $res = $cm['result']; @endphp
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
                                    <li>Sig. yang tercetak tebal berwarna biru berarti signifikan pada α = {{ rtrim(rtrim(number_format($alpha, 2, '.', ''), '0'), '.') }}. Sel kosong diabaikan. Hasil dihitung dari baris yang lolos filter.</li>
                                </ul>
                            </div>
                        @endif
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</div>
