<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Dashboard') - StatLab</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .sidebar { width: 240px; min-height: 100vh; }
        .sidebar .nav-link { color: #cbd5e1; border-radius: .375rem; }
        .sidebar .nav-link:hover, .sidebar .nav-link.active { background: #1e293b; color: #fff; }
    </style>
    @stack('styles')
</head>
<body class="bg-light">
<div class="d-flex">
    <aside class="sidebar bg-dark p-3 d-flex flex-column">
        <a href="{{ route('home') }}" class="text-white fw-bold fs-5 text-decoration-none mb-4">StatLab</a>
        <ul class="nav nav-pills flex-column gap-1">
            <li><a class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}">Dashboard</a></li>
            {{-- Menu Dataset, Analisis, Visualisasi, Laporan ditambahkan di langkah berikutnya --}}
        </ul>
        <div class="mt-auto pt-3 border-top border-secondary">
            <div class="text-light small mb-2">{{ auth()->user()->name }}</div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="btn btn-outline-light btn-sm w-100">Keluar</button>
            </form>
        </div>
    </aside>

    <main class="flex-grow-1 p-4">
        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif
        @yield('content')
    </main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
@stack('scripts')
</body>
</html>