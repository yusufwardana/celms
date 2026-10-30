<?php

use App\Http\Controllers\OpacController;
use Illuminate\Support\Facades\Route;

Route::prefix('opac')->name('opac.')->group(function () {
    Route::get('/', [OpacController::class, 'index'])->name('index');
    Route::get('/buku/{buku}', [OpacController::class, 'show'])->name('show');

    Route::middleware('auth')->group(function () {
        Route::post('/buku/{buku}/reservasi', [OpacController::class, 'reserve'])
            ->name('reserve')
            ->middleware(['permission:permohonan.katalog.create', 'throttle:10,1']);
        Route::delete('/reservasi/{reservasi}', [OpacController::class, 'cancel'])
            ->name('cancel')
            ->middleware('permission:permohonan.katalog.create');
    });
});
