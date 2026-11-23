{{--
    Kotak penjelasan otomatis. Isinya dirakit dari angka data peneliti (lihat ResultExplainer), jadi berbeda untuk tiap data.
    Variabel:
      $sections : array bagian [['title' => ..., 'paragraphs' => [...], 'items' => [...]], ...]
      $heading  : (opsional) judul kotak
      $class    : (opsional) kelas tambahan untuk pembungkus
--}}
@php
    $sections = array_values(array_filter($sections ?? [], fn ($s) => ! empty($s['paragraphs']) || ! empty($s['items'])));
    $heading = $heading ?? 'Penjelasan hasil';
@endphp

@if ($sections !== [])
    <div class="explain-box border rounded-3 border-start border-4 border-info bg-body-tertiary p-3 {{ $class ?? 'mt-3 mb-3' }}">
        <div class="fw-semibold small mb-2"><i class="bi bi-chat-square-text me-1 text-info"></i> {{ $heading }}</div>
        @foreach ($sections as $section)
            <div class="{{ $loop->last ? '' : 'mb-3' }}">
                <div class="fw-medium small mb-1">{{ $section['title'] }}</div>
                @foreach ($section['paragraphs'] as $paragraph)
                    <p class="small text-body-secondary mb-1">{{ $paragraph }}</p>
                @endforeach
                @if (! empty($section['items']))
                    <ul class="small text-body-secondary mb-1 ps-3">
                        @foreach ($section['items'] as $item)
                            <li>{{ $item }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endforeach
    </div>
@endif
