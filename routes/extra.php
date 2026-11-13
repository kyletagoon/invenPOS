<?php

use App\Http\Controllers\PosController;
use Illuminate\Support\Facades\Route;

// Only an admin can void a whole sale.
Route::post('/sales/{sale}/void', [PosController::class, 'voidSale'])
    ->middleware('role:admin')
    ->name('sales.void');