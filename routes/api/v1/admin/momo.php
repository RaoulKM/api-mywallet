<?php

use App\Http\Controllers\Api\V1\Admin\MoMo\MoMoLogController;
use Illuminate\Support\Facades\Route;

Route::prefix('momo')->name('momo.')->group(function () {
    Route::get('logs', [MoMoLogController::class, 'index'])->name('logs');
    Route::get('operations/{operation}', [MoMoLogController::class, 'show'])->name('operations.show');
    Route::post('operations/{operation}/refresh', [MoMoLogController::class, 'refresh'])->name('operations.refresh');
});
