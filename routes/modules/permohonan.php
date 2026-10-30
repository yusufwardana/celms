<?php

use App\Http\Controllers\PermohonanController;
use Illuminate\Support\Facades\Route;

/*
|==========================================================================
| Marketplace-style Borrowing Workflow (Permohonan)
|==========================================================================
| Siswa routes — katalog, cart, submit, riwayat, cancel
| Admin routes — dashboard, approve, reject, ready, handover
|
| Authorization sepenuhnya via menu: middleware (dikonfigurasi superadmin).
| Tidak ada hardcode role di route.
|==========================================================================
*/

Route::middleware(['auth'])->prefix('permohonan')->name('permohonan.')->group(function () {

    // ---------------------------------------------------------------------
    // Katalog — Browse (view)
    // ---------------------------------------------------------------------
    Route::get('/katalog', [PermohonanController::class, 'katalog'])->name('katalog')
        ->middleware('menu:permohonan.katalog.view');
    Route::get('/katalog/{id}', [PermohonanController::class, 'detailBuku'])->name('katalog.detail')
        ->middleware('menu:permohonan.katalog.view');

    // ---------------------------------------------------------------------
    // Keranjang & Submit Permohonan (create)
    // ---------------------------------------------------------------------
    Route::post('/cart/add', [PermohonanController::class, 'cartAdd'])->name('cart.add')
        ->middleware('menu:permohonan.katalog.create');
    Route::post('/cart/{bukuId}/remove', [PermohonanController::class, 'cartRemove'])->name('cart.remove')
        ->middleware('menu:permohonan.katalog.create');
    Route::get('/cart', [PermohonanController::class, 'cartView'])->name('cart')
        ->middleware('menu:permohonan.katalog.create');
    Route::post('/submit', [PermohonanController::class, 'submit'])->name('submit')
        ->middleware('menu:permohonan.katalog.create');
    Route::post('/{id}/cancel', [PermohonanController::class, 'cancel'])->name('cancel')
        ->middleware('menu:permohonan.katalog.create');

    // ---------------------------------------------------------------------
    // Riwayat Permohonan (view)
    // ---------------------------------------------------------------------
    Route::get('/riwayat', [PermohonanController::class, 'riwayat'])->name('riwayat')
        ->middleware('menu:permohonan.katalog.view');

    // ---------------------------------------------------------------------
    // Admin — Dashboard & Aksi Permohonan
    // ---------------------------------------------------------------------
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('/', [PermohonanController::class, 'adminIndex'])->name('index')
            ->middleware('menu:permohonan.admin.view');
        Route::get('/{id}/review', [PermohonanController::class, 'review'])->name('review')
            ->middleware('menu:permohonan.admin.view');
        Route::post('/{id}/approve', [PermohonanController::class, 'approve'])->name('approve')
            ->middleware('menu:permohonan.admin.approve');
        Route::post('/{id}/reject', [PermohonanController::class, 'reject'])->name('reject')
            ->middleware('menu:permohonan.admin.approve');
        Route::post('/{id}/ready', [PermohonanController::class, 'readyForPickup'])->name('ready')
            ->middleware('menu:permohonan.admin.approve');
        Route::get('/{id}/handover', [PermohonanController::class, 'handoverForm'])->name('handover.form')
            ->middleware('menu:permohonan.admin.approve');
        Route::post('/{id}/handover', [PermohonanController::class, 'handover'])->name('handover')
            ->middleware('menu:permohonan.admin.approve');

        // Pengembalian, Perpanjangan & Struk
        Route::get('/pengembalian/{nomor_transaksi?}', [PermohonanController::class, 'pengembalianForm'])->name('pengembalian.form')
            ->middleware('menu:permohonan.admin.approve');
        Route::post('/{id}/pengembalian', [PermohonanController::class, 'prosesPengembalian'])->name('pengembalian.proses')
            ->middleware('menu:permohonan.admin.approve');
        Route::post('/{id}/perpanjang', [PermohonanController::class, 'perpanjang'])->name('perpanjang')
            ->middleware('menu:permohonan.admin.approve');
        Route::get('/{id}/cetak-struk', [PermohonanController::class, 'cetakStruk'])->name('cetak_struk')
            ->middleware('menu:permohonan.admin.view');
    });

    // ---------------------------------------------------------------------
    // Detail Permohonan (view) — HARUS setelah /admin agar tidak tertangkap wildcard
    // ---------------------------------------------------------------------
    Route::get('/{id}', [PermohonanController::class, 'show'])->name('show')
        ->middleware('menu:permohonan.view');
});
