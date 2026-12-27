<?php

use App\Modules\Suggestions\Http\Controllers\SuggestionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::get('suggestions', [SuggestionController::class, 'index'])->middleware('can:suggestions.view');
    Route::post('suggestions', [SuggestionController::class, 'store'])->middleware('can:suggestions.manage');
    Route::post('suggestions/refresh', [SuggestionController::class, 'refresh'])->middleware('throttle:30,1,suggestions-refresh')->middleware('can:suggestions.manage');
    Route::patch('suggestions/{suggestion}', [SuggestionController::class, 'update'])->whereNumber('suggestion')->middleware('can:suggestions.manage');
    Route::post('suggestions/{suggestion}/accept', [SuggestionController::class, 'accept'])->whereNumber('suggestion')->middleware('can:suggestions.manage')->middleware('can:tasks.create');
    Route::delete('suggestions/{suggestion}', [SuggestionController::class, 'destroy'])->whereNumber('suggestion')->middleware('can:suggestions.manage');
});
