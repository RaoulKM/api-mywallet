<?php

use App\Http\Controllers\Api\V1\Profile\ProfileController;
use Illuminate\Support\Facades\Route;

// /api/v1/home, /api/v1/me/*
Route::middleware(['auth:sanctum', 'abilities:user'])->name('profile.')->group(function () {
    Route::get('home', [ProfileController::class, 'home'])->name('home');
    Route::get('me', [ProfileController::class, 'show'])->name('show');
    Route::patch('me', [ProfileController::class, 'update'])->name('update');
    Route::post('me/avatar', [ProfileController::class, 'avatar'])->name('avatar');
    Route::put('me/pin', [ProfileController::class, 'changePin'])->name('pin');
    Route::post('me/pin/verify', [ProfileController::class, 'verifyPin'])->middleware('throttle:auth')->name('pin.verify');
    Route::get('me/biometric', [\App\Http\Controllers\Api\V1\Auth\BiometricController::class, 'index'])->name('biometric.index');
    Route::post('me/biometric', [\App\Http\Controllers\Api\V1\Auth\BiometricController::class, 'enable'])->middleware('throttle:auth')->name('biometric.enable');
    Route::delete('me/biometric/{deviceId}', [\App\Http\Controllers\Api\V1\Auth\BiometricController::class, 'disable'])->name('biometric.disable');
    Route::get('me/sessions', [ProfileController::class, 'sessions'])->name('sessions');
    Route::delete('me/sessions/{id}', [ProfileController::class, 'revokeSession'])->name('sessions.revoke');
});
