{{--
    Menu Analyze > Loglinear: General, Logit, Model Selection.
    Dipakai dua kali oleh analysis.blade.php:
      $part = 'dialogs' : kotak dialog (modal) yang dibuka dari menu Analyze
      $part = 'output'  : kartu hasil di bagian Output
    Variabel: $lo (hasil LoglinearAnalyzer::build)
--}}
@php
    $alpha = 1 - $lo['conf'] / 100;
    $sel = $lo['selected'];
    $factors = $lo['factors'];
    $levelCounts = $lo['levelCounts'];
    $canRun = $factors->count() >= 2;
    $action = route('datasets.analysis', $dataset).'#loglinear';
    $needTwo = 'Butuh minimal dua variabel kategorik, masing-masing dengan 2–'.$lo['maxLevels'].' kategori.';
@endphp

@if ($part === 'dialogs')
    @php
        $factorOpts = $factors->map(fn ($c) => [$c->id, $c->column_name])->values()->all();
        $generalOpts = collect($lo['generalModels'])->map(fn ($text, $value) => [$value, $text])->values()->all();
        $logitOpts = collect($lo['logitModels'])->map(fn ($text, $value) => [$value, $text])->values()->all();
    @endphp

    @if ($lo['ran'] !== null)
        <input type="hidden" name="lo_prev" value="{{ $lo['ran'] }}" form="analysis-form">
    @endif
    <input type="hidden" id="lo-conf" name="lo_conf" value="{{ $lo['conf'] }}" form="analysis-form">

    <x-spss.dialog id="dlg-lo-general" title="General Loglinear Analysis" icon="bi-grid-3x3-gap" run-name="lo_run" run-value="general" :action="$action" :can-run="$canRun" size="modal-lg"
                   help="Memodelkan <strong>frekuensi sel</strong> tabel silang dua sampai empat variabel kategorik dan menguji efek utama serta interaksinya. Cocok untuk melihat apakah variabel-variabel saling berasosiasi.">
        @if ($canRun)
            <div class="row g-3">
                <div class="col-md-7"><x-spss.varlist name="lo_ge_vars[]" :label="'Factor(s) (pilih 2–'.$lo['maxFactors'].'), angka = jumlah kategori'" :columns="$factors" :checked="$sel['ge_vars']" :suffix="$levelCounts" /></div>
                <div class="col-md-5"><x-spss.select name="lo_ge_model" label="Model" :options="$generalOpts" :selected="$sel['ge_model']" /></div>
            </div>
            @if ($lo['skipped'] !== [])
                <div class="small text-secondary mt-2"><i class="bi bi-exclamation-circle me-1"></i> Tidak ditampilkan karena lebih dari {{ $lo['maxLevels'] }} kategori: {{ implode(', ', $lo['skipped']) }}.</div>
            @endif
            <x-spss.conf family="lo" :levels="$lo['confLevels']" :value="$lo['conf']" />
        @else
            <div class="alert alert-secondary small mb-0">{{ $needTwo }}</div>
        @endif
    </x-spss.dialog>

    <x-spss.dialog id="dlg-lo-logit" title="Logit Loglinear Analysis" icon="bi-percent" run-name="lo_run" run-value="logit" :action="$action" :can-run="$canRun" size="modal-lg"
                   help="Memodelkan <strong>peluang kategori satu variabel dependen</strong> berdasarkan faktor independen, mis. status kelulusan menurut jurusan dan jenis kelamin. Hasilnya berupa rasio odds (Exp(B)).">
        @if ($canRun)
            <div class="row g-3">
                <div class="col-md-5">
                    <div class="mb-3"><x-spss.select name="lo_lg_dep" label="Dependent" :options="$factorOpts" :selected="$sel['lg_dep']" /></div>
                    <x-spss.select name="lo_lg_model" label="Model" :options="$logitOpts" :selected="$sel['lg_model']" />
                </div>
                <div class="col-md-7"><x-spss.varlist name="lo_lg_ind[]" :label="'Factor(s) independen (pilih 1–'.($lo['maxFactors'] - 1).'), angka = jumlah kategori'" :columns="$factors" :checked="$sel['lg_ind']" dkey="lgind" :suffix="$levelCounts" /></div>
            </div>
            <x-spss.conf family="lo" :levels="$lo['confLevels']" :value="$lo['conf']" />
        @else
            <div class="alert alert-secondary small mb-0">Butuh minimal dua variabel kategorik (satu dependen dan satu independen), masing-masing dengan 2–{{ $lo['maxLevels'] }} kategori.</div>
        @endif
    </x-spss.dialog>

    <x-spss.dialog id="dlg-lo-selection" title="Model Selection Loglinear Analysis" icon="bi-funnel" run-name="lo_run" run-value="selection" :action="$action" :can-run="$canRun"
                   help="Mencari <strong>model paling sederhana yang masih cocok</strong> dengan data lewat eliminasi mundur: mulai dari semua interaksi, lalu efek yang tidak signifikan dihapus satu per satu.">
        @if ($canRun)
            <x-spss.varlist name="lo_ms_vars[]" :label="'Factor(s) (pilih 2–'.$lo['maxFactors'].'), angka = jumlah kategori'" :columns="$factors" :checked="$sel['ms_vars']" :suffix="$levelCounts" />
            <x-spss.conf family="lo" :levels="$lo['confLevels']" :value="$lo['conf']" />
        @else
            <div class="alert alert-secondary small mb-0">{{ $needTwo }}</div>
        @endif
    </x-spss.dialog>
@endif

@if ($part === 'output' && ($lo['error'] || $lo['result']))
    @php $alphaText = rtrim(rtrim(number_format($alpha, 2, '.', ''), '0'), '.'); @endphp
    <div class="card mb-4 test-card" id="loglinear">
        <div class="card-header py-3 fw-semibold">
            <i class="bi bi-grid-3x3-gap me-1"></i> Loglinear
            <span class="text-secondary fw-normal small ms-1">model frekuensi tabel silang</span>
        </div>
        <div class="card-body">
            @if ($lo['error'])
                <div class="alert alert-warning mb-0 small"><i class="bi bi-exclamation-triangle me-1"></i> {{ $lo['error'] }}</div>
            @else
                @include('datasets.partials.test-result', [
                    'res' => $lo['result'],
                    'alpha' => $alpha,
                    'sigNote' => 'Sig. yang tercetak tebal berwarna biru berarti signifikan pada α = '.$alphaText.' (pada uji efek/parameter, artinya efek itu nyata). Hasil dihitung dari baris yang lolos filter.',
                ])
            @endif
        </div>
    </div>
@endif
