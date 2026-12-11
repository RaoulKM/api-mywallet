<?php

use App\Http\Controllers\Api\V1\Admin\Savings\SavingsController;
use Illuminate\Support\Facades\Route;

Route::name('savings.')->group(function () {
    Route::get('savings', [SavingsController::class, 'index'])->name('index');
    Route::get('savings/{savings:id}', [SavingsController::class, 'show'])->name('show');
    Route::get('deposits', [SavingsController::class, 'deposits'])->name('deposits');
    Route::get('withdrawals', [SavingsController::class, 'withdrawals'])->name('withdrawals');
    Route::get('savings-transactions/{reference}', [SavingsController::class, 'transaction'])->name('transactions.show');
});
