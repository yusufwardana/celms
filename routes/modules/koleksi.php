<?php

use App\Http\Controllers\Koleksi\BukuController;
use App\Http\Controllers\Koleksi\BukuImportController;
use App\Http\Controllers\Koleksi\EksemplarController;
use App\Http\Controllers\Koleksi\InventarisController;
use App\Http\Controllers\Koleksi\KategoriController;
use App\Http\Controllers\Koleksi\PenerbitController;
use App\Http\Controllers\Koleksi\PenulisController;
use App\Http\Controllers\Koleksi\RakLokasiController;
use Illuminate\Support\Facades\Route;

/**
 * Rute Modul Koleksi
 *
 * Semua rute dilindungi oleh middleware auth dan permission.
 * Policy digunakan untuk otorisasi per-aksi (view, create, update, delete).
 */
Route::controller(BukuImportController::class)->prefix('koleksi/buku/import')->name('koleksi.buku.import.')->middleware(['auth', 'can:viewAny,App\Models\Buku', 'can:create,App\Models\Buku'])->group(function () {
    Route::get('/', 'create')->name('create');
    Route::get('/rebuild-preview', 'catalogRebuildPreview')->name('rebuild.preview');
    Route::post('/rebuild', 'catalogRebuild')->name('rebuild');
    Route::get('/template', 'template')->name('template');
    Route::post('/preview', 'preview')->name('preview');
    Route::post('/confirm', 'confirm')->name('confirm');
});
Route::post('koleksi/buku/import', [BukuImportController::class, 'preview'])->name('koleksi.buku.import')->middleware(['auth', 'can:viewAny,App\Models\Buku', 'can:create,App\Models\Buku']);

// Buku
Route::controller(BukuController::class)->prefix('koleksi/buku')->name('koleksi.buku.')->middleware(['auth', 'can:viewAny,App\Models\Buku'])->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->name('create')->middleware('can:create,App\Models\Buku');
    Route::post('/', 'store')->name('store')->middleware('can:create,App\Models\Buku');
    Route::get('/{buku}', 'show')->name('show')->middleware('can:view,buku');
    Route::get('/{buku}/edit', 'edit')->name('edit')->middleware('can:update,buku');
    Route::put('/{buku}', 'update')->name('update')->middleware('can:update,buku');
    Route::delete('/{buku}', 'destroy')->name('destroy')->middleware('can:delete,buku');
    Route::get('/{buku}/barcode', 'printBarcode')->name('barcode')->middleware('menu:koleksi.buku.print');
    Route::post('/print-barcode', 'printBarcodes')->name('print_barcode')->middleware('menu:koleksi.buku.print');
    Route::post('/export', 'export')->name('export')->middleware('menu:koleksi.buku.export_pdf,koleksi.buku.export_excel');
    Route::post('/export-assets', 'exportAssets')->name('export.assets')->middleware('menu:koleksi.buku.export_excel');
});

// Eksemplar (stok fisik buku)
Route::controller(EksemplarController::class)->prefix('koleksi/buku/{buku}/eksemplar')->name('koleksi.buku.eksemplar.')->middleware(['auth', 'can:viewAny,App\Models\Eksemplar'])->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store')->middleware('can:create,App\Models\Eksemplar');
    Route::put('/{eksemplar}', 'update')->name('update')->middleware('can:update,eksemplar');
    Route::delete('/{eksemplar}', 'destroy')->name('destroy')->middleware('can:delete,eksemplar');
});

// Inventaris
Route::controller(InventarisController::class)->prefix('koleksi/inventaris')->name('koleksi.inventaris.')->middleware(['auth', 'can:viewAny,App\Models\Inventaris'])->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store')->middleware('can:create,App\Models\Inventaris');
    Route::get('/data', 'data')->name('data')->middleware('menu:koleksi.inventaris.view');
    Route::get('/export', 'export')->name('export')->middleware('menu:koleksi.inventaris.export_pdf,koleksi.inventaris.export_excel');
    Route::get('/{inventaris}', 'show')->name('show')->middleware('can:view,inventaris');
    Route::put('/{inventaris}', 'update')->name('update')->middleware('can:update,inventaris');
    Route::delete('/{inventaris}', 'destroy')->name('destroy')->middleware('can:delete,inventaris');
});

// Kategori
Route::controller(KategoriController::class)->prefix('koleksi/kategori')->name('koleksi.kategori.')->middleware(['auth', 'can:viewAny,App\Models\Kategori'])->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->name('create')->middleware('can:create,App\Models\Kategori');
    Route::post('/', 'store')->name('store')->middleware('can:create,App\Models\Kategori');
    Route::get('/{kategori}/edit', 'edit')->name('edit')->middleware('can:update,kategori');
    Route::put('/{kategori}', 'update')->name('update')->middleware('can:update,kategori');
    Route::delete('/{kategori}', 'destroy')->name('destroy')->middleware('can:delete,kategori');
});

// Penerbit
Route::controller(PenerbitController::class)->prefix('koleksi/penerbit')->name('koleksi.penerbit.')->middleware(['auth', 'can:viewAny,App\Models\Penerbit'])->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->name('create')->middleware('can:create,App\Models\Penerbit');
    Route::post('/', 'store')->name('store')->middleware('can:create,App\Models\Penerbit');
    Route::get('/{penerbit}', 'show')->name('show')->middleware('can:view,penerbit');
    Route::get('/{penerbit}/edit', 'edit')->name('edit')->middleware('can:update,penerbit');
    Route::put('/{penerbit}', 'update')->name('update')->middleware('can:update,penerbit');
    Route::delete('/{penerbit}', 'destroy')->name('destroy')->middleware('can:delete,penerbit');
});

// Penulis
Route::controller(PenulisController::class)->prefix('koleksi/penulis')->name('koleksi.penulis.')->middleware(['auth', 'can:viewAny,App\Models\Penulis'])->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->name('create')->middleware('can:create,App\Models\Penulis');
    Route::post('/', 'store')->name('store')->middleware('can:create,App\Models\Penulis');
    Route::get('/{penulis}', 'show')->name('show')->middleware('can:view,penulis');
    Route::get('/{penulis}/edit', 'edit')->name('edit')->middleware('can:update,penulis');
    Route::put('/{penulis}', 'update')->name('update')->middleware('can:update,penulis');
    Route::delete('/{penulis}', 'destroy')->name('destroy')->middleware('can:delete,penulis');
});

// Rak / Lokasi
Route::controller(RakLokasiController::class)->prefix('koleksi/rak')->name('koleksi.rak.')->middleware(['auth', 'can:viewAny,App\Models\RakLokasi'])->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->name('create')->middleware('can:create,App\Models\RakLokasi');
    Route::post('/', 'store')->name('store')->middleware('can:create,App\Models\RakLokasi');
    Route::get('/{rakLokasi}/edit', 'edit')->name('edit')->middleware('can:update,rakLokasi');
    Route::put('/{rakLokasi}', 'update')->name('update')->middleware('can:update,rakLokasi');
    Route::delete('/{rakLokasi}', 'destroy')->name('destroy')->middleware('can:delete,rakLokasi');
});
