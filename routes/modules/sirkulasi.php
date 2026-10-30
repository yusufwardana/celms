<?php

use App\Http\Controllers\DendaController;
use App\Http\Controllers\Sirkulasi\PengunjungController;
use App\Http\Controllers\Sirkulasi\ReservasiController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->prefix('sirkulasi')->name('sirkulasi.')->group(function () {

    // Redirect dashboard sirkulasi lama ke dashboard permohonan admin baru
    Route::get('/', function () {
        return redirect()->route('permohonan.admin.index');
    })->name('index');

    // Denda — manajemen pembayaran & waive
    Route::get('/denda', [DendaController::class, 'index'])->name('denda.index')
        ->middleware('menu:sirkulasi.denda.view');
    Route::get('/denda/export', [DendaController::class, 'export'])->name('denda.export')
        ->middleware('menu:sirkulasi.denda.print');
    Route::get('/denda/{denda}', [DendaController::class, 'show'])->name('denda.show')
        ->middleware('menu:sirkulasi.denda.view');
    Route::post('/denda/{denda}/bayar', [DendaController::class, 'bayar'])->name('denda.bayar')
        ->middleware('menu:sirkulasi.denda.approve');
    Route::post('/denda/{denda}/waive', [DendaController::class, 'waive'])->name('denda.waive')
        ->middleware('menu:sirkulasi.denda.approve');

    // Reservasi — manajemen antrian reservasi buku
    Route::get('/reservasi', [ReservasiController::class, 'index'])->name('reservasi.index')
        ->middleware('menu:sirkulasi.reservasi.view');
    Route::post('/reservasi/{reservasi}/fulfill', [ReservasiController::class, 'fulfill'])->name('reservasi.fulfill')
        ->middleware('menu:sirkulasi.reservasi.approve');
    Route::post('/reservasi/{reservasi}/cancel', [ReservasiController::class, 'cancel'])->name('reservasi.cancel')
        ->middleware('menu:sirkulasi.reservasi.approve');

    // Pengunjung — buku tamu perpustakaan
    Route::get('/pengunjung', [PengunjungController::class, 'index'])->name('pengunjung.index')
        ->middleware('menu:sirkulasi.pengunjung.view');
    Route::post('/pengunjung', [PengunjungController::class, 'store'])->name('pengunjung.store')
        ->middleware('menu:sirkulasi.pengunjung.create');
});
