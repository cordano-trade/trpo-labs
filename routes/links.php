<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CollectionController;
use App\Http\Controllers\LinkController;
use App\Http\Controllers\StatusController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\CheckAccess;
use App\Http\Middleware\RequestLimit;
use Illuminate\Support\Facades\Route;

// Ограничение частоты действует и для гостя. Роли задаём рядом с адресами.
Route::prefix('v1')->middleware(RequestLimit::class)->group(function () {
    Route::middleware(CheckAccess::class.':GUEST')->group(function () {
        Route::post('auth/register', [AuthController::class, 'register']);
        Route::post('auth/confirm-email', [AuthController::class, 'confirm']);
        Route::post('auth/login', [AuthController::class, 'login']);
        Route::post('auth/password-reset', [AuthController::class, 'resetPassword']);
    });

    // Переход открыт всем. Карточку и справочник видят только вошедшие.
    Route::post('links/by-code/{code}/visit', [LinkController::class, 'visit'])->middleware(CheckAccess::class.':PUBLIC');

    Route::middleware(CheckAccess::class)->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('account', [AuthController::class, 'profile']);
        Route::get('links/by-code/{code}', [LinkController::class, 'card']);
        Route::get('link-statuses', StatusController::class);
        Route::get('collections', [CollectionController::class, 'index']);
        Route::get('collections/{collectionId}', [CollectionController::class, 'show']);
        Route::get('links', [LinkController::class, 'index']);
        Route::get('links/{linkId}', [LinkController::class, 'show']);
        Route::get('users/{userId}', [UserController::class, 'show']);
    });

    Route::middleware(CheckAccess::class.':USER')->group(function () {
        Route::post('collections', [CollectionController::class, 'store']);
        Route::post('links', [LinkController::class, 'store']);
    });

    Route::middleware(CheckAccess::class.':USER,ADMIN')->group(function () {
        Route::patch('collections/{collectionId}', [CollectionController::class, 'update']);
        Route::delete('collections/{collectionId}', [CollectionController::class, 'destroy']);
        Route::patch('links/{linkId}', [LinkController::class, 'update']);
        Route::delete('links/{linkId}', [LinkController::class, 'destroy']);
    });

    Route::post('links/{linkId}/block', [LinkController::class, 'block'])->middleware(CheckAccess::class.':OPERATOR');
    Route::get('users', [UserController::class, 'index'])->middleware(CheckAccess::class.':OPERATOR,ADMIN');
    Route::post('users', [UserController::class, 'store'])->middleware(CheckAccess::class.':ADMIN');
    Route::patch('users/{userId}', [UserController::class, 'update'])->middleware(CheckAccess::class.':OPERATOR,ADMIN');
});
