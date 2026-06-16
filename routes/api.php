<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CartController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\ProductController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

Route::get('/products', [ProductController::class, 'index']);
Route::get('/products/{product}', [ProductController::class, 'show']);

Route::middleware('auth:api')->group(function () {
    Route::post('/products', [ProductController::class, 'store']);
    Route::put('/products/{product}', [ProductController::class, 'update']);
    Route::delete('/products/{product}', [ProductController::class, 'destroy']);

    Route::get('/cart', [CartController::class, 'index']);
    Route::post('/cart/items', [CartController::class, 'add']);
    Route::put('/cart/items/{cartItem}', [CartController::class, 'update']);
    Route::delete('/cart/items/{cartItem}', [CartController::class, 'remove']);
    Route::delete('/cart', [CartController::class, 'clear']);

    Route::get('/orders', [OrderController::class, 'index']);
    Route::get('/orders/{order}', [OrderController::class, 'show']);
    Route::post('/orders/checkout', [OrderController::class, 'checkout']);

    Route::post('/orders/{order}/pay', [PaymentController::class, 'pay']);

    Route::patch('/inventory/products/{product}/stock', [InventoryController::class, 'updateStock']);

    Route::get('/products', [ProductController::class, 'index']);
    Route::get('/products-cached', [ProductController::class, 'indexCached']);

    Route::get('/stock-before', [OrderController::class, 'demoUpdateStockBefore']);
    Route::get('/stock-after', [OrderController::class, 'demoUpdateStockAfter']);

    Route::post('/demo/acid-before', [OrderController::class, 'demoAcidBefore']);
    Route::post('/demo/acid-after', [OrderController::class, 'demoAcidAfter']);
});
