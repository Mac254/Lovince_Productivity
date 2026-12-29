<?php

use App\Modules\Dashboard\Http\Controllers\V2\LayoutController;
use App\Modules\Dashboard\Http\Controllers\V2\WidgetController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'throttle:api', 'can:dashboard.view'])->prefix('dashboard')->group(function () {
    Route::get('layout', [LayoutController::class, 'show']);
    Route::put('layout', [LayoutController::class, 'update']);
    Route::delete('layout', [LayoutController::class, 'destroy']);
    Route::get('widgets/{widget}', WidgetController::class)->where('widget', '[a-z]+');
});
