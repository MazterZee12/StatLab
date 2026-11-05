<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Dashboard') - StatLab</title>
    @include('partials.theme')
    @stack('styles')
</head>
<body>
    {{-- Bar atas (mobile) --}}
    <nav class="navbar bg-dark d-lg-none px-3">
        <a class="navbar-brand text-white fw-bold" href="{{ route('dashboard') }}">
            <i class="bi bi-bar-chart-line-fill me-1"></i> StatLab
        </a>
        <button class="btn btn-outline-light btn-sm" data-bs-toggle="offcanvas" data-bs-target="#mobileSidebar" aria-label="Menu">
            <i class="bi bi-list fs-5"></i>
        </button>
    </nav>

    <div class="offcanvas offcanvas-start sidebar d-lg-none" tabindex="-1" id="mobileSidebar">
        <div class="offcanvas-body d-flex flex-column p-3">
            @include('partials.sidebar-nav')
        </div>
    </div>

    <div class="d-flex">
        <aside class="sidebar d-none d-lg-flex flex-column p-3 flex-shrink-0">
            @include('partials.sidebar-nav')
        </aside>

        <main class="flex-grow-1 p-3 p-md-4 p-xl-5" style="min-width: 0;">
            @if (session('success'))
                <div class="alert alert-success d-flex align-items-start gap-2 alert-dismissible fade show" role="alert">
                    <i class="bi bi-check-circle-fill"></i> <div>{{ session('success') }}</div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
                </div>
            @endif
            @if (session('error'))
                <div class="alert alert-danger d-flex align-items-start gap-2 alert-dismissible fade show" role="alert">
                    <i class="bi bi-exclamation-triangle-fill"></i> <div>{{ session('error') }}</div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
                </div>
            @endif

            @yield('content')
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    @stack('scripts')
</body>
</html>
