@extends('layouts.public')

@section('title', 'StatLab - Analisis Statistik Data Penelitian')

@section('content')
    <section class="hero text-center py-5">
        {{-- Background partikel bergerak --}}
        <div class="hero-particles" data-particles></div>

        <div class="container py-4 hero-content">
            <span class="badge rounded-pill bg-soft-primary px-3 py-2 mb-3">
                <i class="bi bi-stars me-1"></i> Platform analisis statistik berbasis web
            </span>
            <h1 class="display-5 fw-bold mb-3" style="letter-spacing:-.03em">
                Dari data mentah ke<br>hasil penelitian yang rapi
            </h1>
            <p class="lead text-secondary mx-auto mb-4" style="max-width: 620px">
                Unggah dataset, periksa kualitasnya, bersihkan, lalu analisis dan visualisasikan hasilnya di satu tempat.
            </p>
            @auth
                <a href="{{ route('dashboard') }}" class="btn btn-primary btn-lg px-4">
                    Buka dashboard <i class="bi bi-arrow-right ms-1"></i>
                </a>
            @else
                <div class="d-flex flex-wrap justify-content-center gap-2">
                    <a href="{{ route('login') }}" class="btn btn-primary btn-lg px-4">
                        <i class="bi bi-box-arrow-in-right me-1"></i> Masuk
                    </a>
                    <a href="{{ route('register') }}" class="btn btn-outline-primary btn-lg px-4">
                        Daftar sebagai Researcher
                    </a>
                </div>
                <p class="small text-secondary mt-3 mb-0">
                    Untuk melihat atau mengunggah dataset, Anda perlu masuk terlebih dahulu.
                </p>
            @endauth
        </div>
    </section>

    <section class="container pb-5">
        <div class="row g-4">
            @foreach ([
                ['1', 'bi-cloud-arrow-up', 'Unggah', 'Dukung CSV dan Excel. Encoding dan pemisah kolom dideteksi otomatis.'],
                ['2', 'bi-search', 'Periksa', 'Tipe variabel, data kosong, dan nilai unik langsung dirangkum.'],
                ['3', 'bi-magic', 'Bersihkan', 'Buang duplikat, rapikan spasi, isi data kosong dengan rata-rata, median, atau modus.'],
                ['4', 'bi-graph-up', 'Analisis', 'Uji statistik dan visualisasi (segera hadir).'],
            ] as [$n, $icon, $title, $text])
                <div class="col-md-6 col-lg-3">
                    <div class="card h-100">
                        <div class="card-body p-4">
                            <div class="d-flex align-items-center gap-3 mb-3">
                                <span class="step-num">{{ $n }}</span>
                                <i class="bi {{ $icon }} fs-4 text-primary"></i>
                            </div>
                            <h5 class="fw-semibold">{{ $title }}</h5>
                            <p class="text-secondary mb-0">{{ $text }}</p>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    <script src="{{ asset('js/public.js') }}?v={{ filemtime(public_path('js/public.js')) }}" defer></script>
@endsection