<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\MeProfileController;
use App\Http\Controllers\Api\V1\PhotoStreamController;
use App\Http\Controllers\Api\V1\ProfileController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/regions', [ProfileController::class, 'regions']);

    Route::prefix('auth')->middleware('throttle:auth')->group(function (): void {
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/login', [AuthController::class, 'login']);
    });

    Route::get('/photos/{photoUuid}', [PhotoStreamController::class, 'show'])
        ->middleware('signed')
        ->name('api.v1.photos.show');

    Route::middleware(['auth:sanctum', 'account.active'])->group(function (): void {
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        Route::get('/me', [MeProfileController::class, 'show']);
        Route::put('/me/profile', [MeProfileController::class, 'update']);

        Route::post('/me/photos', [MeProfileController::class, 'storePhoto'])
            ->middleware('throttle:uploads');
        Route::delete('/me/photos/{photoUuid}', [MeProfileController::class, 'destroyPhoto']);

        Route::get('/profiles/{userUuid}', [ProfileController::class, 'show']);
    });
});
