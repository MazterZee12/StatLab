<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
    :root {
        --bs-font-sans-serif: 'Inter', system-ui, -apple-system, 'Segoe UI', sans-serif;
        --bs-primary: #4f46e5;
        --bs-primary-rgb: 79, 70, 229;
        --bs-link-color: #4f46e5;
        --bs-link-color-rgb: 79, 70, 229;
        --bs-link-hover-color: #4338ca;
        --bs-body-bg: #f6f7fb;
        --bs-border-radius: .625rem;
        --sl-sidebar: #0f172a;
        --sl-sidebar-hover: #1e293b;
    }
    body { background: var(--bs-body-bg); color: #1e293b; }

    .btn-primary {
        --bs-btn-bg: #4f46e5; --bs-btn-border-color: #4f46e5;
        --bs-btn-hover-bg: #4338ca; --bs-btn-hover-border-color: #4338ca;
        --bs-btn-active-bg: #3730a3; --bs-btn-active-border-color: #3730a3;
        --bs-btn-disabled-bg: #4f46e5; --bs-btn-disabled-border-color: #4f46e5;
    }
    .btn-outline-primary {
        --bs-btn-color: #4f46e5; --bs-btn-border-color: #4f46e5;
        --bs-btn-hover-bg: #4f46e5; --bs-btn-hover-border-color: #4f46e5;
        --bs-btn-active-bg: #4338ca; --bs-btn-active-border-color: #4338ca;
    }
    .form-control:focus, .form-select:focus, .form-check-input:focus {
        border-color: #818cf8; box-shadow: 0 0 0 .25rem rgba(79, 70, 229, .15);
    }
    .form-check-input:checked { background-color: #4f46e5; border-color: #4f46e5; }

    .card { border: 1px solid #e8eaf2; border-radius: 1rem; box-shadow: 0 1px 2px rgba(15, 23, 42, .04); }
    .card-header { background: #fff; border-bottom: 1px solid #eef0f6; border-radius: 1rem 1rem 0 0 !important; }

    /* Sidebar */
    .sidebar { width: 264px; min-height: 100vh; background: var(--sl-sidebar); position: sticky; top: 0; height: 100vh; }
    .offcanvas.sidebar { position: fixed; height: 100%; min-height: 0; --bs-offcanvas-width: 270px; width: 270px; }
    .sidebar .brand { color: #fff; font-weight: 700; font-size: 1.25rem; letter-spacing: -.02em; text-decoration: none; }
    .sidebar .brand-mark { width: 34px; height: 34px; border-radius: .6rem; background: linear-gradient(135deg, #6366f1, #8b5cf6); display: inline-flex; align-items: center; justify-content: center; }
    .sidebar .nav-link { color: #94a3b8; border-radius: .6rem; padding: .6rem .8rem; display: flex; align-items: center; gap: .65rem; font-weight: 500; font-size: .92rem; }
    .sidebar .nav-link:hover { background: var(--sl-sidebar-hover); color: #fff; }
    .sidebar .nav-link.active { background: #4f46e5; color: #fff; box-shadow: 0 4px 14px rgba(79, 70, 229, .35); }
    .sidebar .nav-link.disabled { opacity: .45; pointer-events: none; }
    .sidebar .nav-label { color: #475569; font-size: .7rem; text-transform: uppercase; letter-spacing: .08em; padding: 0 .8rem; margin: 1.1rem 0 .4rem; }
    .avatar { width: 36px; height: 36px; border-radius: 50%; background: #334155; color: #fff; display: inline-flex; align-items: center; justify-content: center; font-weight: 600; font-size: .85rem; }

    .page-title { font-weight: 700; letter-spacing: -.02em; margin: 0; }
    .page-sub { color: #64748b; margin: .15rem 0 0; }

    /* Kartu statistik */
    .stat-card .icon { width: 44px; height: 44px; border-radius: .8rem; display: inline-flex; align-items: center; justify-content: center; font-size: 1.25rem; }
    .stat-card .value { font-size: 1.75rem; font-weight: 700; letter-spacing: -.02em; line-height: 1.1; }
    .bg-soft-primary { background: #eef2ff; color: #4f46e5; }
    .bg-soft-success { background: #dcfce7; color: #16a34a; }
    .bg-soft-warning { background: #fef3c7; color: #d97706; }
    .bg-soft-info { background: #e0f2fe; color: #0284c7; }

    /* Tabel */
    .table > :not(caption) > * > * { padding: .75rem 1rem; }
    .table thead th { font-size: .75rem; text-transform: uppercase; letter-spacing: .05em; color: #64748b; font-weight: 600; background: #f8fafc; border-bottom: 1px solid #e8eaf2; white-space: nowrap; }
    .table-scroll { max-height: 440px; overflow: auto; }
    .table-scroll thead th { position: sticky; top: 0; z-index: 1; }
    .rownum { color: #94a3b8; font-variant-numeric: tabular-nums; width: 1%; }

    .nav-tabs { border-bottom: 1px solid #e8eaf2; }
    .nav-tabs .nav-link { color: #64748b; border: 0; border-bottom: 2px solid transparent; font-weight: 500; padding: .7rem 1rem; }
    .nav-tabs .nav-link:hover { color: #1e293b; }
    .nav-tabs .nav-link.active { color: #4f46e5; border-bottom-color: #4f46e5; background: transparent; }

    .empty-state { text-align: center; padding: 3.5rem 1rem; color: #64748b; }
    .empty-state i { font-size: 2.5rem; color: #a5b4fc; }

    .dropzone { border: 2px dashed #c7d2fe; border-radius: 1rem; background: #f8f9ff; padding: 2rem 1rem; text-align: center; cursor: pointer; transition: .15s; }
    .dropzone:hover, .dropzone.is-dragover { border-color: #4f46e5; background: #eef2ff; }
    .dropzone i { font-size: 2.25rem; color: #6366f1; }

    .option-card { border: 1px solid #e8eaf2; border-radius: .8rem; padding: .85rem 1rem; }
    .option-card:has(input:checked) { border-color: #818cf8; background: #f5f6ff; }

    /* Halaman publik */
    .hero { background: radial-gradient(1200px 400px at 50% -10%, #e0e7ff 0%, transparent 70%); }
    .step-num { width: 38px; height: 38px; border-radius: 50%; background: #eef2ff; color: #4f46e5; display: inline-flex; align-items: center; justify-content: center; font-weight: 700; }

    /* Form auth: hitungan karakter, tombol mata, kekuatan password */
    .char-count { font-size: .75rem; color: #94a3b8; font-variant-numeric: tabular-nums; }
    .char-count.is-limit { color: #d97706; font-weight: 600; }
    .toggle-password { border-color: var(--bs-border-color); color: #64748b; background: #fff; }
    .toggle-password:hover, .toggle-password:focus { background: #f8fafc; color: #4f46e5; border-color: var(--bs-border-color); }
    .strength-bars { display: flex; gap: .3rem; }
    .strength-bars span { flex: 1; height: 5px; border-radius: 99px; background: #e2e8f0; transition: background .2s; }
    .strength-rules { list-style: none; padding: 0; margin: .5rem 0 0; display: grid; grid-template-columns: 1fr 1fr; gap: .15rem .75rem; font-size: .75rem; color: #94a3b8; }
    .strength-rules li.ok { color: #16a34a; }
    .strength-rules li i { margin-right: .25rem; }
</style>
