<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\SubscribeController;
use App\Http\Middleware\AdminOnly;
use Illuminate\Support\Facades\Route;

Route::get('/', [SubscribeController::class, 'create'])->name('subscribe');
Route::post('/', [SubscribeController::class, 'store'])->middleware('throttle:30,10,subscribe');

Route::get('/s/{subscription}', [SubscribeController::class, 'show'])->name('subscription.show');
Route::post('/s/{subscription}', [SubscribeController::class, 'verify'])->middleware('throttle:30,10,verify');
Route::get('/s/{subscription}/status', [SubscribeController::class, 'status'])->name('subscription.status');

Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('login', [AdminController::class, 'login'])->name('login');
    Route::post('login', [AdminController::class, 'authenticate'])->middleware('throttle:5,1,admin');

    Route::middleware(AdminOnly::class)->group(function () {
        Route::get('/', [AdminController::class, 'index'])->name('index');
        Route::get('export', [AdminController::class, 'export'])->name('export');
        Route::post('logout', [AdminController::class, 'logout'])->name('logout');
        Route::post('subscriptions/{subscription}/cancel', [AdminController::class, 'cancel'])->name('cancel');
    });
});
