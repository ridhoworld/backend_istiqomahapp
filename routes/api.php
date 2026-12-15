<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ChecklistController;
use App\Http\Controllers\Api\ExportController;
use App\Http\Controllers\Api\HistoryController;
use App\Http\Controllers\Api\RecapController;
use App\Http\Controllers\Api\TaskController;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json(['status' => 'ok', 'app' => 'Istiqomah API']));

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'me']);
    Route::put('/user/profile', [AuthController::class, 'updateProfile']);
    Route::put('/user/password', [AuthController::class, 'changePassword']);

    Route::get('/tasks', [TaskController::class, 'index']);
    Route::post('/tasks', [TaskController::class, 'store']);
    Route::patch('/tasks/reorder', [TaskController::class, 'reorder']);
    Route::put('/tasks/{task}', [TaskController::class, 'update']);
    Route::delete('/tasks/{task}', [TaskController::class, 'destroy']);
    Route::patch('/tasks/{task}/toggle-active', [TaskController::class, 'toggleActive']);

    Route::get('/checklist', [ChecklistController::class, 'index']);
    Route::post('/completions', [ChecklistController::class, 'store']);
    Route::delete('/completions', [ChecklistController::class, 'destroy']);

    Route::get('/history', [HistoryController::class, 'index']);
    Route::get('/recap', [RecapController::class, 'index']);
    Route::get('/export', [ExportController::class, 'export']);
});
