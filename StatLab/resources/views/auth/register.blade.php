@extends('layouts.public')

@section('title', 'Daftar - StatLab')

@section('content')
    <div class="container py-5">
        <div class="row justify-content-center">
            <div class="col-md-6 col-lg-4">
                <div class="text-center mb-4">
                    <h3 class="fw-bold mb-1">Buat akun baru</h3>
                    <p class="text-secondary mb-0">Daftar untuk mulai mengelola dataset Anda.</p>
                </div>

                <div class="card shadow-sm">
                    <div class="card-body p-4">
                        <form method="POST" action="{{ route('register') }}">
                            @csrf

                            <div class="mb-3">
                                <div class="d-flex justify-content-between align-items-baseline">
                                    <label for="name" class="form-label fw-medium">Nama</label>
                                    <span class="char-count" data-count-for="name" data-max="100">0/100</span>
                                </div>
                                <input id="name" type="text" name="name" value="{{ old('name') }}" maxlength="100"
                                       autocomplete="name"
                                       class="form-control @error('name') is-invalid @enderror" required autofocus>
                                @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>

                            <div class="mb-3">
                                <div class="d-flex justify-content-between align-items-baseline">
                                    <label for="email" class="form-label fw-medium">Email</label>
                                    <span class="char-count" data-count-for="email" data-max="255">0/255</span>
                                </div>
                                <input id="email" type="email" name="email" value="{{ old('email') }}" maxlength="255"
                                       autocomplete="email"
                                       class="form-control @error('email') is-invalid @enderror" required>
                                @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>

                            <div class="mb-3">
                                <div class="d-flex justify-content-between align-items-baseline">
                                    <label for="password" class="form-label fw-medium">Password</label>
                                    <span class="char-count" data-count-for="password" data-max="64">0/64</span>
                                </div>
                                <div class="input-group has-validation">
                                    <input id="password" type="password" name="password" maxlength="64"
                                           autocomplete="new-password"
                                           class="form-control @error('password') is-invalid @enderror" required>
                                    <button type="button" class="btn toggle-password" data-target="password"
                                            aria-label="Tampilkan password" aria-pressed="false" title="Tampilkan password">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                    @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                                <div class="form-text">8 sampai 64 karakter.</div>
                            </div>

                            <div class="mb-4">
                                <div class="d-flex justify-content-between align-items-baseline">
                                    <label for="password_confirmation" class="form-label fw-medium">Konfirmasi password</label>
                                    <span class="char-count" data-count-for="password_confirmation" data-max="64">0/64</span>
                                </div>
                                <div class="input-group">
                                    <input id="password_confirmation" type="password" name="password_confirmation" maxlength="64"
                                           autocomplete="new-password" class="form-control" required>
                                    <button type="button" class="btn toggle-password" data-target="password_confirmation"
                                            aria-label="Tampilkan password" aria-pressed="false" title="Tampilkan password">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                </div>
                            </div>

                            <button class="btn btn-primary w-100 py-2">Daftar</button>
                        </form>
                    </div>
                </div>

                <p class="text-center text-secondary small mt-4 mb-0">
                    Sudah punya akun?
                    <a href="{{ route('login') }}" class="fw-medium text-decoration-none">Masuk</a>
                </p>

            </div>
        </div>
    </div>
@endsection

@push('scripts')
    @include('auth.partials.form-scripts')
@endpush
