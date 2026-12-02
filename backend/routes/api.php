<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\ContractDocumentController;
use App\Http\Controllers\ContractNoteController;
use App\Http\Controllers\PartyController;
use App\Http\Controllers\PropertyController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

/*
| API REST bajo /api/v1
*/

Route::prefix('v1')->group(function () {
    Route::get('health', fn () => response()->json(['status' => 'ok']));

    Route::post('auth/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware(['auth:sanctum', 'active'])->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('auth/me', [AuthController::class, 'me']);

        Route::get('company', [CompanyController::class, 'show']);
        Route::get('users/options', [UserController::class, 'options']);

        Route::middleware('role:owner')->group(function () {
            Route::put('company', [CompanyController::class, 'update']);
            Route::apiResource('users', UserController::class);
        });

        // Inmuebles y personas
        Route::apiResource('properties', PropertyController::class);
        Route::apiResource('parties', PartyController::class);
        Route::get('parties/{party}/contracts', [PartyController::class, 'contracts']);

        // Contratos
        Route::get('contracts/schema', [ContractController::class, 'schema']);
        Route::post('contracts/upload', [ContractController::class, 'upload']);
        Route::get('upload-batches/{batch}', [ContractController::class, 'batch']);
        Route::apiResource('contracts', ContractController::class);
        Route::post('contracts/{contract}/terminate', [ContractController::class, 'terminate']);

        Route::post('contracts/{contract}/documents', [ContractDocumentController::class, 'store']);
        Route::get('contracts/{contract}/documents/{document}', [ContractDocumentController::class, 'show']);
        Route::get('contracts/{contract}/documents/{document}/pages', [ContractDocumentController::class, 'pages']);
        Route::delete('contracts/{contract}/documents/{document}', [ContractDocumentController::class, 'destroy']);

        Route::apiResource('contracts.notes', ContractNoteController::class);
    });
});
