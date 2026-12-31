<?php

use App\Modules\Access\Http\Controllers\ActivityController;
use App\Modules\Access\Http\Controllers\RegistrationController;
use App\Modules\Access\Http\Controllers\RoleController;
use App\Modules\Access\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'throttle:api'])->prefix('admin')->group(function () {
    Route::get('users', [UserController::class, 'index'])->middleware('can:access.view_users');
    Route::post('users', [UserController::class, 'store'])->middleware('can:access.create_users');
    Route::get('users/{user}', [UserController::class, 'show'])->whereNumber('user')->middleware('can:access.view_users');
    Route::patch('users/{user}', [UserController::class, 'update'])->whereNumber('user')->middleware('can:access.update_users');
    Route::put('users/{user}/status', [UserController::class, 'status'])->whereNumber('user')->middleware('can:access.suspend_users');
    Route::post('users/{user}/password', [UserController::class, 'password'])->whereNumber('user')->middleware('can:access.reset_passwords');
    Route::post('users/{user}/sign-out', [UserController::class, 'signOut'])->whereNumber('user')->middleware('can:access.suspend_users');
    Route::delete('users/{user}', [UserController::class, 'destroy'])->whereNumber('user')->middleware('can:access.delete_users');

    Route::get('roles', [RoleController::class, 'index'])->middleware('can:access.view_users');
    Route::post('roles', [RoleController::class, 'store'])->middleware('can:access.manage_roles');
    Route::put('roles/{role}', [RoleController::class, 'update'])->whereNumber('role')->middleware('can:access.manage_roles');
    Route::delete('roles/{role}', [RoleController::class, 'destroy'])->whereNumber('role')->middleware('can:access.manage_roles');

    Route::get('registration', [RegistrationController::class, 'show'])->middleware('can:access.manage_registration');
    Route::put('registration', [RegistrationController::class, 'update'])->middleware('can:access.manage_registration');
    Route::get('activity', [ActivityController::class, 'events'])->middleware('can:access.view_activity');
    Route::get('activity/{event}', [ActivityController::class, 'show'])->whereNumber('event')->middleware('can:access.view_activity');
    Route::get('usage', [ActivityController::class, 'usage'])->middleware('can:access.view_activity');
});
