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
                        <form method="POST" action="{{ route('register') }}" id="register-form" novalidate>
                            @csrf

                            {{-- Nama --}}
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

                            {{-- Email --}}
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

                            {{-- Password + kekuatan --}}
                            <div class="mb-3">
                                <div class="d-flex justify-content-between align-items-baseline">
                                    <label for="password" class="form-label fw-medium">Password</label>
                                    <span class="char-count" data-count-for="password" data-max="64">0/64</span>
                                </div>
                                <div class="input-group has-validation">
                                    <input id="password" type="password" name="password" minlength="8" maxlength="64"
                                           autocomplete="new-password"
                                           class="form-control @error('password') is-invalid @enderror" required>
                                    <button type="button" class="btn toggle-password" data-target="password"
                                            aria-label="Tampilkan password" aria-pressed="false" title="Tampilkan password">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                    @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>

                                <div class="mt-2" id="strength" hidden>
                                    <div class="strength-bars" aria-hidden="true">
                                        <span></span><span></span><span></span><span></span>
                                    </div>
                                    <div class="small mt-1">
                                        Kekuatan: <strong id="strength-label"></strong>
                                    </div>
                                </div>
                                <ul class="strength-rules" id="strength-rules">
                                    <li data-rule="length"><i class="bi bi-circle"></i>Min. 8 karakter</li>
                                    <li data-rule="case"><i class="bi bi-circle"></i>Huruf besar &amp; kecil</li>
                                    <li data-rule="number"><i class="bi bi-circle"></i>Angka</li>
                                    <li data-rule="symbol"><i class="bi bi-circle"></i>Simbol (!@#$…)</li>
                                </ul>
                            </div>

                            {{-- Ulangi password --}}
                            <div class="mb-4">
                                <div class="d-flex justify-content-between align-items-baseline">
                                    <label for="password_confirmation" class="form-label fw-medium">Ulangi password</label>
                                    <span class="char-count" data-count-for="password_confirmation" data-max="64">0/64</span>
                                </div>
                                <div class="input-group">
                                    <input id="password_confirmation" type="password" name="password_confirmation"
                                           maxlength="64" autocomplete="new-password" class="form-control" required>
                                    <button type="button" class="btn toggle-password" data-target="password_confirmation"
                                            aria-label="Tampilkan password" aria-pressed="false" title="Tampilkan password">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                </div>
                                <div class="small mt-1" id="confirm-msg" role="alert" aria-live="polite" hidden></div>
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

@push('scripts')
<script>
(function () {
    const $ = (id) => document.getElementById(id);
    const form = $('register-form');
    const pwd = $('password');
    const conf = $('password_confirmation');

    /* ---------- Hitungan karakter ---------- */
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

    /* ---------- Tombol mata ---------- */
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

    /* ---------- Kekuatan password ---------- */
    const levels = [
        null,
        { text: 'Lemah',       color: '#dc2626' },
        { text: 'Sedang',      color: '#f59e0b' },
        { text: 'Kuat',        color: '#65a30d' },
        { text: 'Sangat kuat', color: '#16a34a' },
    ];
    const bars = document.querySelectorAll('#strength .strength-bars span');

    function evaluate(v) {
        const rules = {
            length: v.length >= 8,
            case:   /[a-z]/.test(v) && /[A-Z]/.test(v),
            number: /\d/.test(v),
            symbol: /[^A-Za-z0-9]/.test(v),
        };
        let score = Object.values(rules).filter(Boolean).length;
        if (v.length >= 12 && score >= 3) score = 4;          // panjang 12+ dengan variasi cukup = sangat kuat
        if (score === 4 && v.length < 12) score = 3;          // 4 aturan terpenuhi tapi masih pendek = kuat
        if (!rules.length) score = Math.min(score, 1);        // di bawah 8 karakter maksimal "Lemah"
        if (!/[A-Za-z]/.test(v)) score = Math.min(score, 1);   // tanpa huruf sama sekali (mis. 12345678) = Lemah
        if (v.length > 0 && score === 0) score = 1;
        return { rules, score };
    }

    function renderStrength() {
        const v = pwd.value;
        const { rules, score } = evaluate(v);

        document.querySelectorAll('#strength-rules li').forEach((li) => {
            const ok = rules[li.dataset.rule];
            li.classList.toggle('ok', ok);
            li.querySelector('i').className = ok ? 'bi bi-check-circle-fill' : 'bi bi-circle';
        });

        const box = $('strength');
        box.hidden = v.length === 0;
        if (v.length === 0) return;

        const lv = levels[score];
        bars.forEach((b, i) => { b.style.background = i < score ? lv.color : ''; });
        const label = $('strength-label');
        label.textContent = lv.text;
        label.style.color = lv.color;
    }

    /* ---------- Cek kecocokan password ---------- */
    function renderMatch() {
        const msg = $('confirm-msg');
        if (conf.value.length === 0) {
            msg.hidden = true;
            conf.classList.remove('is-invalid', 'is-valid');
            conf.setCustomValidity('');
            return true;
        }
        const same = conf.value === pwd.value;
        msg.hidden = false;
        msg.className = 'small mt-1 ' + (same ? 'text-success' : 'text-danger');
        msg.innerHTML = same
            ? '<i class="bi bi-check-circle-fill me-1"></i>Password cocok.'
            : '<i class="bi bi-x-circle-fill me-1"></i>Password tidak sama dengan yang di atas.';
        conf.classList.toggle('is-invalid', !same);
        conf.classList.toggle('is-valid', same);
        conf.setCustomValidity(same ? '' : 'Password tidak sama.');
        return same;
    }

    pwd.addEventListener('input', () => { renderStrength(); renderMatch(); });
    conf.addEventListener('input', renderMatch);

    form.addEventListener('submit', (e) => {
        if (!renderMatch()) {
            e.preventDefault();
            conf.focus();
        }
    });

    renderStrength();
    renderMatch();
})();
</script>
@endpush
