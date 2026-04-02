<?php

use App\Http\Controllers\Admin\InvoiceController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware(['auth:sanctum', 'admin'])->group(function () {
    Route::get('/admin/orders/{id}/invoice', [InvoiceController::class, 'generate'])
        ->name('admin.orders.invoice');
});
