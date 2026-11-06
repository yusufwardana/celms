<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\DemoDataController;
use App\Http\Controllers\LandingContentController;
use App\Http\Controllers\LandingMenuController;
use App\Http\Controllers\LicenseController;
use App\Http\Controllers\MediaManagerController;
use App\Http\Controllers\MenuPermissionController;
use App\Http\Controllers\RestoreController;
use App\Http\Controllers\System\LandingContentPackageController;
use App\Http\Controllers\System\RoleController;
use App\Http\Controllers\System\SystemUpdateController;
use App\Http\Controllers\System\UserController;
use App\Http\Controllers\SystemInfoController;
use App\Http\Controllers\SystemSettingsController;
use App\Http\Controllers\ThemeController;
use Illuminate\Support\Facades\Route;

// Manajemen User & Role
Route::prefix('system')->middleware(['auth'])->group(function () {
    // Pisahkan permission daftar, create, edit, delete, dan manage sesuai matriks RBAC.
    Route::resource('users', UserController::class)
        ->only(['index'])
        ->middleware('permission:sistem.user.view')
        ->names('system.users');
    Route::resource('users', UserController::class)
        ->only(['create'])
        ->middleware('permission:sistem.user.create|sistem.user.manage')
        ->names('system.users');
    Route::resource('users', UserController::class)
        ->only(['edit'])
        ->middleware('permission:sistem.user.edit|sistem.user.manage')
        ->names('system.users');
    Route::resource('users', UserController::class)
        ->only(['store'])
        ->middleware('permission:sistem.user.create|sistem.user.manage')
        ->names('system.users');
    Route::resource('users', UserController::class)
        ->only(['update'])
        ->middleware('permission:sistem.user.edit|sistem.user.manage')
        ->names('system.users');
    Route::resource('users', UserController::class)
        ->only(['destroy'])
        ->middleware('permission:sistem.user.delete|sistem.user.manage')
        ->names('system.users');
    Route::post('users/{id}/reset-password', [UserController::class, 'resetPassword'])
        ->middleware('permission:sistem.user.manage')
        ->name('system.users.reset-password');

    // Pisahkan permission daftar, create, edit, dan delete sesuai matriks RBAC.
    Route::resource('roles', RoleController::class)
        ->only(['index'])
        ->middleware('permission:sistem.role.view')
        ->names('system.roles');
    Route::resource('roles', RoleController::class)
        ->only(['create'])
        ->middleware('permission:sistem.role.create|sistem.role.manage')
        ->names('system.roles');
    Route::resource('roles', RoleController::class)
        ->only(['edit'])
        ->middleware('permission:sistem.role.edit|sistem.role.manage')
        ->names('system.roles');
    Route::resource('roles', RoleController::class)
        ->only(['store'])
        ->middleware('permission:sistem.role.create|sistem.role.manage')
        ->names('system.roles');
    Route::resource('roles', RoleController::class)
        ->only(['update'])
        ->middleware('permission:sistem.role.edit|sistem.role.manage')
        ->names('system.roles');
    Route::resource('roles', RoleController::class)
        ->only(['destroy'])
        ->middleware('permission:sistem.role.delete|sistem.role.manage')
        ->names('system.roles');
});

// Theme Manager
Route::prefix('system/theme')->middleware(['auth', 'permission:sistem.theme.view'])->group(function () {
    Route::get('/', [ThemeController::class, 'index'])->name('system.theme.index');
    Route::post('/update', [ThemeController::class, 'update'])->middleware('permission:sistem.theme.edit')->name('system.theme.update');
    Route::post('/preview', [ThemeController::class, 'preview'])->middleware('permission:sistem.theme.edit')->name('system.theme.preview');
    Route::post('/preset', [ThemeController::class, 'applyPreset'])->middleware('permission:sistem.theme.edit')->name('system.theme.apply-preset');
    Route::post('/reset', [ThemeController::class, 'reset'])->middleware('permission:sistem.theme.edit')->name('system.theme.reset');
    Route::get('/export', [ThemeController::class, 'export'])->name('system.theme.export');
    Route::post('/import', [ThemeController::class, 'import'])->middleware('permission:sistem.theme.edit')->name('system.theme.import');
});

