<?php

use App\Modules\Chat\Http\Controllers\ChatItemController;
use App\Modules\Chat\Http\Controllers\ChatMessageController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'throttle:api'])->prefix('chat')->group(function () {
    Route::get('messages', [ChatMessageController::class, 'index'])->middleware('can:chat.view');
    Route::post('messages', [ChatMessageController::class, 'store'])->middleware('can:chat.create');
    Route::post('items/{item}/confirm', [ChatItemController::class, 'confirm'])->middleware('can:chat.update');
    Route::post('items/{item}/keep', [ChatItemController::class, 'keep'])->middleware('can:chat.update');
    Route::post('items/{item}/journal', [ChatItemController::class, 'journal'])->middleware('can:chat.update');
    Route::post('items/{item}/transaction', [ChatItemController::class, 'transaction'])->middleware('can:chat.update');
    Route::post('items/{item}/type', [ChatItemController::class, 'type'])->middleware('can:chat.update');
    Route::post('items/{item}/time', [ChatItemController::class, 'time'])->middleware('can:chat.update');
    Route::post('items/{item}/undo', [ChatItemController::class, 'undo'])->middleware('can:chat.update');
});
