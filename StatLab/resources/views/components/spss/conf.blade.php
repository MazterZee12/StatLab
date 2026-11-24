{{--
    "Options…" ala SPSS: tingkat kepercayaan. Pilihan ini hanya cermin; nilai yang dikirim ada di satu input
    tersembunyi per kelompok uji (id "{family}-conf", dibuat di bagian dialog partial uji).
--}}
@props(['family', 'levels' => [], 'value' => 95])

<details class="mt-3 small">
    <summary class="text-secondary" style="cursor: pointer"><i class="bi bi-sliders me-1"></i> Options…</summary>
    <div class="mt-2 d-flex align-items-center gap-2">
        <label class="mb-0 text-secondary">Tingkat kepercayaan</label>
        <select class="form-select form-select-sm" style="width:auto" data-conf-mirror="{{ $family }}" aria-label="Tingkat kepercayaan">
            @foreach ($levels as $level)
                <option value="{{ $level }}" @selected((int) $value === (int) $level)>{{ $level }}%</option>
            @endforeach
        </select>
    </div>
</details>
