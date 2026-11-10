{{--
    Tema "Ruang kerja riset" — hanya dimuat oleh layouts/app (researcher).
    Dimuat SETELAH partials/theme, jadi menimpa tampilan dasar tanpa mengubah tema admin / halaman publik.

    Konsep : lembar kerja laboratorium + naskah jurnal.
    Warna  : Bangku #F1F3F7 · Kertas #FFFFFF · Tinta #0E1A2F · Kobalt #2748E0 · Stabilo #F5C542
    Huruf  : Source Serif 4 (judul, angka, keterangan tabel/gambar) · IBM Plex Sans (antarmuka & data)
--}}
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600&family=Source+Serif+4:ital,opsz,wght@0,8..60,500;0,8..60,600;0,8..60,700;1,8..60,400;1,8..60,500&display=swap" rel="stylesheet">
<style>
    :root {
        --bs-font-sans-serif: 'IBM Plex Sans', system-ui, -apple-system, 'Segoe UI', sans-serif;
        --rw-serif: 'Source Serif 4', Georgia, 'Times New Roman', serif;

        --rw-bench: #f1f3f7;
        --rw-paper: #ffffff;
        --rw-line: #dde2ec;
        --rw-line-soft: #eaedf4;
        --rw-ink: #0e1a2f;
        --rw-ink-2: #3b4760;
        --rw-ink-3: #66728a;
        --rw-cobalt: #2748e0;
        --rw-cobalt-dark: #1e38b4;
        --rw-cobalt-soft: #e8edfd;
        --rw-marker: #f5c542;
        --rw-green: #1f7a54;   --rw-green-soft: #e2f3ea;
        --rw-amber: #9a6208;   --rw-amber-soft: #fcf1d6;
        --rw-red: #b4361b;     --rw-red-soft: #fbe7e1;
        --rw-sky: #17639a;     --rw-sky-soft: #e0eefa;

        --bs-primary: #2748e0;
        --bs-primary-rgb: 39, 72, 224;
        --bs-link-color: #2748e0;
        --bs-link-color-rgb: 39, 72, 224;
        --bs-link-hover-color: #1e38b4;
        --bs-body-bg: var(--rw-bench);
        --bs-body-color: var(--rw-ink);
        --bs-secondary-color: var(--rw-ink-3);
        --bs-border-color: var(--rw-line);
        --bs-border-radius: .5rem;
        --sl-sidebar: #0e1a2f;
        --sl-sidebar-hover: #17263f;
    }

    html { scroll-behavior: smooth; }
    body.rw { background: var(--rw-bench); color: var(--rw-ink); font-size: .94rem; line-height: 1.55; -webkit-font-smoothing: antialiased; }
    .rw .text-secondary { color: var(--rw-ink-3) !important; }
    .rw a { text-underline-offset: 3px; }
    .rw :focus-visible { outline: 2px solid var(--rw-cobalt); outline-offset: 2px; }
    @media (prefers-reduced-motion: reduce) { html { scroll-behavior: auto; } .rw * { transition: none !important; } }

    /* ---------- Rangka halaman ---------- */
    .rw .workspace { max-width: 1240px; margin: 0 auto; }
    .rw main { background:
        linear-gradient(var(--rw-bench), var(--rw-bench)); }

    .rw .page-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-end; gap: 1rem;
        padding-bottom: 1.1rem; margin-bottom: 1.5rem; border-bottom: 1px solid var(--rw-line); }
    .rw .page-title { font-family: var(--rw-serif); font-weight: 600; font-size: 1.85rem; letter-spacing: -.012em; line-height: 1.2; color: var(--rw-ink); }
    .rw .page-title.h3 { font-size: 1.85rem; }
    .rw .page-sub { color: var(--rw-ink-3); margin: .3rem 0 0; max-width: 62ch; }
    .rw .page-head .page-title { margin: 0; }

    .rw .section-title { font-family: var(--rw-serif); font-weight: 600; font-size: 1.2rem; letter-spacing: -.005em; margin: 0; }
    .rw .back-link { color: var(--rw-ink-3); text-decoration: none; font-size: .85rem; }
    .rw .back-link:hover { color: var(--rw-cobalt); }

    /* ---------- Sidebar ---------- */
    .rw .sidebar { width: 252px; background: var(--sl-sidebar); border-right: 1px solid #1b2b47; }
    .rw .sidebar .brand { font-family: var(--rw-serif); font-weight: 600; font-size: 1.3rem; letter-spacing: -.01em; gap: .6rem !important; }
    .rw .sidebar .brand-mark { width: 32px; height: 32px; border-radius: .5rem; background: var(--rw-cobalt); box-shadow: inset 0 -3px 0 var(--rw-marker); }
    .rw .sidebar .brand small { display: block; font-family: var(--bs-font-sans-serif); font-weight: 400; font-size: .7rem; color: #8b9ab5; letter-spacing: 0; margin-top: -.15rem; }
    .rw .sidebar .nav-label { color: #6f7f9c; font-size: .74rem; letter-spacing: .02em; text-transform: none; font-weight: 500; margin: 1.4rem 0 .4rem; }
    .rw .sidebar .nav-link { color: #b4c0d6; border-radius: .5rem; padding: .55rem .8rem; font-weight: 500; position: relative; }
    .rw .sidebar .nav-link i { font-size: 1.02rem; opacity: .9; }
    .rw .sidebar .nav-link:hover { background: var(--sl-sidebar-hover); color: #fff; }
    .rw .sidebar .nav-link.active { background: #1a2c4b; color: #fff; box-shadow: none; }
    .rw .sidebar .nav-link.active::before { content: ""; position: absolute; left: -.75rem; top: .45rem; bottom: .45rem; width: 4px; border-radius: 0 4px 4px 0; background: var(--rw-marker); }
    .rw .sidebar .nav-link.disabled { opacity: .6; }
    .rw .sidebar .soon { margin-left: auto; font-size: .66rem; font-weight: 500; padding: .08rem .4rem; border-radius: 99px; background: #1b2b47; color: #8b9ab5; }
    .rw .sidebar .avatar { background: var(--rw-cobalt); font-family: var(--rw-serif); }
    .rw .sidebar .badge { background: #1b2b47 !important; color: #b4c0d6 !important; font-weight: 500; }
    .rw .mobile-bar { background: var(--sl-sidebar) !important; }

    /* ---------- Kartu & panel ---------- */
    .rw .card { background: var(--rw-paper); border: 1px solid var(--rw-line); border-radius: .75rem; box-shadow: 0 1px 0 rgba(14, 26, 47, .03); }
    .rw .card-header { background: var(--rw-paper); border-bottom: 1px solid var(--rw-line-soft); border-radius: .75rem .75rem 0 0 !important; font-weight: 600; }
    .rw .card-footer { background: #fafbfd; border-top: 1px solid var(--rw-line-soft); border-radius: 0 0 .75rem .75rem !important; }
    .rw .bg-light { background: #f7f8fb !important; }
    .rw .border, .rw .border-bottom, .rw .border-top { border-color: var(--rw-line-soft) !important; }
    .rw .border { border-color: var(--rw-line) !important; }

    /* Kartu angka: lembar catatan, angka bergaya serif */
    .rw .stat-card { position: relative; overflow: hidden; }
    .rw .stat-card .card-body { padding: 1rem 1.1rem; }
    .rw .stat-card .icon { width: 34px; height: 34px; border-radius: .5rem; font-size: 1.05rem; }
    .rw .stat-card .value, .rw .stat-card .fw-bold.fs-5 { font-family: var(--rw-serif); font-weight: 600; font-size: 1.75rem !important; letter-spacing: -.01em; line-height: 1.1; font-variant-numeric: lining-nums tabular-nums; }
    .rw .stat-card .text-secondary.small { font-size: .8rem !important; }
    .rw .bg-soft-primary { background: var(--rw-cobalt-soft); color: var(--rw-cobalt); }
    .rw .bg-soft-success { background: var(--rw-green-soft); color: var(--rw-green); }
    .rw .bg-soft-warning { background: var(--rw-amber-soft); color: var(--rw-amber); }
    .rw .bg-soft-info    { background: var(--rw-sky-soft);   color: var(--rw-sky); }
    .rw .bg-soft-danger  { background: var(--rw-red-soft);   color: var(--rw-red); }
    .rw .bg-soft-secondary { background: #eceff5; color: var(--rw-ink-2); }

    /* Deretan angka ringkas (dashboard) */
    .rw .ledger { display: grid; grid-template-columns: repeat(4, 1fr); background: var(--rw-paper); border: 1px solid var(--rw-line); border-radius: .75rem; overflow: hidden; }
    .rw .ledger > div { padding: 1.05rem 1.25rem; border-right: 1px solid var(--rw-line-soft); }
    .rw .ledger > div:last-child { border-right: 0; }
    .rw .ledger .k { color: var(--rw-ink-3); font-size: .8rem; }
    .rw .ledger .v { font-family: var(--rw-serif); font-weight: 600; font-size: 2rem; line-height: 1.15; letter-spacing: -.015em; font-variant-numeric: lining-nums tabular-nums; }
    .rw .ledger .h { color: var(--rw-ink-3); font-size: .76rem; }
    @media (max-width: 767.98px) {
        .rw .ledger { grid-template-columns: 1fr 1fr; }
        .rw .ledger > div:nth-child(2) { border-right: 0; }
        .rw .ledger > div:nth-child(-n+2) { border-bottom: 1px solid var(--rw-line-soft); }
    }

    /* ---------- Alur kerja (urutan nyata: impor → variabel → bersih → analisis) ---------- */
    .rw .pipeline { display: grid; grid-template-columns: repeat(4, 1fr); gap: 0; margin: 0; padding: 0; list-style: none; counter-reset: step; }
    .rw .pipeline li { position: relative; padding: 0 1rem 0 0; counter-increment: step; }
    .rw .pipeline li::before { content: ""; position: absolute; top: 13px; left: 30px; right: 6px; height: 2px; background: var(--rw-line); }
    .rw .pipeline li:last-child::before { display: none; }
    .rw .pipeline .dot { position: relative; z-index: 1; width: 28px; height: 28px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center;
        font-size: .78rem; font-weight: 600; background: var(--rw-paper); border: 2px solid var(--rw-line); color: var(--rw-ink-3); }
    .rw .pipeline .dot::after { content: counter(step); }
    .rw .pipeline li.done .dot { background: var(--rw-cobalt); border-color: var(--rw-cobalt); color: #fff; }
    .rw .pipeline li.done .dot::after { content: "\F26E"; font-family: 'bootstrap-icons'; font-size: .8rem; }
    .rw .pipeline li.done::before { background: var(--rw-cobalt); }
    .rw .pipeline li.now .dot { border-color: var(--rw-cobalt); color: var(--rw-cobalt); box-shadow: 0 0 0 4px var(--rw-cobalt-soft); }
    .rw .pipeline .t { display: block; margin-top: .5rem; font-weight: 600; font-size: .88rem; }
    .rw .pipeline .d { display: block; color: var(--rw-ink-3); font-size: .78rem; line-height: 1.4; }
    .rw .pipeline a { color: inherit; text-decoration: none; display: block; }
    .rw .pipeline a:hover .t { color: var(--rw-cobalt); }
    @media (max-width: 767.98px) {
        .rw .pipeline { grid-template-columns: 1fr 1fr; row-gap: 1.1rem; }
        .rw .pipeline li::before { display: none; }
    }

    /* ---------- Tombol & formulir ---------- */
    .rw .btn { border-radius: .5rem; font-weight: 500; }
    .rw .btn-primary { --bs-btn-bg: #2748e0; --bs-btn-border-color: #2748e0; --bs-btn-hover-bg: #1e38b4; --bs-btn-hover-border-color: #1e38b4;
        --bs-btn-active-bg: #182e96; --bs-btn-active-border-color: #182e96; --bs-btn-disabled-bg: #2748e0; --bs-btn-disabled-border-color: #2748e0; }
    .rw .btn-outline-primary { --bs-btn-color: #2748e0; --bs-btn-border-color: #b7c4f6; --bs-btn-hover-bg: #2748e0; --bs-btn-hover-border-color: #2748e0; --bs-btn-active-bg: #1e38b4; --bs-btn-active-border-color: #1e38b4; }
    .rw .btn-light { --bs-btn-bg: #fff; --bs-btn-border-color: var(--rw-line); --bs-btn-hover-bg: #f5f7fb; --bs-btn-hover-border-color: #c7cfde; --bs-btn-color: var(--rw-ink-2); }
    .rw .btn-warning { --bs-btn-bg: var(--rw-marker); --bs-btn-border-color: var(--rw-marker); --bs-btn-hover-bg: #e8b52c; --bs-btn-hover-border-color: #e8b52c; --bs-btn-color: #2b2100; }
    .rw .form-control, .rw .form-select, .rw .input-group-text { border-color: var(--rw-line); border-radius: .5rem; }
    .rw .input-group > .form-control { border-radius: 0 .5rem .5rem 0; }
    .rw .input-group > .input-group-text { border-radius: .5rem 0 0 .5rem; background: #fff !important; color: var(--rw-ink-3); }
    .rw .form-control:focus, .rw .form-select:focus, .rw .form-check-input:focus { border-color: #7f95ee; box-shadow: 0 0 0 .22rem rgba(39, 72, 224, .14); }
    .rw .form-check-input:checked { background-color: #2748e0; border-color: #2748e0; }
    .rw .form-label { font-size: .86rem; }
    .rw .option-card { border: 1px solid var(--rw-line); border-radius: .6rem; background: #fff; cursor: pointer; }
    .rw .option-card:hover { border-color: #b7c4f6; }
    .rw .option-card:has(input:checked) { border-color: var(--rw-cobalt); background: #f4f6ff; box-shadow: inset 3px 0 0 var(--rw-cobalt); }
    .rw .dropzone { border: 2px dashed #b7c4f6; border-radius: .75rem; background: repeating-linear-gradient(0deg, #f8f9ff, #f8f9ff 27px, #eff2fd 28px); }
    .rw .dropzone:hover, .rw .dropzone.is-dragover { border-color: var(--rw-cobalt); background: #eef2ff; }
    .rw .dropzone i { color: var(--rw-cobalt); }

    /* ---------- Lencana ---------- */
    .rw .badge { font-weight: 500; font-size: .74rem; border-radius: 99px; padding: .32em .7em; }
    .rw .badge.text-bg-primary   { background: var(--rw-cobalt-soft) !important; color: var(--rw-cobalt-dark) !important; }
    .rw .badge.text-bg-success   { background: var(--rw-green-soft) !important;  color: var(--rw-green) !important; }
    .rw .badge.text-bg-warning   { background: var(--rw-amber-soft) !important;  color: var(--rw-amber) !important; }
    .rw .badge.text-bg-danger    { background: var(--rw-red-soft) !important;    color: var(--rw-red) !important; }
    .rw .badge.text-bg-info      { background: var(--rw-sky-soft) !important;    color: var(--rw-sky) !important; }
    .rw .badge.text-bg-secondary { background: #eceff5 !important;               color: var(--rw-ink-2) !important; }
    .rw .badge.text-bg-light     { background: #fff !important;                  color: var(--rw-ink-2) !important; }
    .rw .badge.text-uppercase { font-size: .68rem; letter-spacing: .03em; border-radius: .35rem; }

    /* ---------- Tabel gaya naskah (tiga garis) ---------- */
    .rw .table { --bs-table-bg: transparent; --bs-table-hover-bg: #f5f7fc; --bs-table-color: var(--rw-ink); font-variant-numeric: tabular-nums; }
    .rw .table > :not(caption) > * > * { padding: .7rem 1rem; border-bottom-color: var(--rw-line-soft); }
    .rw .table-sm > :not(caption) > * > * { padding: .45rem .8rem; }
    .rw .table thead th { background: #fafbfd; color: var(--rw-ink-2); font-size: .8rem; font-weight: 600; text-transform: none; letter-spacing: 0;
        border-top: 1.5px solid var(--rw-ink); border-bottom: 1px solid var(--rw-ink); white-space: nowrap; }
    .rw .table-scroll { border-bottom: 1.5px solid var(--rw-ink); }
    .rw .table-scroll thead th { background: #fafbfd; }
    .rw .table-responsive > .table { border-bottom: 1.5px solid var(--rw-ink); }
    .rw .table > tbody > tr:last-child > * { border-bottom: 0; }
    .rw .rownum { color: #9aa5bb; font-size: .8rem; }
    .rw .card > .table-responsive:first-child > .table thead th:first-child,
    .rw .card > .table-scroll:first-child thead th:first-child { border-top-left-radius: 0; }

    /* Keterangan tabel & gambar ala APA: "Tabel 1" tebal, judul miring */
    .rw .ms-caption { font-family: var(--rw-serif); padding: .85rem 1.1rem .7rem; border-bottom: 1px solid var(--rw-line-soft); line-height: 1.4; }
    .rw .ms-caption b { font-weight: 700; display: block; font-size: .88rem; letter-spacing: .01em; }
    .rw .ms-caption i { font-size: 1rem; font-weight: 500; }
    .rw .ms-note { font-family: var(--rw-serif); font-size: .84rem; color: var(--rw-ink-2); padding: .6rem 1.1rem .75rem; line-height: 1.5; }
    .rw .ms-note em { font-weight: 600; }
    .rw .figure-card .ms-caption { border-bottom: 0; padding-bottom: .2rem; }
    .rw .copy-btn { font-size: .78rem; }

    .rw .head-block { padding-bottom: 1.1rem; border-bottom: 1px solid var(--rw-line); margin-bottom: 1.5rem !important; }
    .rw .fig-no { font-family: var(--rw-serif); font-weight: 700; margin-right: .35rem; }
    .rw .fig-title { font-family: var(--rw-serif); font-style: italic; font-weight: 500; font-size: 1.02rem; }

    /* Draf kalimat hasil */
    .rw .draft-sheet { position: relative; background: #fff; border: 1px solid var(--rw-line); border-radius: .75rem; padding: 1.4rem 1.6rem 1.2rem 2.2rem;
        background-image: linear-gradient(90deg, transparent 1.15rem, #f3b6ac 1.15rem, #f3b6ac calc(1.15rem + 1px), transparent calc(1.15rem + 1px)); }
    .rw .draft-sheet .label { font-size: .78rem; font-weight: 600; color: var(--rw-ink-3); display: flex; align-items: center; gap: .4rem; margin-bottom: .6rem; }
    .rw .draft-sheet .label .chip { background: var(--rw-marker); color: #2b2100; padding: .05rem .5rem; border-radius: .3rem; font-size: .72rem; }
    .rw .draft-sheet p { font-family: var(--rw-serif); font-size: 1.05rem; line-height: 1.75; max-width: 72ch; margin-bottom: .5rem; text-align: left; hyphens: auto; }
    .rw .draft-sheet p i { font-style: italic; }

    /* ---------- Tab ---------- */
    .rw .nav-tabs { border-bottom: 1px solid var(--rw-line); gap: .25rem; }
    .rw .nav-tabs .nav-link { color: var(--rw-ink-3); font-weight: 500; border: 0; border-bottom: 2px solid transparent; padding: .8rem 1rem; margin-bottom: -1px; }
    .rw .nav-tabs .nav-link:hover { color: var(--rw-ink); }
    .rw .nav-tabs .nav-link.active { color: var(--rw-cobalt); border-bottom-color: var(--rw-cobalt); background: transparent; }

    /* ---------- Garis waktu (riwayat) ---------- */
    .rw .timeline { position: relative; list-style: none; margin: 0; padding: 0 0 0 .1rem; }
    .rw .timeline::before { content: ""; position: absolute; left: 17px; top: 6px; bottom: 6px; width: 2px; background: var(--rw-line-soft); }
    .rw .timeline li { position: relative; display: flex; gap: .85rem; padding: .55rem 0; }
    .rw .timeline .pin { position: relative; z-index: 1; flex: 0 0 36px; width: 36px; height: 36px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center;
        border: 3px solid var(--rw-paper); font-size: .9rem; }
    .rw .timeline.compact .pin { flex-basis: 30px; width: 30px; height: 30px; font-size: .8rem; }
    .rw .timeline.compact::before { left: 14px; }
    .rw .day-label { font-family: var(--rw-serif); font-weight: 600; font-size: 1.02rem; margin: 1.5rem 0 .6rem; color: var(--rw-ink); }
    .rw .day-label:first-of-type { margin-top: 0; }

    /* ---------- Daftar dataset (kartu baris) ---------- */
    .rw .row-link { display: flex; justify-content: space-between; align-items: center; gap: 1rem; padding: .95rem 1.15rem; text-decoration: none; color: inherit;
        border-bottom: 1px solid var(--rw-line-soft); transition: background .12s; }
    .rw .row-link:last-child { border-bottom: 0; }
    .rw .row-link:hover { background: #f7f9fe; }
    .rw .row-link .name { font-weight: 600; color: var(--rw-ink); }
    .rw .row-link:hover .name { color: var(--rw-cobalt); }

    /* ---------- Lain-lain ---------- */
    .rw .alert { border-radius: .6rem; border-width: 1px; }
    .rw .alert-success { background: var(--rw-green-soft); border-color: #bfe3cf; color: #134d35; }
    .rw .alert-danger  { background: var(--rw-red-soft);   border-color: #f2c4b8; color: #7e2411; }
    .rw .alert-warning { background: var(--rw-amber-soft); border-color: #f0d89a; color: #6b4306; }
    .rw .dropdown-menu { border-color: var(--rw-line); border-radius: .6rem; box-shadow: 0 10px 30px rgba(14, 26, 47, .12); }
    .rw .progress { background: #e9edf5; }
    .rw .empty-state { color: var(--rw-ink-3); }
    .rw .empty-state i { color: #98a8e8; }
    .rw .empty-state p { font-family: var(--rw-serif); font-size: 1.02rem; color: var(--rw-ink-2); }
    .rw .pagination { --bs-pagination-active-bg: #2748e0; --bs-pagination-active-border-color: #2748e0; --bs-pagination-color: var(--rw-ink-2); --bs-pagination-border-color: var(--rw-line); }
    .rw code { color: var(--rw-cobalt-dark); background: var(--rw-cobalt-soft); padding: .05rem .3rem; border-radius: .25rem; font-size: .85em; }
    .rw .chart-box { height: 310px; }

    @media print {
        .rw .draft-sheet, .rw .copy-btn { break-inside: avoid; }
        .rw .copy-btn { display: none !important; }
    }
</style>
