<?php

use App\Http\Controllers\Api\V1\History\HistoryController;
use Illuminate\Support\Facades\Route;

// /api/v1/history: unified history (deposits, withdrawals, transfers sent and received)
Route::middleware(['auth:sanctum', 'abilities:user'])->group(function () {
    Route::get('history', [HistoryController::class, 'index'])->name('history.index');
});
