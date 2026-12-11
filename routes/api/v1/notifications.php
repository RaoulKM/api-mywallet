<?php

use App\Http\Controllers\Api\V1\Notifications\NotificationController;
use Illuminate\Support\Facades\Route;

// /api/v1/notifications/*: in-app notifications (list, unread count, mark as read)
Route::middleware(['auth:sanctum', 'abilities:user'])->prefix('notifications')->name('notifications.')->group(function () {
    Route::get('/', [NotificationController::class, 'index'])->name('index');
    Route::get('unread-count', [NotificationController::class, 'unreadCount'])->name('unread');
    Route::post('read-all', [NotificationController::class, 'markAllRead'])->name('read-all');
    Route::post('{id}/read', [NotificationController::class, 'markRead'])->whereNumber('id')->name('read');
    Route::delete('{id}', [NotificationController::class, 'destroy'])->whereNumber('id')->name('destroy');
});
