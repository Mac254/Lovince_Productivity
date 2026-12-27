<?php

use App\Modules\Journal\Http\Controllers\JournalController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::get('journal', [JournalController::class, 'index'])->middleware('can:journal.view');
    Route::get('journal/{date}/context', [JournalController::class, 'context'])->middleware('can:journal.view');
    Route::get('journal/{date}', [JournalController::class, 'show'])->middleware('can:journal.view');
    Route::put('journal/{date}', [JournalController::class, 'update'])->middleware('can:journal.write');
});
