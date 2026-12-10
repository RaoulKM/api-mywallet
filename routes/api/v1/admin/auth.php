<?php

use App\Http\Controllers\Api\V1\Admin\Auth\AuthController;
use Illuminate\Support\Facades\Route;

// /api/v1/admin/auth/*: email + password, then TOTP code (2FA)
Route::prefix('auth')->name('auth.')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:auth')->name('login');
    Route::post('two-factor', [AuthController::class, 'twoFactor'])->middleware('throttle:auth')->name('two-factor');
    Route::post('invitation/accept', [AuthController::class, 'acceptInvitation'])->middleware('throttle:auth')->name('invitation.accept');

    Route::middleware(['auth:sanctum', 'abilities:admin'])->group(function () {
        Route::get('me', [AuthController::class, 'me'])->name('me');
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
    });
});
