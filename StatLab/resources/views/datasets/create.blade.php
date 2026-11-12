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
                    <label class="dropzone d-block mb-4" id="dropzone" for="file">
                        <i class="bi bi-cloud-arrow-up"></i>
                        <div class="fw-semibold mt-2" id="file-label">Klik untuk memilih file, atau seret ke sini</div>
                        <div class="small text-secondary">CSV, TXT, XLSX, XLS &middot; maksimal 20 MB &middot; hingga 100.000 baris</div>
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
                    <h6 class="section-title mb-3">Setelah diunggah</h6>
                    <ul class="small text-secondary ps-3 mb-0">
                        <li class="mb-1">Encoding dan pemisah kolom CSV dideteksi otomatis.</li>
                        <li class="mb-1">Tipe variabel (numerik, kategorik, tanggal, teks) ditebak otomatis dan bisa Anda ubah.</li>
                        <li class="mb-1">Nilai <code>NA</code>, <code>null</code>, <code>-</code>, dan sel kosong dihitung sebagai data kosong.</li>
                        <li>File asli tidak pernah diubah; hasil pembersihan disimpan terpisah.</li>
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

        const showFile = () => {
            const file = input.files[0];
            if (!file) return;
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
