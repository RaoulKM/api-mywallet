<?php

use App\Http\Controllers\Api\V1\Admin\Audit\AuditController;
use Illuminate\Support\Facades\Route;

Route::get('audit', [AuditController::class, 'index'])->name('audit.index');
