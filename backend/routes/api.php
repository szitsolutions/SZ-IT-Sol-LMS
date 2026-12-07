<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\DashboardController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthenticatedSessionController::class, 'store'])
    ->middleware('throttle:5,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy']);
    Route::get('/user', fn (Request $request) => response()->json([
        'data' => [
            'id' => $request->user()->id,
            'name' => $request->user()->name,
            'email' => $request->user()->email,
            'role' => $request->user()->role,
        ],
    ]));

    Route::prefix('admin')->middleware('role:admin')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'admin']);
        Route::get('/students', [DashboardController::class, 'students']);
        Route::get('/trainers', [DashboardController::class, 'trainers']);
        Route::get('/courses', [DashboardController::class, 'courses']);
    });

    Route::get('/trainer/dashboard', [DashboardController::class, 'trainer'])
        ->middleware('role:trainer');
    Route::get('/student/dashboard', [DashboardController::class, 'student'])
        ->middleware('role:student');
});
