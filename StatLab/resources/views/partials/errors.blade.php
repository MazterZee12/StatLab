@if ($errors->any())
    <div class="alert alert-danger d-flex gap-2" role="alert">
        <i class="bi bi-exclamation-octagon-fill"></i>
        <div>
            @if ($errors->count() === 1)
                {{ $errors->first() }}
            @else
                <div class="fw-semibold mb-1">Periksa kembali isian Anda:</div>
                <ul class="mb-0 ps-3">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
@endif
