<?php

use App\Modules\Settings\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::get('settings', [SettingsController::class, 'show'])->middleware('can:settings.view');
    Route::patch('settings', [SettingsController::class, 'update'])->middleware('throttle:60,1,settings')->middleware('can:settings.update');
    Route::delete('settings', [SettingsController::class, 'destroy'])->middleware('can:settings.update');
});
