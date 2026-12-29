<?php

use App\Modules\Settings\Http\Controllers\V2\LiveController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::get('live', LiveController::class);
});
