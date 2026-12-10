<?php

use App\Http\Controllers\Api\V1\Documents\DocumentController;
use Illuminate\Support\Facades\Route;

// /api/v1/receipts, /api/v1/statements: downloadable PDF / CSV
Route::middleware(['auth:sanctum', 'abilities:user'])->name('documents.')->group(function () {
    Route::get('receipts/{reference}', [DocumentController::class, 'receipt'])->name('receipt');
    Route::get('statements', [DocumentController::class, 'statement'])->name('statement');
});
