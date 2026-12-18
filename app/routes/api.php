<?php

use App\Http\Controllers\Agent\AgentController;
use App\Http\Controllers\Agent\SyncController;
use App\Http\Middleware\AuthenticateDevice;
use Illuminate\Support\Facades\Route;

/*
| Desktop print agent (§13.1). Auth: Authorization: Bearer <device_token>.
*/
Route::prefix('agent')->name('agent.')->group(function () {
    Route::post('pair', [AgentController::class, 'pair'])->middleware('throttle:agent-pair')->name('pair');

    Route::middleware([AuthenticateDevice::class, 'throttle:agent'])->group(function () {
        Route::post('heartbeat', [AgentController::class, 'heartbeat'])->name('heartbeat');
        Route::get('jobs/next', [AgentController::class, 'next'])->name('jobs.next');
        Route::get('jobs/{job}/file', [AgentController::class, 'file'])->name('jobs.file');
        Route::post('jobs/{job}/status', [AgentController::class, 'status'])->name('jobs.status');
        Route::post('jobs/{job}/converted', [AgentController::class, 'converted'])->name('jobs.converted');
        Route::get('defaults', [AgentController::class, 'defaults'])->name('defaults');
        Route::post('counter-uploads', [AgentController::class, 'counterUpload'])->name('counter-uploads');
        Route::post('counter-orders', [AgentController::class, 'counterOrder'])->name('counter-orders');

        // Local-first sync (decision 99): the agent's own copy of the shop's orders.
        Route::get('sync/orders', [SyncController::class, 'orders'])->name('sync.orders');
        Route::get('sync/reference', [SyncController::class, 'reference'])->name('sync.reference');
        Route::post('sync/actions', [SyncController::class, 'action'])->name('sync.actions');
    });
});
