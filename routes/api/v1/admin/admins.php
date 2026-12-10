<?php

use App\Http\Controllers\Api\V1\Admin\Admins\AdminController;
use Illuminate\Support\Facades\Route;

Route::prefix('admins')->name('admins.')->group(function () {
    Route::get('/', [AdminController::class, 'index'])->name('index');
    Route::post('invite', [AdminController::class, 'invite'])->name('invite');
    Route::post('{admin}/disable', [AdminController::class, 'disable'])->name('disable');
    Route::post('{admin}/send-password-reset', [AdminController::class, 'sendPasswordReset'])->name('send-password-reset');
});
