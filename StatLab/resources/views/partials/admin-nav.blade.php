@php $authUser = auth()->user(); @endphp

<a href="{{ route('admin.dashboard') }}" class="brand d-flex align-items-center gap-2 mb-1 px-1">
    <span class="brand-mark"><i class="bi bi-shield-check text-white"></i></span>
    StatLab
</a>
<div class="px-1 mb-3"><span class="badge text-bg-warning text-uppercase" style="letter-spacing:.06em">Panel Admin</span></div>

<ul class="nav flex-column gap-1">
    <li class="nav-label">Pengawasan</li>
    <li>
        <a class="nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}">
            <i class="bi bi-speedometer2"></i> Ringkasan
        </a>
    </li>
    <li>
        <a class="nav-link {{ request()->routeIs('admin.datasets.*', 'datasets.*') ? 'active' : '' }}" href="{{ route('admin.datasets.index') }}">
            <i class="bi bi-collection"></i> Semua dataset
        </a>
    </li>
    <li>
        <a class="nav-link {{ request()->routeIs('admin.users.*') ? 'active' : '' }}" href="{{ route('admin.users.index') }}">
            <i class="bi bi-people"></i> Pengguna
        </a>
    </li>
</ul>

<div class="mt-auto pt-3 border-top border-secondary border-opacity-25">
    <div class="d-flex align-items-center gap-2 mb-3 px-1">
        <span class="avatar"><i class="bi bi-shield-lock"></i></span>
        <div class="overflow-hidden">
            <div class="text-white small fw-semibold text-truncate">{{ $authUser->name }}</div>
            <div class="text-secondary small text-truncate">{{ $authUser->email }}</div>
        </div>
    </div>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button class="btn btn-outline-light btn-sm w-100"><i class="bi bi-box-arrow-right me-1"></i> Keluar</button>
    </form>
</div>
