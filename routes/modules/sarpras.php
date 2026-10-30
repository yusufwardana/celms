<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->prefix('sarpras')->name('sarpras.')->group(function () {
    Route::get('/', function () {
        return redirect()->route('koleksi.inventaris.index');
    })->name('index')
        ->middleware('menu:sarpras.view');
});
