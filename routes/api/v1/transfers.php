<?php

use App\Http\Controllers\Api\V1\Transfers\TransferController;
use Illuminate\Support\Facades\Route;

// /api/v1/transfers/*: automatic user-to-user transfers
Route::middleware(['auth:sanctum', 'abilities:user'])->name('transfers.')->group(function () {
    Route::post('transfers/preview', [TransferController::class, 'preview'])->name('preview');
    Route::post('transfers', [TransferController::class, 'store'])->name('store');
    Route::get('transfers/{transfer}', [TransferController::class, 'show'])->name('show');
});
