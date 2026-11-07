<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AnalysisController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DatasetController;
use App\Http\Controllers\HistoryController;
use App\Http\Middleware\EnsureUserHasRole;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Role
|--------------------------------------------------------------------------
| Guest      : belum login. Hanya melihat beranda (landing page). Semua yang lain wajib login.
| Researcher : didapat lewat pendaftaran. Kelola dataset miliknya + riwayat aktivitasnya.
| Admin      : hanya dari seeder. Punya panel sendiri (/admin) untuk mengawasi dataset & pengguna.
*/

Route::view('/', 'public.home')->name('home');

// Hanya untuk yang belum login
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
});

// Wajib login (guest diarahkan ke halaman login, lalu kembali ke halaman tujuan)
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Dataset: akses per-data diatur DatasetPolicy (researcher = miliknya, admin = lihat/unduh/hapus semua)
    Route::resource('datasets', DatasetController::class)->only(['index', 'create', 'store', 'show', 'destroy']);
    Route::get('datasets/{dataset}/download', [DatasetController::class, 'download'])->name('datasets.download');

    // Analisis & dashboard (hanya baca; akses mengikuti DatasetPolicy::view)
    Route::get('datasets/{dataset}/analysis', [AnalysisController::class, 'show'])->name('datasets.analysis');
    Route::get('datasets/{dataset}/analysis/export', [AnalysisController::class, 'export'])->name('datasets.analysis.export');

    // Khusus researcher
    Route::middleware(EnsureUserHasRole::class.':researcher')->group(function () {
        Route::get('history', [HistoryController::class, 'index'])->name('history.index');
        Route::get('datasets/{dataset}/columns', [DatasetController::class, 'columns'])->name('datasets.columns');
        Route::put('datasets/{dataset}/columns', [DatasetController::class, 'updateColumns'])->name('datasets.columns.update');
        Route::get('datasets/{dataset}/data', [DatasetController::class, 'data'])->name('datasets.data');
        Route::put('datasets/{dataset}/data', [DatasetController::class, 'updateData'])->name('datasets.data.update');
        Route::post('datasets/{dataset}/clean', [DatasetController::class, 'clean'])->name('datasets.clean');
    });

    // Khusus admin
    Route::middleware(EnsureUserHasRole::class.':admin')
        ->prefix('admin')
        ->name('admin.')
        ->group(function () {
            Route::get('/', [Admin\DashboardController::class, 'index'])->name('dashboard');
            Route::get('datasets', [Admin\DatasetController::class, 'index'])->name('datasets.index');
            Route::get('users', [Admin\UserController::class, 'index'])->name('users.index');
            Route::delete('users/{user}', [Admin\UserController::class, 'destroy'])->name('users.destroy');
        });
});
