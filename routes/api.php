<?php

use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\UsageController;
use App\Http\Middleware\AuthenticateMerchant;
use Illuminate\Support\Facades\Route;

Route::middleware(AuthenticateMerchant::class)->group(function () {
    Route::post('/usage', [UsageController::class, 'store'])->middleware('throttle:usage');

    Route::get('/merchants/{merchant}/dashboard', [DashboardController::class, 'show'])->whereNumber('merchant');

    Route::get('/plans', [PlanController::class, 'index']);
    Route::post('/plans', [PlanController::class, 'store']);
    Route::patch('/plans/{plan}', [PlanController::class, 'update'])->whereNumber('plan');

    Route::post('/customers', [CustomerController::class, 'store']);
    Route::get('/customers/{customer}/invoices', [CustomerController::class, 'invoices'])->whereNumber('customer');
    Route::post('/customers/{customer}/subscription', [SubscriptionController::class, 'store'])->whereNumber('customer');
    Route::patch('/customers/{customer}/subscription', [SubscriptionController::class, 'update'])->whereNumber('customer');
});
