{{--
    Kotak dialog ala SPSS memakai modal Bootstrap (tampilan asli aplikasi).
    Kontrol di dalamnya memakai atribut form="analysis-form", jadi tombol OK mengirim form analisis
    (tanpa muat ulang halaman, lihat skrip di analysis.blade.php).
    Props: id, title, icon, help (HTML pendek), runName/runValue/action (tombol OK yang menjalankan uji),
           canRun (false = OK dimatikan), after (id elemen yang digulir setelah OK).
--}}
@props([
    'id',
    'title',
    'icon' => 'bi-bar-chart-line',
    'help' => null,
    'runName' => null,
    'runValue' => null,
    'action' => null,
    'canRun' => true,
    'size' => '',
])

<div class="modal fade no-print" id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $id }}-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable {{ $size }}">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h2 class="modal-title fs-6 fw-semibold" id="{{ $id }}-title"><i class="bi {{ $icon }} me-1"></i> {{ $title }}</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                @if ($help)
                    <p class="small text-secondary">{!! $help !!}</p>
                @endif
                {{ $slot }}
            </div>
            <div class="modal-footer py-2 justify-content-start">
                <button type="submit" form="analysis-form" class="btn btn-primary btn-sm px-4"
                        @if ($runName) name="{{ $runName }}" value="{{ $runValue }}" @endif
                        @if ($action) formaction="{{ $action }}" @endif
                        @disabled(! $canRun)>OK</button>
                <button type="button" class="btn btn-light border btn-sm" data-dlg-reset>Reset</button>
                <button type="button" class="btn btn-light border btn-sm" data-bs-dismiss="modal">Batal</button>
            </div>
        </div>
    </div>
</div>
