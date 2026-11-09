<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'StatLab')</title>
    @include('partials.theme')
    <link rel="stylesheet" href="{{ asset('css/public.css') }}?v={{ filemtime(public_path('css/public.css')) }}">
</head>
<body>
    <nav class="navbar navbar-expand-lg bg-white border-bottom sticky-top">
        <div class="container">
            <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="{{ route('home') }}">
                <span class="brand-mark d-inline-flex align-items-center justify-content-center rounded-3 text-white"
                      style="width:32px;height:32px;background:linear-gradient(135deg,#6366f1,#8b5cf6)">
                    <i class="bi bi-bar-chart-line-fill"></i>
                </span>
                StatLab
            </a>
            <div class="ms-auto">
                @auth
                    <a class="btn btn-primary btn-sm px-3" href="{{ route('dashboard') }}">Dashboard</a>
                @else
                    <a class="btn btn-outline-primary btn-sm px-3 me-1" href="{{ route('register') }}">Daftar</a>
                    <a class="btn btn-primary btn-sm px-3" href="{{ route('login') }}">Masuk</a>
                @endauth
            </div>
        </div>
    </nav>

    <main>
        @yield('content')
    </main>

    <footer class="text-center text-secondary small py-4">
        &copy; {{ date('Y') }} StatLab &middot; Platform analisis statistik data penelitian
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    @stack('scripts')
</body>
</html>
