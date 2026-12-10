<?php

use App\Http\Controllers\Api\V1\MoMo\MoMoCallbackController;
use Illuminate\Support\Facades\Route;

// /api/v1/momo/callback/{referenceId}: public MTN MoMo callback (status re-checked with MoMo)
Route::match(['put', 'post'], 'momo/callback/{referenceId}', MoMoCallbackController::class)
    ->whereUuid('referenceId')->middleware('throttle:120,1')->name('momo.callback');
