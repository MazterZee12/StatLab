<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Ringkasan') - Panel Admin StatLab</title>
    @include('partials.theme')
    {{-- Tema admin: warna teal + sidebar hijau tua, supaya jelas berbeda dari tampilan researcher (indigo) --}}
    <style>
        :root {
            --bs-primary: #0d9488; --bs-primary-rgb: 13, 148, 136;
            --bs-link-color: #0d9488; --bs-link-color-rgb: 13, 148, 136; --bs-link-hover-color: #0f766e;
            --bs-body-bg: #f1f6f5;
            --sl-sidebar: #042f2e; --sl-sidebar-hover: #0b4a46;
        }
        body { background: var(--bs-body-bg); }
        .btn-primary {
            --bs-btn-bg: #0d9488; --bs-btn-border-color: #0d9488;
            --bs-btn-hover-bg: #0f766e; --bs-btn-hover-border-color: #0f766e;
            --bs-btn-active-bg: #115e59; --bs-btn-active-border-color: #115e59;
            --bs-btn-disabled-bg: #0d9488; --bs-btn-disabled-border-color: #0d9488;
        }
        .btn-outline-primary {
            --bs-btn-color: #0d9488; --bs-btn-border-color: #0d9488;
            --bs-btn-hover-bg: #0d9488; --bs-btn-hover-border-color: #0d9488;
            --bs-btn-active-bg: #0f766e; --bs-btn-active-border-color: #0f766e;
        }
        .form-control:focus, .form-select:focus, .form-check-input:focus { border-color: #5eead4; box-shadow: 0 0 0 .25rem rgba(13, 148, 136, .15); }
        .form-check-input:checked { background-color: #0d9488; border-color: #0d9488; }
        .sidebar .brand-mark { background: linear-gradient(135deg, #14b8a6, #0d9488); }
        .sidebar .nav-link.active { background: #0d9488; box-shadow: 0 4px 14px rgba(13, 148, 136, .35); }
        .sidebar .nav-label { color: #5b8a86; }
        .nav-tabs .nav-link.active { color: #0d9488; border-bottom-color: #0d9488; }
        .bg-soft-primary { background: #ccfbf1; color: #0f766e; }
        .empty-state i { color: #5eead4; }
        .admin-topbar { background: #fff; border-bottom: 3px solid #0d9488; }
        .card.accent { border-top: 3px solid #0d9488; }
    </style>
    @stack('styles')
</head>
<body>
    <nav class="navbar bg-dark d-lg-none px-3" style="background:#042f2e !important">
        <a class="navbar-brand text-white fw-bold" href="{{ route('admin.dashboard') }}">
            <i class="bi bi-shield-check me-1"></i> Panel Admin
        </a>
        <button class="btn btn-outline-light btn-sm" data-bs-toggle="offcanvas" data-bs-target="#mobileSidebar" aria-label="Menu">
            <i class="bi bi-list fs-5"></i>
        </button>
    </nav>

    <div class="offcanvas offcanvas-start sidebar d-lg-none" tabindex="-1" id="mobileSidebar">
        <div class="offcanvas-body d-flex flex-column p-3">
            @include('partials.admin-nav')
        </div>
    </div>

    <div class="d-flex">
        <aside class="sidebar d-none d-lg-flex flex-column p-3 flex-shrink-0">
            @include('partials.admin-nav')
        </aside>

        <div class="flex-grow-1" style="min-width: 0;">
            <div class="admin-topbar d-none d-lg-flex justify-content-between align-items-center px-4 py-2">
                <span class="small fw-semibold text-uppercase text-secondary" style="letter-spacing:.06em">
                    <i class="bi bi-shield-lock me-1"></i> Area administrator
                </span>
                <span class="small text-secondary">{{ now()->translatedFormat('l, d F Y') }}</span>
            </div>

            <main class="p-3 p-md-4 p-xl-5">
                @include('partials.flash')
                @yield('content')
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    @stack('scripts')
</body>
</html>
