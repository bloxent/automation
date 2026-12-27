<?php

declare(strict_types=1);

use Automation\OwnerController;
use Illuminate\Support\Facades\Route;

// /api/admin/extensions/automation, only for administrators of the panel.
Route::controller(OwnerController::class)->where(['ready' => '[0-9]{1,18}', 'rest' => '[0-9]{1,18}'])->group(function (): void {
    Route::get('/', 'index');
    Route::post('/ready', 'store');
    Route::get('/ready/{ready}', 'show');
    Route::put('/ready/{ready}', 'update');
    Route::delete('/ready/{ready}', 'destroy');
    Route::get('/ready/{ready}/servers', 'used');
    Route::post('/times', 'times');
    Route::post('/rests', 'storeRest');
    Route::put('/rests/{rest}', 'updateRest');
    Route::delete('/rests/{rest}', 'destroyRest');
    Route::get('/rests/{rest}/servers', 'watched');
});
