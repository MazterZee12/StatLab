@extends('layouts.public')

@section('title', 'Daftar - StatLab')

@section('content')
    <div class="container py-5">
        <div class="row justify-content-center">
            <div class="col-md-6 col-lg-4">
                <div class="text-center mb-4">
                    <h3 class="fw-bold mb-1">Daftar sebagai Researcher</h3>
                    <p class="text-secondary mb-0">Unggah, bersihkan, dan kelola dataset penelitian Anda.</p>
                </div>

                <div class="card shadow-sm">
                    <div class="card-body p-4">
                        <form method="POST" action="{{ route('register') }}">
                            @csrf

                            <div class="mb-3">
                                <label for="name" class="form-label fw-medium">Nama</label>
                                <input id="name" type="text" name="name" value="{{ old('name') }}"
                                       class="form-control @error('name') is-invalid @enderror" required autofocus>
                                @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>

                            <div class="mb-3">
                                <label for="email" class="form-label fw-medium">Email</label>
                                <input id="email" type="email" name="email" value="{{ old('email') }}"
                                       class="form-control @error('email') is-invalid @enderror" required>
                                @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>

                            <div class="mb-3">
                                <label for="password" class="form-label fw-medium">Password</label>
                                <input id="password" type="password" name="password"
                                       class="form-control @error('password') is-invalid @enderror" required>
                                @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                <div class="form-text">Minimal 8 karakter.</div>
                            </div>

                            <div class="mb-4">
                                <label for="password_confirmation" class="form-label fw-medium">Ulangi password</label>
                                <input id="password_confirmation" type="password" name="password_confirmation" class="form-control" required>
                            </div>

                            <button class="btn btn-primary w-100 py-2">Daftar</button>
                        </form>
                    </div>
                </div>

                <p class="text-center text-secondary small mt-3 mb-0">
                    Sudah punya akun? <a href="{{ route('login') }}" class="fw-medium text-decoration-none">Masuk</a>
                </p>
            </div>
        </div>
    </div>
@endsection
