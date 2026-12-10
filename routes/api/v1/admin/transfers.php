<?php

use App\Http\Controllers\Api\V1\Admin\Transfers\TransferController;
use Illuminate\Support\Facades\Route;

Route::prefix('transfers')->name('transfers.')->group(function () {
    Route::get('/', [TransferController::class, 'index'])->name('index');
    Route::get('{reference}', [TransferController::class, 'show'])->name('show');
    Route::post('{reference}/retry', [TransferController::class, 'retry'])->name('retry')->middleware('admin.role:admin,super_admin');
    Route::post('{reference}/refund', [TransferController::class, 'refund'])->name('refund')->middleware('admin.role:admin,super_admin');
});
