@extends('layouts.public')

@section('title', 'Masuk - StatLab')

@section('content')
    <div class="container py-5">
        <div class="row justify-content-center">
            <div class="col-md-6 col-lg-4">
                <div class="text-center mb-4">
                    <h3 class="fw-bold mb-1">Selamat datang kembali</h3>
                    <p class="text-secondary mb-0">Masuk untuk mengelola dataset Anda.</p>
                </div>

                @if (session()->has('url.intended') && ! $errors->any())
                    <div class="alert alert-info small d-flex gap-2">
                        <i class="bi bi-info-circle-fill"></i>
                        <div>Anda perlu masuk untuk melihat atau mengelola dataset.</div>
                    </div>
                @endif

                <div class="card shadow-sm">
                    <div class="card-body p-4">
                        <form method="POST" action="{{ route('login') }}">
                            @csrf

                            <div class="mb-3">
                                <label for="email" class="form-label fw-medium">Email</label>
                                <input id="email" type="email" name="email" value="{{ old('email') }}"
                                       class="form-control @error('email') is-invalid @enderror" required autofocus>
                                @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>

                            <div class="mb-3">
                                <label for="password" class="form-label fw-medium">Password</label>
                                <input id="password" type="password" name="password" class="form-control" required>
                            </div>

                            <div class="form-check mb-4">
                                <input type="checkbox" name="remember" class="form-check-input" id="remember">
                                <label class="form-check-label" for="remember">Ingat saya</label>
                            </div>

                            <button class="btn btn-primary w-100 py-2">Masuk</button>
                        </form>
                    </div>
                </div>

                <p class="text-center text-secondary small mt-3 mb-0">
                    Belum punya akun? <a href="{{ route('register') }}" class="fw-medium text-decoration-none">Daftar sebagai Researcher</a>
                </p>
            </div>
        </div>
    </div>
@endsection
