<?php

// Core endpoints: /api/v1/... (modules add theirs in routes/api.php → /api/v1/{module}/...).

use Digitalku\Modules\Api\Http\Controllers\MeController;
use Digitalku\Modules\Api\Http\Controllers\UsersController;
use Illuminate\Support\Facades\Route;

Route::get('me', MeController::class)->name('me');
Route::get('users', [UsersController::class, 'index'])->middleware('can:core.users.view')->name('users.index');
Route::get('users/{user}', [UsersController::class, 'show'])->middleware('can:core.users.view')->whereNumber('user')->name('users.show');
