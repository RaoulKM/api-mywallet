<?php

use App\Http\Controllers\Api\V1\Admin\Auth\AuthController;
use Illuminate\Support\Facades\Route;

// /api/v1/admin/auth/*: e-mail + password then a code sent by e-mail, password reset
Route::prefix('auth')->name('auth.')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:auth')->name('login');
    Route::post('verify', [AuthController::class, 'verify'])->middleware('throttle:auth')->name('verify');
    Route::post('verify/resend', [AuthController::class, 'resendCode'])->middleware('throttle:otp')->name('verify.resend');
    Route::post('invitation/accept', [AuthController::class, 'acceptInvitation'])->middleware('throttle:auth')->name('invitation.accept');
    Route::post('password/forgot', [AuthController::class, 'forgotPassword'])->middleware('throttle:otp')->name('password.forgot');
    Route::post('password/reset', [AuthController::class, 'resetPassword'])->middleware('throttle:auth')->name('password.reset');

    Route::middleware(['auth:sanctum', 'abilities:admin'])->group(function () {
        Route::get('me', [AuthController::class, 'me'])->name('me');
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::put('password', [AuthController::class, 'changePassword'])->name('password.change');
    });
});
