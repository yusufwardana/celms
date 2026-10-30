<?php

use App\Http\Controllers\GLSController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->prefix('gls')->name('gls.')->group(function () {

    Route::get('/', [GLSController::class, 'dashboard'])->name('dashboard')
        ->middleware('menu:literasi.view');

    // Manajemen Program
    Route::get('/program', [GLSController::class, 'programIndex'])->name('program.index')
        ->middleware('menu:literasi.view');
    Route::get('/programs', [GLSController::class, 'memberProgramIndex'])->name('program.member.index')
        ->middleware('menu:literasi.view');
    Route::post('/program/{id}/register', [GLSController::class, 'registerForProgram'])->name('program.register')
        ->middleware('menu:literasi.view');
    Route::get('/registrations', [GLSController::class, 'registrations'])->name('program.registrations')
        ->middleware('menu:literasi.approve');
    Route::patch('/registrations/{id}', [GLSController::class, 'updateRegistrationStatus'])->name('program.registration.status')
        ->middleware('menu:literasi.approve');
    Route::get('/program/create', [GLSController::class, 'programCreate'])->name('program.create')
        ->middleware('menu:literasi.create');
    Route::post('/program', [GLSController::class, 'programStore'])->name('program.store')
        ->middleware('menu:literasi.create');
    Route::get('/program/{id}', [GLSController::class, 'programShow'])->name('program.show')
        ->middleware('menu:literasi.view');
    Route::get('/program/{id}/edit', [GLSController::class, 'programEdit'])->name('program.edit')
        ->middleware('menu:literasi.edit');
    Route::put('/program/{id}', [GLSController::class, 'programUpdate'])->name('program.update')
        ->middleware('menu:literasi.edit');

    // Dokumentasi
    Route::post('/program/{id}/dokumentasi', [GLSController::class, 'uploadDokumentasi'])->name('program.dokumentasi')
        ->middleware('menu:literasi.upload');

    Route::post('/program/{id}/peserta', [GLSController::class, 'storePeserta'])->name('program.peserta.store')
        ->middleware('menu:literasi.peserta');
    Route::delete('/peserta/{id}', [GLSController::class, 'destroyPeserta'])->name('peserta.destroy')
        ->middleware('menu:literasi.peserta');

    // Jurnal & Verifikasi
    Route::get('/jurnal', [GLSController::class, 'jurnalIndex'])->name('jurnal.index')
        ->middleware('menu:literasi.approve');
    Route::post('/jurnal/verify', [GLSController::class, 'verifikasiJurnal'])->name('jurnal.verify')
        ->middleware('menu:literasi.approve');
    Route::get('/jurnal/create', [GLSController::class, 'jurnalCreate'])->name('jurnal.create')
        ->middleware('menu:literasi.jurnal');
    Route::post('/jurnal', [GLSController::class, 'jurnalStore'])->name('jurnal.store')
        ->middleware('menu:literasi.jurnal');

    // Ekspor
    Route::get('/export', [GLSController::class, 'exportExcel'])->name('export')
        ->middleware('menu:literasi.export_excel');

});
