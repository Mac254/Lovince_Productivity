<?php

use App\Modules\Tracker\Http\Controllers\TrackedTimeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'throttle:api', 'can:tracker.view'])->group(function () {
    Route::get('tracked-time', TrackedTimeController::class);
});
