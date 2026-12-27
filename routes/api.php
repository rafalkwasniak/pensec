<?php

use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\ReportProgressController;
use App\Http\Controllers\DocumentationController;
use Illuminate\Support\Facades\Route;

Route::get('openapi.yaml', [DocumentationController::class, 'contract'])->name('api.contract');

Route::prefix('v1')->group(function (): void {
    Route::post('reports', [ReportController::class, 'store'])
        ->middleware(['device.auth', 'throttle:reports', 'report.intake'])
        ->name('api.v1.reports.store');

    // Not registered at all while switched off, so the API answers exactly as
    // if the operation did not exist.
    if (config('pensec.reports.progress_enabled')) {
        Route::get('reports/{reportUid}', [ReportProgressController::class, 'show'])
            ->middleware(['device.auth', 'throttle:report-progress'])
            ->name('api.v1.reports.progress');
    }
});
