{{--
    Menu Analyze > Compare Means: Means, One-Sample T Test, Independent-Samples T Test, Paired-Samples T Test, One-Way ANOVA.
    Dipakai dua kali oleh analysis.blade.php:
      $part = 'dialogs' : kotak dialog (modal) yang dibuka dari menu Analyze
      $part = 'output'  : kartu hasil di bagian Output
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
    $factors = $cm['factors'];
    $canMeans = $numericCols->isNotEmpty() && $factors !== [];
    $action = route('datasets.analysis', $dataset).'#compare-means';
@endphp

@if ($part === 'dialogs')
    @php
        $colOpts = $numericCols->map(fn ($c) => [$c->id, $c->column_name])->values()->all();
        $groupOpts = collect($groupable)->map(fn ($g) => [$g['id'], $g['name'].' ('.count($g['values']).' kategori)'])->values()->all();
        $valueOpts = collect($groupable[$sel['ind_group']]['values'] ?? [])->map(fn ($v) => [$v['value'], $v['value'].' (n='.$v['count'].')'])->values()->all();
        $needGroup = 'Butuh variabel numerik dan variabel pengelompok (kategorik dengan 2–20 kategori).';
    @endphp

    @if ($cm['ran'] !== null)
        <input type="hidden" name="cm_prev" value="{{ $cm['ran'] }}" form="analysis-form">
    @endif
    {{-- Nilai tingkat kepercayaan yang dikirim (diatur lewat "Options…" di tiap dialog) --}}
    <input type="hidden" id="cm-conf" name="cm_conf" value="{{ $cm['conf'] }}" form="analysis-form">

    <x-spss.dialog id="dlg-cm-means" title="Means" icon="bi-table" run-name="cm_run" run-value="means" :action="$action" :can-run="$canMeans"
                   help="Menampilkan <strong>rata-rata</strong> (beserta jumlah data dan simpangan baku) variabel numerik pada tiap kategori variabel independen.">
        @if ($canMeans)
            @php
                $factorCols = collect($factors)->map(fn ($f) => (object) ['id' => $f['id'], 'column_name' => $f['name']])->values();
                $factorSuffix = collect($factors)->mapWithKeys(fn ($f) => [$f['id'] => count($f['values']).' kategori'])->all();
            @endphp
            <div class="row g-3">
                <div class="col-md-6"><x-spss.varlist name="cm_means_dep[]" label="Dependent List" :columns="$numericCols" :checked="$sel['means_dep']" /></div>
                <div class="col-md-6"><x-spss.varlist name="cm_means_ind[]" label="Independent List (Layer 1 of 1)" :columns="$factorCols" :checked="$sel['means_ind']" :suffix="$factorSuffix" /></div>
            </div>
        @else
            <div class="alert alert-secondary small mb-0">Butuh variabel numerik dan variabel independen (kategorik dengan 2–30 kategori).
                @can('update', $dataset) Atur tipe variabel di <a href="{{ route('datasets.columns', $dataset) }}">Atur variabel</a>. @endcan</div>
        @endif
    </x-spss.dialog>

    <x-spss.dialog id="dlg-cm-one" title="One-Sample T Test" icon="bi-bullseye" run-name="cm_run" run-value="one" :action="$action" :can-run="$canNumeric"
                   help="Membandingkan rata-rata <strong>satu variabel</strong> dengan sebuah nilai acuan (test value).">
        @if ($canNumeric)
            <div class="row g-3">
                <div class="col-md-7"><x-spss.select name="cm_one_var" label="Variabel yang diuji (test variable)" :options="$colOpts" :selected="$sel['one_var']" /></div>
                <div class="col-md-5">
                    <label class="form-label small mb-1" for="cm_one_mu">Nilai uji (test value)</label>
                    <input id="cm_one_mu" type="text" inputmode="decimal" name="cm_one_mu" form="analysis-form" value="{{ $sel['one_mu'] }}" class="form-control form-control-sm" data-reset="0">
                </div>
            </div>
            <x-spss.conf family="cm" :levels="$cm['confLevels']" :value="$cm['conf']" />
        @else
            <div class="alert alert-secondary small mb-0">Belum ada variabel numerik.</div>
        @endif
    </x-spss.dialog>

    <x-spss.dialog id="dlg-cm-independent" title="Independent-Samples T Test" icon="bi-people" run-name="cm_run" run-value="independent" :action="$action" :can-run="$canGroup" size="modal-lg"
                   help="Membandingkan rata-rata <strong>satu variabel numerik</strong> antara <strong>dua kelompok</strong> yang saling bebas (mis. IPK laki-laki vs perempuan).">
        @if ($canGroup)
            <div class="row g-3">
                <div class="col-md-6"><x-spss.select name="cm_ind_var" label="Variabel numerik (test variable)" :options="$colOpts" :selected="$sel['ind_var']" /></div>
                <div class="col-md-6"><x-spss.select name="cm_ind_group" label="Variabel pengelompok (grouping variable)" :options="$groupOpts" :selected="$sel['ind_group']" /></div>
                <div class="col-12"><div class="small fw-medium">Define Groups</div></div>
                <div class="col-6"><x-spss.select name="cm_ind_g1" label="Kelompok 1" :options="$valueOpts" :selected="$sel['ind_g1']" /></div>
                <div class="col-6"><x-spss.select name="cm_ind_g2" label="Kelompok 2" :options="$valueOpts" :selected="$sel['ind_g2']" /></div>
            </div>
            <x-spss.conf family="cm" :levels="$cm['confLevels']" :value="$cm['conf']" />
        @else
            <div class="alert alert-secondary small mb-0">{{ $needGroup }}
                @can('update', $dataset) Atur tipe variabel di <a href="{{ route('datasets.columns', $dataset) }}">Atur variabel</a>. @endcan</div>
        @endif
    </x-spss.dialog>

    <x-spss.dialog id="dlg-cm-paired" title="Paired-Samples T Test" icon="bi-arrow-left-right" run-name="cm_run" run-value="paired" :action="$action" :can-run="$canPair"
                   help="Membandingkan rata-rata <strong>dua variabel numerik pada subjek yang sama</strong> (mis. nilai sebelum vs sesudah). Selisih = variabel 1 − variabel 2.">
        @if ($canPair)
            <div class="row g-3">
                <div class="col-6"><x-spss.select name="cm_pair_a" label="Variabel 1" :options="$colOpts" :selected="$sel['pair_a']" /></div>
                <div class="col-6"><x-spss.select name="cm_pair_b" label="Variabel 2" :options="$colOpts" :selected="$sel['pair_b']" /></div>
            </div>
            <x-spss.conf family="cm" :levels="$cm['confLevels']" :value="$cm['conf']" />
        @else
            <div class="alert alert-secondary small mb-0">Butuh minimal dua variabel numerik.</div>
        @endif
    </x-spss.dialog>

    <x-spss.dialog id="dlg-cm-anova" title="One-Way ANOVA" icon="bi-bar-chart-steps" run-name="cm_run" run-value="anova" :action="$action" :can-run="$canGroup"
                   help="Membandingkan rata-rata <strong>satu variabel numerik</strong> pada <strong>dua kelompok atau lebih</strong>, lengkap dengan uji Levene, Welch, dan post hoc Bonferroni.">
        @if ($canGroup)
            <div class="row g-3">
                <div class="col-md-6"><x-spss.select name="cm_anova_var" label="Variabel numerik (dependent list)" :options="$colOpts" :selected="$sel['anova_var']" /></div>
                <div class="col-md-6"><x-spss.select name="cm_anova_group" label="Variabel pengelompok (factor)" :options="$groupOpts" :selected="$sel['anova_group']" /></div>
            </div>
            <x-spss.conf family="cm" :levels="$cm['confLevels']" :value="$cm['conf']" />
        @else
            <div class="alert alert-secondary small mb-0">{{ $needGroup }}
                @can('update', $dataset) Atur tipe variabel di <a href="{{ route('datasets.columns', $dataset) }}">Atur variabel</a>. @endcan</div>
        @endif
    </x-spss.dialog>
@endif

@if ($part === 'output' && ($cm['error'] || $cm['result']))
    @php $alphaText = rtrim(rtrim(number_format($alpha, 2, '.', ''), '0'), '.'); @endphp
    <div class="card mb-4 test-card" id="compare-means">
        <div class="card-header py-3 fw-semibold">
            <i class="bi bi-arrow-left-right me-1"></i> Compare Means
            <span class="text-secondary fw-normal small ms-1">uji beda rata-rata</span>
        </div>
        <div class="card-body">
            @if ($cm['error'])
                <div class="alert alert-warning mb-0 small"><i class="bi bi-exclamation-triangle me-1"></i> {{ $cm['error'] }}</div>
            @else
                @include('datasets.partials.test-result', [
                    'res' => $cm['result'],
                    'alpha' => $alpha,
                    'sigNote' => 'Sig. yang tercetak tebal berwarna biru berarti signifikan pada α = '.$alphaText.'. Sel kosong diabaikan. Hasil dihitung dari baris yang lolos filter.',
                ])
            @endif
        </div>
    </div>
@endif
