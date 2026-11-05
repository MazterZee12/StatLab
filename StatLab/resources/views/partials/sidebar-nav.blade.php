<a href="{{ route('dashboard') }}" class="brand d-flex align-items-center gap-2 mb-3 px-1">
    <span class="brand-mark"><i class="bi bi-bar-chart-line-fill text-white"></i></span>
    StatLab
</a>

<ul class="nav flex-column gap-1">
    <li class="nav-label">Menu</li>
    <li>
        <a class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}">
            <i class="bi bi-grid-1x2"></i> Dashboard
        </a>
    </li>
    <li>
        <a class="nav-link {{ request()->routeIs('datasets.*') ? 'active' : '' }}" href="{{ route('datasets.index') }}">
            <i class="bi bi-database"></i> Dataset
        </a>
    </li>

    <li class="nav-label">Segera hadir</li>
    @foreach ([['Analisis', 'bi-calculator'], ['Visualisasi', 'bi-pie-chart'], ['Laporan', 'bi-file-earmark-text']] as [$label, $icon])
        <li><span class="nav-link disabled"><i class="bi {{ $icon }}"></i> {{ $label }}</span></li>
    @endforeach
</ul>

<div class="mt-auto pt-3 border-top border-secondary border-opacity-25">
    <div class="d-flex align-items-center gap-2 mb-3 px-1">
        <span class="avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
        <div class="overflow-hidden">
            <div class="text-white small fw-semibold text-truncate">{{ auth()->user()->name }}</div>
            <div class="text-secondary small text-truncate">{{ auth()->user()->email }}</div>
        </div>
    </div>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button class="btn btn-outline-light btn-sm w-100"><i class="bi bi-box-arrow-right me-1"></i> Keluar</button>
    </form>
</div>
