{{--
    Bagian "Model…", "Options…", dan "Post Hoc…" yang dipakai bersama oleh tiga dialog General Linear Model.
    Variabel: $gl (hasil GlmAnalyzer::build), $prefix (gl_un | gl_mv | gl_rm), $test (univariate | multivariate | repeated), $sel (pilihan dialog itu)
--}}
@php
    $available = $gl['optionsByTest'][$test];
    $modelOpts = collect($gl['models'])->map(fn ($text, $value) => [$value, $text])->values()->all();
    $labels = [
        'desc' => 'Descriptive statistics',
        'eta' => 'Estimates of effect size (partial eta squared)',
        'power' => 'Observed power',
        'param' => 'Parameter estimates',
        'homog' => 'Homogeneity tests (Levene'.($test === 'univariate' ? '' : ", Box's M").')',
        'sscp' => 'Residual SSCP matrix (+ Bartlett)',
        'emm' => 'Estimated marginal means',
        'cmp' => 'Compare main effects (pairwise)',
    ];
@endphp

<div class="row g-3 mt-1">
    <div class="col-sm-6">
        <label class="form-label small mb-1" for="{{ $prefix }}_model">Model{{ $test === 'repeated' ? ' antar-subjek' : '' }}</label>
        <select id="{{ $prefix }}_model" name="{{ $prefix }}_model" form="analysis-form" class="form-select form-select-sm">
            @foreach ($modelOpts as [$value, $text])
                <option value="{{ $value }}" @selected($sel['model'] === $value)>{{ $text }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-sm-6">
        @if ($test === 'repeated')
            <div class="form-label small mb-1">Sum of squares</div>
            <div class="form-control form-control-sm bg-light text-secondary">Type III</div>
        @else
            <label class="form-label small mb-1" for="{{ $prefix }}_ss">Sum of squares</label>
            <select id="{{ $prefix }}_ss" name="{{ $prefix }}_ss" form="analysis-form" class="form-select form-select-sm">
                @foreach ($gl['ssTypes'] as $value => $text)
                    <option value="{{ $value }}" @selected((int) $sel['ss'] === (int) $value)>{{ $text }}{{ $value === 3 ? ' (bawaan)' : '' }}</option>
                @endforeach
            </select>
        @endif
    </div>
</div>

<details class="mt-3 small">
    <summary class="text-secondary" style="cursor: pointer"><i class="bi bi-sliders me-1"></i> Options…{{ $test === 'repeated' ? '' : ' / Post Hoc…' }}</summary>
    <div class="mt-2 row g-2">
        <div class="col-12 fw-medium">Tampilkan</div>
        @foreach ($available as $key)
            <div class="col-sm-6">
                <label class="form-check mb-0">
                    <input type="checkbox" class="form-check-input" name="{{ $prefix }}_opts[]" value="{{ $key }}" form="analysis-form" @checked(in_array($key, $sel['opts'], true))>
                    <span class="form-check-label">{{ $labels[$key] }}</span>
                </label>
            </div>
        @endforeach

        <div class="col-sm-6 mt-2">
            <label class="mb-1 text-secondary" for="{{ $prefix }}_adj">Penyesuaian "Compare main effects"</label>
            <select id="{{ $prefix }}_adj" name="{{ $prefix }}_adj" form="analysis-form" class="form-select form-select-sm">
                @foreach ($gl['adjustments'] as $value => $text)
                    <option value="{{ $value }}" @selected($sel['adj'] === $value)>{{ $text }}</option>
                @endforeach
            </select>
        </div>
        @if ($test !== 'repeated')
            <div class="col-sm-6 mt-2">
                <label class="mb-1 text-secondary" for="{{ $prefix }}_post">Post hoc (faktor ≥ 3 level, tanpa kovariat)</label>
                <select id="{{ $prefix }}_post" name="{{ $prefix }}_post" form="analysis-form" class="form-select form-select-sm">
                    @foreach ($gl['postHoc'] as $value => $text)
                        <option value="{{ $value }}" @selected($sel['post'] === $value)>{{ $text }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <div class="col-12 mt-2 d-flex align-items-center gap-2">
            <label class="mb-0 text-secondary">Tingkat kepercayaan</label>
            <select class="form-select form-select-sm" style="width:auto" data-conf-mirror="gl" aria-label="Tingkat kepercayaan">
                @foreach ($gl['confLevels'] as $level)
                    <option value="{{ $level }}" @selected((int) $gl['conf'] === (int) $level)>{{ $level }}%</option>
                @endforeach
            </select>
        </div>
    </div>
</details>
