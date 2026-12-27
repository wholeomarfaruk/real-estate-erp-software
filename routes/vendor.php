<?php

use App\Http\Controllers\Vendor\VendorController;
use Illuminate\Support\Facades\Route;

Route::get('/', [VendorController::class, 'home'])->name('home');
Route::get('/orders', [VendorController::class, 'orderList'])->name('orders');
Route::get('/orders/{order}', [VendorController::class, 'order'])->whereNumber('order')->name('orders.show');
Route::get('/bills', [VendorController::class, 'bills'])->name('bills');
Route::get('/bills/{bill}', [VendorController::class, 'bill'])->whereNumber('bill')->name('bills.show');
Route::get('/payments', [VendorController::class, 'paymentList'])->name('payments');
