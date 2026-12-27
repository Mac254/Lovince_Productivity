<?php

use App\Modules\Clock\Http\Controllers\FocusSessionController;
use App\Modules\Clock\Http\Controllers\FocusTimerController;
use App\Modules\Clock\Http\Controllers\WallpaperController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::get('wallpapers', [WallpaperController::class, 'index'])->middleware('can:clock.view_wallpapers');
    Route::post('wallpapers', [WallpaperController::class, 'store'])->middleware('throttle:20,1,wallpapers')->middleware('can:clock.upload_wallpapers');
    Route::get('wallpapers/{wallpaper}/image', [WallpaperController::class, 'image'])->whereNumber('wallpaper')->middleware('can:clock.view_wallpapers');
    Route::delete('wallpapers/{wallpaper}', [WallpaperController::class, 'destroy'])->whereNumber('wallpaper')->middleware('can:clock.delete_wallpapers');

    Route::get('focus-sessions', [FocusSessionController::class, 'index'])->middleware('can:clock.view_focus_sessions');
    Route::post('focus-sessions', [FocusSessionController::class, 'store'])->middleware('can:clock.record_focus_sessions');
    Route::get('focus-timer', [FocusTimerController::class, 'show'])->middleware('can:clock.sync_timer');
    Route::put('focus-timer', [FocusTimerController::class, 'update'])->middleware('can:clock.sync_timer');

    Route::delete('focus-sessions/{session}', [FocusSessionController::class, 'destroy'])->whereNumber('session')->middleware('can:clock.delete_focus_sessions');
});
