{{--
    Menu Analyze > General Linear Model: Univariate, Multivariate, Repeated Measures (Define Factor(s)).
    Dipakai dua kali oleh analysis.blade.php:
      $part = 'dialogs' : kotak dialog (modal) yang dibuka dari menu Analyze
      $part = 'output'  : kartu hasil di bagian Output
    Semua kontrol terhubung ke form #analysis-form (atribut `form`) sehingga filter data ikut terbawa.
    Variabel: $gl (hasil GlmAnalyzer::build)
--}}
@php
    $alpha = 1 - $gl['conf'] / 100;
    $sel = $gl['selected'];
    $numericCols = $gl['numeric'];
    $factors = $gl['factors'];
    $canNumeric = $numericCols->isNotEmpty();
    $canMulti = $numericCols->count() >= 2;
    $action = route('datasets.analysis', $dataset).'#general-linear-model';
@endphp

@if ($part === 'dialogs')
    @php
        $factorCols = collect($factors)->map(fn ($f) => (object) ['id' => $f['id'], 'column_name' => $f['name']])->values();
        $factorSuffix = collect($factors)->mapWithKeys(fn ($f) => [$f['id'] => count($f['values']).' kategori'])->all();
        $numOpts = $numericCols->map(fn ($c) => [$c->id, $c->column_name])->values()->all();
        $need = 'Butuh variabel numerik (dependen) dan, bila ingin memakai faktor, variabel kategorik dengan 2–15 kategori.';
        $rm = $sel['rm'];
        $rmDefs = [['name' => $rm['f1_name'], 'levels' => $rm['f1_lv']]];
        if ($rm['f2_lv'] >= 2) { $rmDefs[] = ['name' => $rm['f2_name'], 'levels' => $rm['f2_lv']]; }
        $rmCombos = \App\Services\Dataset\GlmDesign::cartesian(array_column($rmDefs, 'levels'));
        $canRm = $numericCols->count() >= 2;
    @endphp

    @if ($gl['ran'] !== null)
        <input type="hidden" name="gl_prev" value="{{ $gl['ran'] }}" form="analysis-form">
    @endif
    <input type="hidden" id="gl-conf" name="gl_conf" value="{{ $gl['conf'] }}" form="analysis-form">

    {{-- ===================== Univariate ===================== --}}
    <x-spss.dialog id="dlg-gl-univariate" title="GLM: Univariate" icon="bi-diagram-3" run-name="gl_run" run-value="univariate" :action="$action" :can-run="$canNumeric" size="modal-lg"
                   help="Menguji pengaruh <strong>faktor</strong> (kategorik) dan <strong>kovariat</strong> (numerik) terhadap <strong>satu variabel dependen</strong>: ANOVA, ANOVA faktorial, ANCOVA, atau regresi. Jumlah kuadrat <strong>Type III</strong> seperti bawaan SPSS.">
        <div data-glm-dialog>
        @if ($canNumeric)
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label small mb-1" for="gl_un_dep">Dependent Variable</label>
                    <select id="gl_un_dep" name="gl_un_dep" form="analysis-form" class="form-select form-select-sm" data-glm-role="dep">
                        @foreach ($numOpts as [$value, $text])
                            <option value="{{ $value }}" data-glv="{{ $value }}" @selected((int) ($sel['un']['dep'][0] ?? 0) === (int) $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4" data-glm-role="fix">
                    <x-spss.varlist name="gl_un_fix[]" label="Fixed Factor(s)" :columns="$factorCols" :checked="$sel['un']['fix']" :suffix="$factorSuffix" dkey="glv" />
                </div>
                <div class="col-md-4" data-glm-role="cov">
                    <x-spss.varlist name="gl_un_cov[]" label="Covariate(s)" :columns="$numericCols" :checked="$sel['un']['cov']" dkey="glv" />
                </div>
            </div>
            @include('datasets.partials.glm-options', ['gl' => $gl, 'prefix' => 'gl_un', 'test' => 'univariate', 'sel' => $sel['un']])
        @else
            <div class="alert alert-secondary small mb-0">{{ $need }}
                @can('update', $dataset) Atur tipe variabel di <a href="{{ route('datasets.columns', $dataset) }}">Atur variabel</a>. @endcan</div>
        @endif
        </div>
    </x-spss.dialog>

    {{-- ===================== Multivariate ===================== --}}
    <x-spss.dialog id="dlg-gl-multivariate" title="GLM: Multivariate" icon="bi-diagram-3-fill" run-name="gl_run" run-value="multivariate" :action="$action" :can-run="$canMulti" size="modal-lg"
                   help="Menguji pengaruh faktor dan kovariat terhadap <strong>dua variabel dependen atau lebih sekaligus</strong> (MANOVA/MANCOVA): Pillai's Trace, Wilks' Lambda, Hotelling's Trace, Roy's Largest Root, disertai uji univariat tiap variabel.">
        <div data-glm-dialog>
        @if ($canMulti)
            <div class="row g-3">
                <div class="col-md-4" data-glm-role="dep">
                    <x-spss.varlist name="gl_mv_dep[]" label="Dependent Variables (≥ 2)" :columns="$numericCols" :checked="$sel['mv']['dep']" dkey="glv" />
                </div>
                <div class="col-md-4" data-glm-role="fix">
                    <x-spss.varlist name="gl_mv_fix[]" label="Fixed Factor(s)" :columns="$factorCols" :checked="$sel['mv']['fix']" :suffix="$factorSuffix" dkey="glv" />
                </div>
                <div class="col-md-4" data-glm-role="cov">
                    <x-spss.varlist name="gl_mv_cov[]" label="Covariate(s)" :columns="$numericCols" :checked="$sel['mv']['cov']" dkey="glv" />
                </div>
            </div>
            @include('datasets.partials.glm-options', ['gl' => $gl, 'prefix' => 'gl_mv', 'test' => 'multivariate', 'sel' => $sel['mv']])
        @else
            <div class="alert alert-secondary small mb-0">GLM Multivariate membutuhkan minimal dua variabel numerik.
                @can('update', $dataset) Atur tipe variabel di <a href="{{ route('datasets.columns', $dataset) }}">Atur variabel</a>. @endcan</div>
        @endif
        </div>
    </x-spss.dialog>

    {{-- ===================== Repeated Measures ===================== --}}
    <x-spss.dialog id="dlg-gl-repeated" title="GLM: Repeated Measures" icon="bi-arrow-repeat" run-name="gl_run" run-value="repeated" :action="$action" :can-run="$canRm" size="modal-lg"
                   help="Untuk <strong>subjek yang sama diukur berulang</strong> (mis. nilai pada waktu 1, 2, 3). <strong>Langkah 1 — Define Factor(s)</strong>: beri nama dan jumlah level faktor dalam-subjek. <strong>Langkah 2</strong>: pilih variabel untuk tiap level, lalu (opsional) faktor antar-subjek dan kovariat. Hasil: uji multivariat, Mauchly, koreksi Greenhouse-Geisser/Huynh-Feldt, dan kontras polinomial.">
        <div data-glm-dialog>
        @if ($canRm)
            <div class="fw-medium small mb-1">1. Define Factor(s)</div>
            <div class="row g-2 align-items-end mb-3">
                <div class="col-sm-4">
                    <label class="form-label small mb-1" for="gl_rm_f1_name">Within-Subject Factor Name</label>
                    <input id="gl_rm_f1_name" type="text" name="gl_rm_f1_name" form="analysis-form" value="{{ $rm['f1_name'] }}" maxlength="20" class="form-control form-control-sm" data-reset="faktor1" data-rm-def>
                </div>
                <div class="col-sm-2">
                    <label class="form-label small mb-1" for="gl_rm_f1_lv">Number of Levels</label>
                    <input id="gl_rm_f1_lv" type="number" min="2" max="12" name="gl_rm_f1_lv" form="analysis-form" value="{{ $rm['f1_lv'] }}" class="form-control form-control-sm" data-rm-def>
                </div>
                <div class="col-sm-4">
                    <label class="form-label small mb-1" for="gl_rm_f2_name">Faktor ke-2 (opsional)</label>
                    <input id="gl_rm_f2_name" type="text" name="gl_rm_f2_name" form="analysis-form" value="{{ $rm['f2_name'] }}" maxlength="20" class="form-control form-control-sm" data-reset="faktor2" data-rm-def>
                </div>
                <div class="col-sm-2">
                    <label class="form-label small mb-1" for="gl_rm_f2_lv">Levels</label>
                    <input id="gl_rm_f2_lv" type="number" min="2" max="6" name="gl_rm_f2_lv" form="analysis-form" value="{{ $rm['f2_lv'] >= 2 ? $rm['f2_lv'] : '' }}" placeholder="—" class="form-control form-control-sm" data-rm-def>
                </div>
            </div>

            <div class="fw-medium small mb-1">2. Repeated Measures</div>
            <div class="small text-secondary mb-1">Within-Subjects Variables (<span id="gl-rm-names">{{ implode(',', array_column($rmDefs, 'name')) }}</span>) — pilih satu variabel numerik untuk tiap kombinasi level (maksimal {{ $gl['rmMaxSlots'] }}).</div>
            <div id="gl-rm-slots" class="row g-2 mb-3" data-options='@json($numOpts)' data-max="{{ $gl['rmMaxSlots'] }}">
                @foreach ($rmCombos as $s => $idx)
                    <div class="col-sm-6 col-md-4">
                        <label class="form-label small mb-0 text-secondary" for="gl_rm_slot_{{ $s }}">{{ implode(', ', array_map(fn ($f, $i) => $rmDefs[$f]['name'].'='.($i + 1), array_keys($idx), $idx)) }}</label>
                        <select id="gl_rm_slot_{{ $s }}" name="gl_rm_slots[]" form="analysis-form" class="form-select form-select-sm" data-glm-role="slot">
                            @foreach ($numOpts as [$value, $text])
                                <option value="{{ $value }}" data-glv="{{ $value }}" @selected((int) ($rm['slots'][$s] ?? 0) === (int) $value)>{{ $text }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            </div>

            <div class="row g-3">
                <div class="col-md-6" data-glm-role="btw">
                    <x-spss.varlist name="gl_rm_btw[]" label="Between-Subjects Factor(s)" :columns="$factorCols" :checked="$rm['btw']" :suffix="$factorSuffix" dkey="glv" />
                </div>
                <div class="col-md-6" data-glm-role="cov">
                    <x-spss.varlist name="gl_rm_cov[]" label="Covariate(s)" :columns="$numericCols" :checked="$rm['cov']" dkey="glv" />
                </div>
            </div>
            @include('datasets.partials.glm-options', ['gl' => $gl, 'prefix' => 'gl_rm', 'test' => 'repeated', 'sel' => $rm])
        @else
            <div class="alert alert-secondary small mb-0">Repeated Measures membutuhkan minimal dua variabel numerik (satu per level).
                @can('update', $dataset) Atur tipe variabel di <a href="{{ route('datasets.columns', $dataset) }}">Atur variabel</a>. @endcan</div>
        @endif
        </div>
    </x-spss.dialog>
@endif

@if ($part === 'output' && ($gl['error'] || $gl['result']))
    @php $alphaText = rtrim(rtrim(number_format($alpha, 2, '.', ''), '0'), '.'); @endphp
    <div class="card mb-4 test-card" id="general-linear-model">
        <div class="card-header py-3 fw-semibold">
            <i class="bi bi-diagram-3 me-1"></i> General Linear Model
            <span class="text-secondary fw-normal small ms-1">univariate · multivariate · repeated measures</span>
        </div>
        <div class="card-body">
            @if ($gl['error'])
                <div class="alert alert-warning mb-0 small"><i class="bi bi-exclamation-triangle me-1"></i> {{ $gl['error'] }}</div>
            @else
                @include('datasets.partials.test-result', [
                    'res' => $gl['result'],
                    'alpha' => $alpha,
                    'sigNote' => 'Sig. yang tercetak tebal berwarna biru berarti signifikan pada α = '.$alphaText.'. Rumus mengikuti SPSS (General Linear Model). Hasil dihitung dari baris yang lolos filter.',
                ])
            @endif
        </div>
    </div>
@endif
