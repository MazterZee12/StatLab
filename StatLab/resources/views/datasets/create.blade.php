@extends('layouts.app')

@section('title', 'Unggah Dataset')

@section('content')
    <div class="page-head">
        <div>
            <a href="{{ route('datasets.index') }}" class="back-link"><i class="bi bi-arrow-left"></i> Kembali</a>
            <h1 class="page-title mt-1">Impor data penelitian</h1>
            <p class="page-sub">Baris pertama file harus berisi nama kolom. Satu baris mewakili satu observasi.</p>
        </div>
    </div>

    <div class="row">
        <div class="col-xl-8">
            @include('partials.errors')

            <form method="POST" action="{{ route('datasets.store') }}" enctype="multipart/form-data" id="upload-form" class="card">
                @csrf
                <div class="card-body p-4">
                    @if ($limits['limited_by_php'])
                        <div class="alert alert-warning small">
                            <i class="bi bi-exclamation-triangle me-1"></i>
                            Server ini baru mengizinkan file sampai <strong>{{ $limits['effective_mb'] }} MB</strong>, lebih kecil dari batas aplikasi ({{ $limits['app_mb'] }} MB).
                            Untuk file lebih besar, minta pengelola server menaikkan <code>upload_max_filesize</code> dan <code>post_max_size</code> di php.ini.
                        </div>
                    @endif
                    <div class="alert alert-danger small d-none" id="size-error"></div>
                    <label class="dropzone d-block mb-4" id="dropzone" for="file">
                        <i class="bi bi-cloud-arrow-up"></i>
                        <div class="fw-semibold mt-2" id="file-label">Klik untuk memilih file, atau seret ke sini</div>
                        <div class="small text-secondary">CSV, TXT, XLSX, XLS &middot; maksimal {{ rtrim(rtrim(number_format($limits['effective_mb'], 1), '0'), '.') }} MB &middot; hingga 100.000 baris</div>
                        <input type="file" id="file" name="file" class="d-none" accept=".csv,.txt,.xlsx,.xls,text/csv,text/plain,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel" required>
                    </label>

                    <div class="row g-3">
                        <div class="col-md-7">
                            <label for="name" class="form-label fw-medium">Nama dataset <span class="text-secondary fw-normal">(opsional)</span></label>
                            <input id="name" type="text" name="name" value="{{ old('name') }}" class="form-control" placeholder="Contoh: Survei Prestasi Mahasiswa 2026">
                        </div>
                        <div class="col-md-5">
                            <label for="sheet_name" class="form-label fw-medium">Nama sheet <span class="text-secondary fw-normal">(Excel)</span></label>
                            <input id="sheet_name" type="text" name="sheet_name" value="{{ old('sheet_name') }}" class="form-control" placeholder="Kosongkan = sheet aktif">
                        </div>

                    </div>
                </div>
                <div class="card-footer bg-white d-flex justify-content-end gap-2 py-3">
                    <a href="{{ route('datasets.index') }}" class="btn btn-light border">Batal</a>
                    <button type="submit" class="btn btn-primary px-4" id="submit-btn">
                        <span class="spinner-border spinner-border-sm me-1 d-none" id="spinner"></span> Unggah &amp; analisis struktur
                    </button>
                </div>
            </form>
        </div>

        <div class="col-xl-4 mt-3 mt-xl-0">
            <div class="card">
                <div class="card-body">
                    <h6 class="section-title mb-3">Setelah file diunggah</h6>
                    <ul class="small text-secondary ps-3 mb-0">
                        <li class="mb-2">Anda tidak perlu mengatur apa pun. Sistem otomatis mengenali huruf, simbol, dan tanda pemisah antar kolom di file Anda.</li>
                        <li class="mb-2">Setiap kolom ditebak jenisnya: angka, kategori (misalnya laki-laki/perempuan), tanggal, atau teks biasa. Kalau tebakannya kurang pas, Anda bisa mengubahnya sendiri.</li>
                        <li class="mb-2">Sel yang berisi <code>NA</code>, <code>null</code>, tanda <code>-</code>, atau dibiarkan kosong dianggap sebagai data yang belum terisi.</li>
                        <li>File asli Anda aman dan tidak pernah diubah. Kalau Anda merapikan atau mengedit data, hasilnya disimpan sebagai salinan terpisah.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    (() => {
        const input = document.getElementById('file');
        const zone = document.getElementById('dropzone');
        const label = document.getElementById('file-label');
        const nameInput = document.getElementById('name');
        const sizeError = document.getElementById('size-error');
        const maxBytes = @json($limits['effective_bytes']);
        const maxMb = @json($limits['effective_mb']);

        const showFile = () => {
            const file = input.files[0];
            if (!file) return;
            const tooBig = file.size > maxBytes;
            sizeError.classList.toggle('d-none', !tooBig);
            document.getElementById('submit-btn').disabled = tooBig;
            if (tooBig) {
                sizeError.textContent = `File ini ${(file.size / 1024 / 1024).toFixed(1)} MB, sedangkan batas di server ini ${maxMb} MB. Perkecil file atau minta pengelola server menaikkan batas unggah.`;
            }
            label.textContent = `${file.name} (${(file.size / 1024 / 1024).toFixed(2)} MB)`;
            if (!nameInput.value) nameInput.placeholder = file.name.replace(/\.[^.]+$/, '');
        };

        input.addEventListener('change', showFile);
        ['dragenter', 'dragover'].forEach(e => zone.addEventListener(e, ev => { ev.preventDefault(); zone.classList.add('is-dragover'); }));
        ['dragleave', 'drop'].forEach(e => zone.addEventListener(e, ev => { ev.preventDefault(); zone.classList.remove('is-dragover'); }));
        zone.addEventListener('drop', ev => {
            const file = ev.dataTransfer.files[0];
            if (!file) return;
            if (!/\.(csv|txt|xlsx|xls)$/i.test(file.name)) {
                label.textContent = 'Format tidak didukung. Gunakan CSV, TXT, XLSX, atau XLS.';
                return;
            }
            input.files = ev.dataTransfer.files;
            showFile();
        });

        document.getElementById('upload-form').addEventListener('submit', () => {
            document.getElementById('submit-btn').disabled = true;
            document.getElementById('spinner').classList.remove('d-none');
        });
    })();
</script>
@endpush
