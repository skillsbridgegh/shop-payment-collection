<?php

use App\Http\Controllers\SubscribeController;
use Illuminate\Support\Facades\Route;

Route::get('/', [SubscribeController::class, 'create'])->name('subscribe');
Route::post('/', [SubscribeController::class, 'store'])->middleware('throttle:30,10,subscribe');

Route::get('/s/{subscription}', [SubscribeController::class, 'show'])->name('subscription.show');
Route::post('/s/{subscription}', [SubscribeController::class, 'verify'])->middleware('throttle:30,10,verify');
Route::get('/s/{subscription}/status', [SubscribeController::class, 'status'])->name('subscription.status');
