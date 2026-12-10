<?php

use App\Http\Controllers\Api\V1\Admin\Users\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('users')->name('users.')->group(function () {
    Route::get('/', [UserController::class, 'index'])->name('index');
    Route::get('{user}', [UserController::class, 'show'])->name('show');
    Route::post('{user}/suspend', [UserController::class, 'suspend'])->name('suspend')->middleware('admin.role:admin,super_admin');
    Route::post('{user}/reactivate', [UserController::class, 'reactivate'])->name('reactivate')->middleware('admin.role:admin,super_admin');
});
