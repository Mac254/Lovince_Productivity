<?php

use App\Modules\Roadmap\Http\Controllers\RoadmapItemController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'throttle:api', 'module:roadmap'])->group(function () {
    Route::post('roadmap-items/reorder', [RoadmapItemController::class, 'reorder'])->withoutMiddleware('module:roadmap')->middleware('can:roadmap.update');
    Route::apiResource('roadmap-items', RoadmapItemController::class)->parameters(['roadmap-items' => 'item']);
});
