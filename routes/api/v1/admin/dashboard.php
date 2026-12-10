<?php

use App\Http\Controllers\Api\V1\Admin\Dashboard\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('overview', [DashboardController::class, 'overview'])->name('overview');
