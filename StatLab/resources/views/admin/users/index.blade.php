@extends('layouts.admin')

@section('title', 'Pengguna')

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3">Pengguna</h1>
        <p class="page-sub">Kelola akun. Akun admin hanya dibuat lewat seeder; pendaftaran selalu menghasilkan Researcher.</p>
    </div>

    <form method="GET" class="row g-2 mb-3">
        <div class="col-md-6 col-lg-5">
            <div class="input-group">
                <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                <input type="text" name="q" value="{{ request('q') }}" class="form-control" placeholder="Cari nama atau email...">
            </div>
        </div>
        <div class="col-auto d-flex gap-2">
            <button class="btn btn-outline-primary">Cari</button>
            @if (request('q'))
                <a href="{{ route('admin.users.index') }}" class="btn btn-light border">Reset</a>
            @endif
        </div>
    </form>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Nama</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th class="text-end">Dataset</th>
                        <th>Bergabung</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $user)
                        <tr>
                            <td class="fw-medium">{{ $user->name }} @if ($user->is(auth()->user())) <span class="text-secondary small">(Anda)</span> @endif</td>
                            <td class="text-secondary">{{ $user->email }}</td>
                            <td><span class="badge text-bg-{{ $user->role->color() }}">{{ $user->role->label() }}</span></td>
                            <td class="text-end">
                                @if ($user->datasets_count)
                                    <a href="{{ route('admin.datasets.index', ['user' => $user->id]) }}" class="text-decoration-none">{{ number_format($user->datasets_count) }}</a>
                                @else
                                    0
                                @endif
                            </td>
                            <td class="text-secondary small text-nowrap">{{ $user->created_at->format('d M Y') }}</td>
                            <td class="text-end">
                                @unless ($user->isAdmin())
                                    <form method="POST" action="{{ route('admin.users.destroy', $user) }}"
                                          onsubmit="return confirm('Hapus pengguna {{ e($user->name) }} beserta semua datasetnya? Tindakan ini tidak dapat dibatalkan.')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                    </form>
                                @endunless
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-secondary py-4">Tidak ada pengguna yang cocok.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($users->hasPages())
            <div class="card-footer bg-white border-top-0 pt-3">
                {{ $users->links('pagination::bootstrap-5') }}
            </div>
        @endif
    </div>
@endsection
