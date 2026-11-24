{{--
    Menu Analyze > Correlate: Bivariate, Partial, Distances.
    Dipakai dua kali oleh analysis.blade.php:
      $part = 'dialogs' : kotak dialog (modal) yang dibuka dari menu Analyze
      $part = 'output'  : kartu hasil di bagian Output
    Variabel: $co (hasil CorrelateAnalyzer::build)
--}}
@php
    $alpha = 1 - $co['conf'] / 100;
    $sel = $co['selected'];
    $numericCols = $co['numeric'];
    $canBivariate = $numericCols->count() >= 2;
    $canPartial = $numericCols->count() >= 3;
    $action = route('datasets.analysis', $dataset).'#correlate';
@endphp

@if ($part === 'dialogs')
    @php
        $colOpts = $numericCols->map(fn ($c) => [$c->id, $c->column_name])->values()->all();
        $methodOpts = collect($co['methods'])->map(fn ($text, $value) => [$value, $text])->values()->all();
        $measureOpts = collect($co['measures'])->map(fn ($text, $value) => [$value, $text])->values()->all();
        $labelOpts = array_merge([[0, 'Nomor baris']], $co['labelColumns']->map(fn ($c) => [$c->id, $c->column_name])->values()->all());
        $caseOpts = collect($co['caseOptions'])->map(fn ($n) => [$n, $n.' pertama'])->values()->all();
    @endphp

    @if ($co['ran'] !== null)
        <input type="hidden" name="co_prev" value="{{ $co['ran'] }}" form="analysis-form">
    @endif
    <input type="hidden" id="co-conf" name="co_conf" value="{{ $co['conf'] }}" form="analysis-form">

    <x-spss.dialog id="dlg-co-bivariate" title="Bivariate Correlations" icon="bi-graph-up-arrow" run-name="co_run" run-value="bivariate" :action="$action" :can-run="$canBivariate" size="modal-lg"
                   help="Mengukur <strong>kekuatan dan arah hubungan</strong> antar dua variabel numerik. Pilih dua variabel atau lebih untuk mendapatkan matriks korelasi.">
        @if ($canBivariate)
            <div class="row g-3">
                <div class="col-md-7"><x-spss.varlist name="co_bi_vars[]" label="Variabel (pilih 2 atau lebih)" :columns="$numericCols" :checked="$sel['bi_vars']" /></div>
                <div class="col-md-5"><x-spss.select name="co_bi_method" label="Correlation coefficients" :options="$methodOpts" :selected="$sel['bi_method']" /></div>
            </div>
            <x-spss.conf family="co" :levels="$co['confLevels']" :value="$co['conf']" />
        @else
            <div class="alert alert-secondary small mb-0">Butuh minimal dua variabel numerik.</div>
        @endif
    </x-spss.dialog>

    <x-spss.dialog id="dlg-co-partial" title="Partial Correlations" icon="bi-link-45deg" run-name="co_run" run-value="partial" :action="$action" :can-run="$canPartial" size="modal-lg"
                   help="Mengukur hubungan <strong>dua variabel setelah pengaruh variabel lain (kontrol) dihilangkan</strong>, mis. hubungan nilai ujian dan IPK dengan jam belajar dikendalikan.">
        @if ($canPartial)
            <div class="row g-3">
                <div class="col-md-5">
                    <div class="mb-3"><x-spss.select name="co_pa_x" label="Variabel 1" :options="$colOpts" :selected="$sel['pa_x']" /></div>
                    <x-spss.select name="co_pa_y" label="Variabel 2" :options="$colOpts" :selected="$sel['pa_y']" />
                </div>
                <div class="col-md-7"><x-spss.varlist name="co_pa_ctrl[]" label="Controlling for (variabel kontrol)" :columns="$numericCols" :checked="$sel['pa_ctrl']" dkey="ctrl" /></div>
            </div>
            <x-spss.conf family="co" :levels="$co['confLevels']" :value="$co['conf']" />
        @else
            <div class="alert alert-secondary small mb-0">Butuh minimal tiga variabel numerik (dua yang dikorelasikan dan satu kontrol).</div>
        @endif
    </x-spss.dialog>

    <x-spss.dialog id="dlg-co-distance" title="Distances" icon="bi-rulers" run-name="co_run" run-value="distance" :action="$action" :can-run="$canBivariate" size="modal-lg"
                   help="Menghitung <strong>jarak atau kemiripan antar kasus (baris)</strong> berdasarkan variabel terpilih. Makin kecil jarak, makin mirip dua kasus.">
        @if ($canBivariate)
            <div class="row g-3">
                <div class="col-md-6"><x-spss.varlist name="co_di_vars[]" label="Variabel (pilih 2 atau lebih)" :columns="$numericCols" :checked="$sel['di_vars']" /></div>
                <div class="col-md-6">
                    <div class="mb-2"><x-spss.select name="co_di_measure" label="Measure (ukuran jarak)" :options="$measureOpts" :selected="$sel['di_measure']" /></div>
                    <div class="mb-2"><x-spss.select name="co_di_label" label="Label cases by" :options="$labelOpts" :selected="$sel['di_label']" /></div>
                    <div class="mb-2"><x-spss.select name="co_di_n" label="Number of cases" :options="$caseOpts" :selected="$sel['di_n']" /></div>
                    <label class="form-check small mb-0">
                        <input type="checkbox" class="form-check-input" name="co_di_std" value="1" form="analysis-form" @checked($sel['di_std'])>
                        <span class="form-check-label">Standardize values (z-score)</span>
                    </label>
                </div>
            </div>
            <x-spss.conf family="co" :levels="$co['confLevels']" :value="$co['conf']" />
        @else
            <div class="alert alert-secondary small mb-0">Butuh minimal dua variabel numerik.</div>
        @endif
    </x-spss.dialog>
@endif

@if ($part === 'output' && ($co['error'] || $co['result']))
    @php
        $alphaText = rtrim(rtrim(number_format($alpha, 2, '.', ''), '0'), '.');
        $isDistance = ($co['result']['test'] ?? null) === 'distance';
    @endphp
    <div class="card mb-4 test-card" id="correlate">
        <div class="card-header py-3 fw-semibold">
            <i class="bi bi-diagram-2 me-1"></i> Correlate
            <span class="text-secondary fw-normal small ms-1">korelasi dan jarak</span>
        </div>
        <div class="card-body">
            @if ($co['error'])
                <div class="alert alert-warning mb-0 small"><i class="bi bi-exclamation-triangle me-1"></i> {{ $co['error'] }}</div>
            @else
                @include('datasets.partials.test-result', [
                    'res' => $co['result'],
                    'alpha' => $alpha,
                    'sigNote' => $isDistance
                        ? 'Hasil dihitung dari baris yang lolos filter.'
                        : 'Sig. yang tercetak tebal berwarna biru berarti signifikan pada α = '.$alphaText.'. Hasil dihitung dari baris yang lolos filter.',
                ])
            @endif
        </div>
    </div>
@endif
