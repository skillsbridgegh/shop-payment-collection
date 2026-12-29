<?php

use App\Http\Controllers\HubtelCallbackController;
use Illuminate\Support\Facades\Route;

Route::post('hubtel/callback/{token}', HubtelCallbackController::class)->name('hubtel.callback');
