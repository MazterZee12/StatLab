<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DatasetController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'public.home')->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Dataset
    Route::resource('datasets', DatasetController::class)->only(['index', 'create', 'store', 'show', 'destroy']);
    Route::get('datasets/{dataset}/columns', [DatasetController::class, 'columns'])->name('datasets.columns');
    Route::put('datasets/{dataset}/columns', [DatasetController::class, 'updateColumns'])->name('datasets.columns.update');
    Route::post('datasets/{dataset}/clean', [DatasetController::class, 'clean'])->name('datasets.clean');
    Route::get('datasets/{dataset}/download', [DatasetController::class, 'download'])->name('datasets.download');
});
