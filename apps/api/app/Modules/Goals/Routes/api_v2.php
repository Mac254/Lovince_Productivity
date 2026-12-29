<?php

use App\Modules\Goals\Http\Controllers\V2\GoalController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'throttle:api', 'module:goals'])->group(function () {
    Route::get('goals', [GoalController::class, 'index']);
    Route::get('goals/progress', [GoalController::class, 'progress']);
});
