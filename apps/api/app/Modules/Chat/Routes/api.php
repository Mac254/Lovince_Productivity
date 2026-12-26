<?php

use App\Modules\Chat\Http\Controllers\ChatItemController;
use App\Modules\Chat\Http\Controllers\ChatMessageController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'throttle:api'])->prefix('chat')->group(function () {
    Route::get('messages', [ChatMessageController::class, 'index']);
    Route::post('messages', [ChatMessageController::class, 'store']);
    Route::post('items/{item}/confirm', [ChatItemController::class, 'confirm']);
    Route::post('items/{item}/journal', [ChatItemController::class, 'journal']);
    Route::post('items/{item}/transaction', [ChatItemController::class, 'transaction']);
    Route::post('items/{item}/type', [ChatItemController::class, 'type']);
    Route::post('items/{item}/time', [ChatItemController::class, 'time']);
    Route::post('items/{item}/undo', [ChatItemController::class, 'undo']);
});
