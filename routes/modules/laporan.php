<?php

use App\Http\Controllers\LaporanController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->prefix('laporan')->name('laporan.')->group(function () {
    Route::get('/', [LaporanController::class, 'index'])->name('index')
        ->middleware('menu:laporan.view');
    // BUG-406: generate menghasilkan HTML preview → butuh laporan.view saja.
    // Gate export (excel/pdf/print) dicek di controller (laporan.export_pdf).
    Route::get('/generate', [LaporanController::class, 'generate'])->name('generate')
        ->middleware('menu:laporan.view');
});
