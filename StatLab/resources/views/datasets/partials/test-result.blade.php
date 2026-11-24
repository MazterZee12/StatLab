{{--
    Hasil satu uji (tabel, kesimpulan, penjelasan, catatan). Tampilan sama dengan kartu hasil sebelumnya.
    Variabel: $res (hasil uji), $alpha, $sigNote (catatan tambahan di akhir)
--}}
@php
    $fmtCell = function ($v, bool $isP) {
        if ($v === null) return '-';
        if (is_string($v)) return $v;
        if ($isP) return $v < 0.001 ? '< 0.001' : number_format($v, 3, '.', '');
        if (is_int($v)) return number_format($v);
        $text = number_format($v, 3, '.', '');
        return $text === '-0.000' ? '0.000' : $text;
    };
@endphp

<div class="result-block">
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
        <li>{{ $sigNote }}</li>
    </ul>
</div>
