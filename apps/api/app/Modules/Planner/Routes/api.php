<?php

use App\Modules\Planner\Http\Controllers\HabitController;
use App\Modules\Planner\Http\Controllers\ScheduleController;
use App\Modules\Planner\Http\Controllers\TimeBlockController;
use App\Modules\Planner\Http\Controllers\TimeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::get('time', TimeController::class)->middleware('can:planner.view_time_blocks');
    Route::get('habits', HabitController::class)->middleware('can:planner.view_time_blocks');
    Route::get('time-blocks', [TimeBlockController::class, 'index'])->middleware('can:planner.view_time_blocks');
    Route::post('time-blocks', [TimeBlockController::class, 'store'])->middleware('can:planner.manage_time_blocks');
    Route::patch('time-blocks/{block}', [TimeBlockController::class, 'update'])->whereNumber('block')->middleware('can:planner.manage_time_blocks');
    Route::delete('time-blocks/{block}', [TimeBlockController::class, 'destroy'])->whereNumber('block')->middleware('can:planner.manage_time_blocks');

    Route::get('schedules', [ScheduleController::class, 'index'])->middleware('can:planner.view_schedules');
    Route::post('schedules', [ScheduleController::class, 'store'])->middleware('can:planner.manage_schedules');
    Route::get('schedules/{schedule}', [ScheduleController::class, 'show'])->whereNumber('schedule')->middleware('can:planner.view_schedules');
    Route::patch('schedules/{schedule}', [ScheduleController::class, 'update'])->whereNumber('schedule')->middleware('can:planner.manage_schedules');
    Route::delete('schedules/{schedule}', [ScheduleController::class, 'destroy'])->whereNumber('schedule')->middleware('can:planner.manage_schedules');
    Route::post('schedules/{schedule}/apply', [ScheduleController::class, 'apply'])->whereNumber('schedule')->middleware('throttle:30,1,schedule-apply')->middleware('can:planner.manage_time_blocks');
});
