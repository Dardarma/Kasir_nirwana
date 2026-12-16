<?php

use App\Http\Controllers\PrintJobController;
use Illuminate\Support\Facades\Route;

Route::prefix('print-agent')->group(function () {
    Route::get('/health', [PrintJobController::class, 'health'])->name('api.print-agent.health');
    Route::post('/jobs/next', [PrintJobController::class, 'next'])->name('api.print-agent.next');
    Route::post('/jobs/{printJob}/complete', [PrintJobController::class, 'complete'])->name('api.print-agent.complete');
    Route::post('/jobs/{printJob}/fail', [PrintJobController::class, 'fail'])->name('api.print-agent.fail');
});