// Menu Permission (RBAC)
Route::prefix('system')->middleware(['auth', 'can:manage,App\Models\Menu'])->group(function () {
    Route::get('/permissions', [MenuPermissionController::class, 'index'])->name('system.permissions.index');
    Route::get('/permissions/role/{role}', [MenuPermissionController::class, 'role'])
        ->name('system.permissions.role');
    Route::post('/permissions/role/{role}', [MenuPermissionController::class, 'update'])->name('system.permissions.update');
    Route::post('/permissions/role/{role}/copy', [MenuPermissionController::class, 'copy'])->name('system.permissions.copy');
    Route::post('/permissions/role/{role}/reset', [MenuPermissionController::class, 'reset'])->name('system.permissions.reset');
    Route::post('/permissions/rebuild', [MenuPermissionController::class, 'rebuild'])->name('system.permissions.rebuild');
    Route::post('/permissions/clear-cache', [MenuPermissionController::class, 'clearCache'])->name('system.permissions.clear-cache');
    Route::get('/permissions/audit', [MenuPermissionController::class, 'audit'])->name('system.permissions.audit');
});

// System Update Manager
Route::middleware(['auth', 'permission:sistem.update.view'])->prefix('system/landing-package')->name('system.landing-package.')->group(function () {
    Route::get('/', [LandingContentPackageController::class, 'index'])->name('index');
    Route::post('/preview', [LandingContentPackageController::class, 'preview'])->middleware('permission:sistem.update.upload')->name('preview');
    Route::post('/apply', [LandingContentPackageController::class, 'apply'])->middleware('permission:sistem.update.upload')->name('apply');
});

Route::prefix('system')->middleware(['auth', 'permission:sistem.update.view'])->group(function () {
    Route::get('/updates', [SystemUpdateController::class, 'index'])->name('system.update');
    Route::get('/updates/upload', [SystemUpdateController::class, 'upload'])->middleware('permission:sistem.update.upload')->name('system.update.upload');
    Route::post('/updates/upload', [SystemUpdateController::class, 'uploadPost'])
        ->middleware('permission:sistem.update.upload')
        ->name('system.update.upload.post');
    Route::get('/updates/preview', [SystemUpdateController::class, 'preview'])->middleware('permission:sistem.update.upload')->name('system.update.preview');
    Route::post('/updates/install', [SystemUpdateController::class, 'install'])
        ->middleware('permission:sistem.update.upload')
        ->name('system.update.install');
    Route::get('/updates/history', [SystemUpdateController::class, 'history'])->name('system.update.history');
    Route::get('/updates/{update}', [SystemUpdateController::class, 'show'])->name('system.update.show');
});

// System Settings
Route::middleware(['auth', 'permission:sistem.setting.view'])->prefix('system')->name('system.settings.')->group(function () {
    Route::get('/settings', [SystemSettingsController::class, 'index'])->name('index');
    Route::post('/settings', [SystemSettingsController::class, 'update'])
        ->middleware('permission:sistem.setting.edit')
        ->name('update');
    Route::post('/settings/test-smtp', [SystemSettingsController::class, 'testSmtp'])
        ->middleware('permission:sistem.setting.edit')
        ->name('test-smtp');
    Route::post('/settings/test-whatsapp', [SystemSettingsController::class, 'testWhatsapp'])
        ->middleware('permission:sistem.setting.edit')
        ->name('test-whatsapp');
});

// Landing Content Manager
Route::middleware(['auth', 'permission:sistem.contents.view'])->prefix('system')->name('system.contents.')->group(function () {
    Route::get('/contents/{type}/create', [LandingContentController::class, 'create'])
        ->middleware('permission:sistem.contents.create')
        ->name('create');
    Route::get('/contents/item/{content}/edit', [LandingContentController::class, 'edit'])
        ->middleware('permission:sistem.contents.edit')
        ->name('edit');
    Route::put('/contents/item/{content}', [LandingContentController::class, 'update'])
        ->middleware('permission:sistem.contents.edit')
        ->name('update');
    Route::delete('/contents/item/{content}', [LandingContentController::class, 'destroy'])
        ->middleware('permission:sistem.contents.delete')
        ->name('destroy');
    Route::post('/contents/upload-image', [LandingContentController::class, 'uploadImage'])
        ->middleware('role:super_admin|kepala_perpustakaan')
        ->name('upload-image');
    Route::post('/contents', [LandingContentController::class, 'store'])
        ->middleware('permission:sistem.contents.create')
        ->name('store');
    Route::get('/contents/{type?}', [LandingContentController::class, 'index'])->name('index');
});

