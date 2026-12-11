<?php

use App\Http\Controllers\Api\V1\Auth\AuthController;
use Illuminate\Support\Facades\Route;

// /api/v1/auth/*: sign-up (OTP), login (phone + PIN), forgot PIN, logout
Route::prefix('auth')->name('auth.')->group(function () {
    Route::post('otp/request', [AuthController::class, 'requestOtp'])->middleware('throttle:otp')->name('otp.request');
    Route::post('otp/verify', [AuthController::class, 'verifyOtp'])->middleware('throttle:auth')->name('otp.verify');
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:auth')->name('register');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:auth')->name('login');
    Route::post('biometric/login', [\App\Http\Controllers\Api\V1\Auth\BiometricController::class, 'login'])->middleware('throttle:auth')->name('biometric.login');
    Route::post('pin/reset', [AuthController::class, 'resetPin'])->middleware('throttle:auth')->name('pin.reset');

    Route::post('logout', [AuthController::class, 'logout'])->middleware(['auth:sanctum', 'abilities:user'])->name('logout');
});
