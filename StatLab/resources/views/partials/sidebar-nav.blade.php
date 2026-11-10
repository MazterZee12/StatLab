@php $authUser = auth()->user(); @endphp

<a href="{{ route('dashboard') }}" class="brand d-flex align-items-center gap-2 mb-3 px-1">
    <span class="brand-mark"><i class="bi bi-bar-chart-line-fill text-white"></i></span>
    <span>StatLab<small>Ruang kerja riset</small></span>
</a>

<ul class="nav flex-column gap-1">
    <li class="nav-label">Ruang kerja</li>
    <li>
        <a class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}">
            <i class="bi bi-grid-1x2"></i> Dashboard
        </a>
    </li>
    <li>
        <a class="nav-link {{ request()->routeIs('datasets.*') ? 'active' : '' }}" href="{{ route('datasets.index') }}">
            <i class="bi bi-database"></i> Dataset saya
        </a>
    </li>
    <li>
        <a class="nav-link {{ request()->routeIs('history.*') ? 'active' : '' }}" href="{{ route('history.index') }}">
            <i class="bi bi-journal-text"></i> Jejak kerja
        </a>
    </li>

    <li class="nav-label">Segera hadir</li>
    @foreach ([['Uji statistik lanjutan', 'bi-calculator'], ['Draf naskah', 'bi-file-earmark-richtext']] as [$label, $icon])
        <li><span class="nav-link disabled"><i class="bi {{ $icon }}"></i> {{ $label }} <span class="soon">segera</span></span></li>
    @endforeach
</ul>

<div class="mt-auto pt-3 border-top border-secondary border-opacity-25">
    <div class="d-flex align-items-center gap-2 mb-3 px-1">
        <span class="avatar">{{ mb_strtoupper(mb_substr($authUser->name, 0, 1)) }}</span>
        <div class="overflow-hidden">
            <div class="text-white small fw-semibold text-truncate">{{ $authUser->name }}</div>
            <div class="text-secondary small text-truncate">{{ $authUser->email }}</div>
            <span class="badge text-bg-{{ $authUser->role->color() }} mt-1">{{ $authUser->role->label() }}</span>
        </div>
    </div>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button class="btn btn-outline-light btn-sm w-100"><i class="bi bi-box-arrow-right me-1"></i> Keluar</button>
    </form>
</div>
