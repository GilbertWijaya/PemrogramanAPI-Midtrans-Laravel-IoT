<?php

use App\Http\Controllers\PaymentController;
use Illuminate\Support\Facades\Route;

// Route::get('/', function () {
//     return view('welcome');
// });


Route::get('/', function(){ return view('products.index'); });

Route::post('/checkout', [PaymentController::class,'checkout']);
Route::get('/transactions', [PaymentController::class,'list'])->name('transactions.index');

Route::post('/send-to-iot/{id}', [PaymentController::class,'sendToIot']);
Route::get('/api/iot/transaction/{id}', [PaymentController::class,'apiGetForIot']);

Route::post('/midtrans/callback', [PaymentController::class, 'midtransCallback']);