// Menu Manager
Route::middleware(['auth', 'permission:sistem.menus.view'])->prefix('system')->name('system.menus.')->group(function () {
    Route::get('/menus', [LandingMenuController::class, 'index'])->name('index');
    Route::post('/menus', [LandingMenuController::class, 'store'])
        ->middleware('permission:sistem.menus.create')
        ->name('store');
    Route::put('/menus/{menu}', [LandingMenuController::class, 'update'])
        ->middleware('permission:sistem.menus.edit')
        ->name('update');
    Route::delete('/menus/{menu}', [LandingMenuController::class, 'destroy'])
        ->middleware('permission:sistem.menus.delete')
        ->name('destroy');
});

// Media Manager
Route::middleware(['auth', 'permission:sistem.media.view'])->prefix('system')->name('system.media.')->group(function () {
    Route::get('/media', [MediaManagerController::class, 'index'])->name('index');
    Route::post('/media', [MediaManagerController::class, 'store'])
        ->middleware('permission:sistem.media.create')
        ->name('store');
    Route::delete('/media/{media}', [MediaManagerController::class, 'destroy'])
        ->middleware('permission:sistem.media.delete')
        ->name('destroy');
});

// Backup Manager
Route::middleware(['auth', 'permission:sistem.backup.view'])->prefix('system')->name('system.backup.')->group(function () {
    Route::get('/backup', [BackupController::class, 'index'])->name('index');
    Route::post('/backup', [BackupController::class, 'process'])
        ->middleware('permission:sistem.backup.create')
        ->name('process');
    Route::get('/backup/{id}/download', [BackupController::class, 'download'])
        ->middleware('permission:sistem.backup.download')
        ->name('download');
    Route::delete('/backup/{id}', [BackupController::class, 'destroy'])
        ->middleware('permission:sistem.backup.create')
        ->name('destroy');
});

// Database Restore
Route::middleware(['auth', 'permission:sistem.restore.view'])->prefix('system')->name('system.restore.')->group(function () {
    Route::get('/restore', [RestoreController::class, 'index'])->name('index');
    Route::post('/restore/{id}', [RestoreController::class, 'restore'])
        ->middleware('permission:sistem.restore.restore')
        ->name('process');
});

// License Manager
Route::middleware(['auth', 'permission:sistem.license.view'])->prefix('system')->name('system.license.')->group(function () {
    Route::get('/license', [LicenseController::class, 'index'])->name('index');
    Route::post('/license/activate', [LicenseController::class, 'activate'])
        ->middleware('permission:sistem.license.activate')
        ->name('activate');
});

// System Info
Route::middleware(['auth', 'permission:sistem.info.view'])->prefix('system')->name('system.info.')->group(function () {
    Route::get('/info', [SystemInfoController::class, 'index'])->name('index');
});

// Activity Log
Route::middleware(['auth', 'permission:sistem.activity_log.view'])->prefix('system')->name('system.activity-log.')->group(function () {
    Route::get('/activity-log', [ActivityLogController::class, 'index'])->name('index');
});

// Demo Data — file ditempatkan terakhir agar tidak menabrak route lain
Route::middleware(['auth', 'permission:sistem.demo.view'])->prefix('system/demo')->name('system.demo.')->group(function () {
    Route::get('/', [DemoDataController::class, 'index'])->name('index');
    Route::post('/validate', [DemoDataController::class, 'validatePackage'])
        ->middleware('permission:sistem.demo.import')
        ->name('validate');
    Route::post('/import', [DemoDataController::class, 'import'])
        ->middleware('permission:sistem.demo.import')
        ->name('import');
    Route::get('/download-template', [DemoDataController::class, 'downloadTemplate'])->name('download-template');
});
