<?php

use App\Http\Controllers\Api\V1\Savings\SavingsController;
use Illuminate\Support\Facades\Route;

// /api/v1/savings/*: flexible ("libre") and locked ("bloquee") savings
Route::middleware(['auth:sanctum', 'abilities:user'])->name('savings.')->group(function () {
    Route::get('savings', [SavingsController::class, 'index'])->name('index');
    Route::post('savings', [SavingsController::class, 'store'])->name('store');
    Route::get('savings/{savings}', [SavingsController::class, 'show'])->name('show');
    Route::patch('savings/{savings}', [SavingsController::class, 'update'])->name('update');
    Route::delete('savings/{savings}', [SavingsController::class, 'destroy'])->name('destroy');
    Route::post('savings/{savings}/deposits', [SavingsController::class, 'deposit'])->name('deposit');
    Route::post('savings/{savings}/withdrawals', [SavingsController::class, 'withdraw'])->name('withdraw');
    Route::get('savings-transactions/{reference}', [SavingsController::class, 'transaction'])->name('transaction');
});
