<?php

use App\Modules\Auth\Http\Controllers\AuthController;
use App\Modules\Auth\Http\Controllers\RegisterController;
use Illuminate\Support\Facades\Route;

Route::get('auth/registration', [RegisterController::class, 'show'])->middleware(['humans', 'throttle:60,1,registration']);
Route::post('auth/register', [RegisterController::class, 'store'])->middleware(['humans', 'throttle:register']);
Route::post('auth/login', [AuthController::class, 'login'])->middleware(['humans', 'throttle:login']);

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::get('auth/me', [AuthController::class, 'me']);
});
