<?php

use App\Http\Controllers\Api\V1\Admin\Refunds\RefundController;
use Illuminate\Support\Facades\Route;

Route::prefix('refunds')->name('refunds.')->group(function () {
    Route::get('/', [RefundController::class, 'index'])->name('index');
    Route::post('{reference}/retry', [RefundController::class, 'retry'])->name('retry')->middleware('admin.role:admin,super_admin');
});
