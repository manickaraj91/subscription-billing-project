<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\CustomerOverviewController;
use App\Http\Controllers\Api\CustomerPortalController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\MerchantOverviewController;
use App\Http\Controllers\Api\PlanController;
use App\Http\Controllers\Api\PortalAccountController;
use App\Http\Controllers\Api\SubscriptionController;
use App\Http\Controllers\Api\UrlValidationController;
use App\Http\Controllers\Api\UsageController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

  // Public sign-in and sign-up, rate limited per IP.
  Route::prefix('auth')->middleware('throttle:auth')->group(function () {
    Route::post('merchant/register', [AuthController::class, 'registerMerchant'])->name('auth.merchant.register');
    Route::post('merchant/login', [AuthController::class, 'merchantLogin'])->name('auth.merchant.login');
    Route::post('customer/login', [AuthController::class, 'customerLogin'])->name('auth.customer.login');
  });

  // Signed-in users (React app).
  Route::middleware('auth:sanctum')->group(function () {
    Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
    Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

    // Merchant portal: merchant_admin role, bound to the merchant's tenant.
    Route::prefix('merchant')->name('merchant.')
      ->middleware(['role:merchant_admin', 'tenant.user'])
      ->group(function () {
        Route::get('dashboard', [DashboardController::class, 'show'])->name('dashboard');

        Route::apiResource('plans', PlanController::class)->parameters(['plans' => 'id']);
        Route::apiResource('customers', CustomerController::class)->parameters(['customers' => 'id']);

        Route::get('customers/{customer}/overview', [CustomerOverviewController::class, 'show'])
          ->name('customers.overview');
        Route::post('customers/{customer}/portal-account', [PortalAccountController::class, 'store'])
          ->name('customers.portal-account');
        Route::post('customers/{customer}/subscription', [SubscriptionController::class, 'store'])
          ->name('customers.subscribe');

        Route::get('subscriptions', [MerchantOverviewController::class, 'subscriptions'])
          ->name('subscriptions.index');
        Route::post('subscriptions/{subscription}/change-plan', [SubscriptionController::class, 'changePlan'])
          ->name('subscriptions.change-plan');
        Route::get('subscriptions/{subscription}/history', [SubscriptionController::class, 'history'])
          ->name('subscriptions.history');

        Route::get('usage', [MerchantOverviewController::class, 'usage'])->name('usage.index');

        Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::post('invoices/generate', [InvoiceController::class, 'generate'])->name('invoices.generate');
        Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
      });

    // Customer portal: customer role, bound to the customer's merchant.
    Route::prefix('customer')->name('customer.')
      ->middleware(['role:customer', 'tenant.user'])
      ->group(function () {
        Route::get('me', [CustomerPortalController::class, 'me'])->name('me');
        Route::get('dashboard', [CustomerPortalController::class, 'dashboard'])->name('dashboard');
        Route::get('invoices', [CustomerPortalController::class, 'invoices'])->name('invoices');
        Route::get('invoices/{invoice}', [CustomerPortalController::class, 'invoice'])->name('invoices.show');
        Route::get('usage', [CustomerPortalController::class, 'usage'])->name('usage');

        // URL validation, metered in units.
        Route::get('units', [UrlValidationController::class, 'balance'])->name('units');
        Route::get('unit-transactions', [UrlValidationController::class, 'transactions'])
          ->name('unit-transactions');
        Route::post('url-validations', [UrlValidationController::class, 'store'])
          ->name('url-validations.store');
      });
  });

  // Machine-to-machine: merchant API key.
  Route::middleware('merchant.api')->group(function () {
    Route::post('usage', [UsageController::class, 'store'])
      ->middleware('throttle:usage-ingest')
      ->name('usage.store');

    Route::get('dashboard', [DashboardController::class, 'show'])->name('dashboard.show');

    Route::apiResource('plans', PlanController::class)->parameters(['plans' => 'id']);
    Route::apiResource('customers', CustomerController::class)->parameters(['customers' => 'id']);

    Route::post('customers/{customer}/subscription', [SubscriptionController::class, 'store']);
    Route::post('subscriptions/{subscription}/change-plan', [SubscriptionController::class, 'changePlan']);
    Route::get('subscriptions/{subscription}/history', [SubscriptionController::class, 'history']);
  });
});
