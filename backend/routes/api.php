<?php

use Illuminate\Support\Facades\Route;

/*
| API REST bajo /api/v1
*/

Route::prefix('v1')->group(function () {
    Route::get('health', fn () => response()->json([
        'status' => 'ok',
        'app' => config('app.name'),
        'time' => now()->toIso8601String(),
    ]));
});
