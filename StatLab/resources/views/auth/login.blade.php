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
                                <div class="d-flex justify-content-between align-items-baseline">
                                    <label for="email" class="form-label fw-medium">Email</label>
                                    <span class="char-count" data-count-for="email" data-max="255">0/255</span>
                                </div>
                                <input id="email" type="email" name="email" value="{{ old('email') }}" maxlength="255"
                                       autocomplete="email"
                                       class="form-control @error('email') is-invalid @enderror" required autofocus>
                                @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>

                            <div class="mb-3">
                                <div class="d-flex justify-content-between align-items-baseline">
                                    <label for="password" class="form-label fw-medium">Password</label>
                                    <span class="char-count" data-count-for="password" data-max="128">0/128</span>
                                </div>
                                <div class="input-group">
                                    <input id="password" type="password" name="password" maxlength="128"
                                           autocomplete="current-password" class="form-control" required>
                                    <button type="button" class="btn toggle-password" data-target="password"
                                            aria-label="Tampilkan password" aria-pressed="false" title="Tampilkan password">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                </div>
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

@push('scripts')
<script>
(function () {
    const $ = (id) => document.getElementById(id);

    document.querySelectorAll('[data-count-for]').forEach((el) => {
        const input = $(el.dataset.countFor);
        const max = parseInt(el.dataset.max, 10);
        const update = () => {
            el.textContent = input.value.length + '/' + max;
            el.classList.toggle('is-limit', input.value.length >= max);
        };
        input.addEventListener('input', update);
        update();
    });

    document.querySelectorAll('.toggle-password').forEach((btn) => {
        btn.addEventListener('click', () => {
            const input = $(btn.dataset.target);
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.querySelector('i').className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
            const label = show ? 'Sembunyikan password' : 'Tampilkan password';
            btn.setAttribute('aria-label', label);
            btn.setAttribute('title', label);
            btn.setAttribute('aria-pressed', show ? 'true' : 'false');
        });
    });
})();
</script>
@endpush
