<?php

use App\Modules\Users\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::patch('profile', [ProfileController::class, 'update'])->middleware('can:users.update_profile');
    Route::get('profile/notes', [ProfileController::class, 'notes']);
    Route::put('profile/notes', [ProfileController::class, 'saveNotes']);
    Route::put('profile/password', [ProfileController::class, 'password'])->middleware('throttle:6,1,password');
    Route::get('profile/avatar', [ProfileController::class, 'showAvatar']);
    Route::post('profile/avatar', [ProfileController::class, 'storeAvatar'])->middleware('throttle:10,1,avatar')->middleware('can:users.manage_avatar');
    Route::delete('profile/avatar', [ProfileController::class, 'destroyAvatar'])->middleware('can:users.manage_avatar');
});
