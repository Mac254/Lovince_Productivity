<?php

use App\Modules\Tasks\Http\Controllers\ChecklistController;
use App\Modules\Tasks\Http\Controllers\TaskController;
use App\Modules\Tasks\Http\Controllers\TaskCoverController;
use App\Modules\Tasks\Http\Controllers\TaskNoteController;
use App\Modules\Tasks\Http\Controllers\TaskTypeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::get('task-types', [TaskTypeController::class, 'index'])->name('task-types.index')->middleware('can:tasks.view');
    Route::apiResource('task-types', TaskTypeController::class)->except(['index', 'show'])->middleware('can:tasks.manage_types');
    Route::post('tasks/move-to-today', [TaskController::class, 'moveToToday'])->middleware('can:tasks.update');
    Route::apiResource('tasks', TaskController::class)->middleware('module:tasks');
    Route::get('tasks/{task}/cover', [TaskCoverController::class, 'show'])->whereNumber('task')->middleware('can:tasks.view');
    Route::post('tasks/{task}/cover', [TaskCoverController::class, 'store'])->whereNumber('task')->middleware('throttle:20,1,task-cover')->middleware('can:tasks.update');
    Route::delete('tasks/{task}/cover', [TaskCoverController::class, 'destroy'])->whereNumber('task')->middleware('can:tasks.update');
    Route::get('tasks/{task}/notes', [TaskNoteController::class, 'index'])->whereNumber('task')->middleware('can:tasks.view');
    Route::post('tasks/{task}/notes', [TaskNoteController::class, 'store'])->whereNumber('task')->middleware('throttle:60,1,task-notes')->middleware('can:tasks.log_work');
    Route::patch('task-notes/{note}', [TaskNoteController::class, 'update'])->whereNumber('note')->middleware('can:tasks.log_work');
    Route::delete('task-notes/{note}', [TaskNoteController::class, 'destroy'])->whereNumber('note')->middleware('can:tasks.log_work');
    Route::get('tasks/{task}/checklist', [ChecklistController::class, 'index'])->whereNumber('task')->middleware('can:tasks.view');
    Route::post('tasks/{task}/checklist', [ChecklistController::class, 'store'])->whereNumber('task')->middleware('can:tasks.update');
    Route::put('tasks/{task}/checklist/order', [ChecklistController::class, 'reorder'])->whereNumber('task')->middleware('can:tasks.update');
    Route::patch('checklist-items/{item}', [ChecklistController::class, 'update'])->whereNumber('item')->middleware('can:tasks.update');
    Route::delete('checklist-items/{item}', [ChecklistController::class, 'destroy'])->whereNumber('item')->middleware('can:tasks.update');
});
