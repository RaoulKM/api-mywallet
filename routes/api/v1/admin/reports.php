<?php

use App\Http\Controllers\Api\V1\Admin\Reports\ReportController;
use Illuminate\Support\Facades\Route;

Route::get('reports/monthly', [ReportController::class, 'monthly'])->name('reports.monthly');
Route::get('exports/{type}', [ReportController::class, 'export'])->name('exports');
