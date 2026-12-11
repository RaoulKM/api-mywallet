<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API routes: one file per module
|--------------------------------------------------------------------------
| routes/api/v1/*.php        mobile app (auth, profile, savings, transfers…)
| routes/api/v1/admin/*.php  back-office (protected by the "admin" ability, except auth)
*/

Route::prefix('v1')->name('v1.')->group(function () {
    foreach (['auth', 'profile', 'savings', 'transfers', 'history', 'documents', 'momo', 'notifications'] as $module) {
        require __DIR__."/api/v1/{$module}.php";
    }

    Route::prefix('admin')->name('admin.')->group(function () {
        require __DIR__.'/api/v1/admin/auth.php';

        Route::middleware(['auth:sanctum', 'abilities:admin'])->group(function () {
            foreach (['dashboard', 'users', 'savings', 'transfers', 'refunds', 'momo', 'audit', 'settings', 'admins', 'reports'] as $module) {
                require __DIR__."/api/v1/admin/{$module}.php";
            }
        });
    });
});
