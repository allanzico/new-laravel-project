<?php

use App\Http\Controllers\FilesController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\TokenController;
use App\Http\Middleware\ActiveAccount;
use App\Http\Resources\UserResource;
use App\Services\Principal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;

Route::prefix('v1')->middleware('throttle:api')->group(function () {
    Route::post('/tokens', [TokenController::class, 'store'])->middleware('throttle:token');
    Route::middleware(['auth:sanctum', ActiveAccount::class])->group(function () {
        Route::delete('/tokens/current', [TokenController::class, 'destroy']);
        Route::get('/me', fn (Request $request) => new UserResource(Principal::from($request)))
            ->middleware(CheckAbilities::class.':profile')->name('api.me');
        Route::middleware(CheckAbilities::class.':files:read')->group(function () {
            Route::get('/files', [FilesController::class, 'index']);
            Route::get('/files/{file}', [FilesController::class, 'download']);
        });
        Route::middleware(CheckAbilities::class.':files:write')->group(function () {
            Route::post('/files', [FilesController::class, 'store'])->middleware('throttle:upload');
            Route::delete('/files/{file}', [FilesController::class, 'destroy']);
        });
        Route::middleware(CheckAbilities::class.':inbox')->group(function () {
            Route::get('/inbox', [InboxController::class, 'index']);
            Route::patch('/inbox/{message}', [InboxController::class, 'read']);
        });
    });
});
