<?php

use App\Http\Controllers\AccessLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\ContractDocumentController;
use App\Http\Controllers\ContractNoteController;
use App\Http\Controllers\CsvImportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PartyController;
use App\Http\Controllers\PropertyController;
use App\Http\Controllers\RentAdjustmentController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ValidationController;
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

            Route::get('access-logs', AccessLogController::class);

            // Importación CSV
            Route::get('csv-imports/template', [CsvImportController::class, 'template']);
            Route::get('csv-imports', [CsvImportController::class, 'index']);
            Route::post('csv-imports', [CsvImportController::class, 'store']);
            Route::get('csv-imports/{csvImport}', [CsvImportController::class, 'show']);
            Route::post('csv-imports/{csvImport}/apply', [CsvImportController::class, 'apply']);
            Route::post('csv-imports/{csvImport}/rollback', [CsvImportController::class, 'rollback']);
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

        // Extracción, validación y activación
        Route::patch('assertions/{assertion}', [ValidationController::class, 'review']);
        Route::post('contracts/{contract}/assertions/validate-all', [ValidationController::class, 'validateAll']);
        Route::post('contracts/{contract}/activate', [ValidationController::class, 'activate']);
        Route::get('contracts/{contract}/activate/preview', [ValidationController::class, 'activationPreview']);
        Route::post('contracts/{contract}/extract', [ValidationController::class, 'extract']);

        // Ajustes y renovaciones
        Route::get('contracts/{contract}/rent-adjustments/preview', [RentAdjustmentController::class, 'preview']);
        Route::post('contracts/{contract}/rent-adjustments', [RentAdjustmentController::class, 'store']);
        Route::post('contracts/{contract}/renew', [RentAdjustmentController::class, 'renew']);

        // Eventos, búsqueda, dashboard y notificaciones
        Route::get('events', [EventController::class, 'index']);
        Route::patch('events/{event}', [EventController::class, 'update']);
        Route::get('search', SearchController::class);
        Route::get('dashboard', DashboardController::class);
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::post('notifications/read', [NotificationController::class, 'read']);
    });
});
