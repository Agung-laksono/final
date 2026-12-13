<?php

use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;
use Modules\Sales\Http\Controllers\InvoiceController;
use Modules\Sales\Http\Controllers\QuotationPrintController;
use Modules\Sales\Http\Controllers\SalesOrderPrintController;
use Modules\Sales\Http\Controllers\ShippingLabelPrintController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::prefix('sales')->name('sales.')->group(function () {
        // Customer Routes
        Route::middleware(['permission:sales.customer.view'])->group(function () {
            Volt::route('customers', 'customer.customer-list')->name('customers.index');
        });

        // Quotation Routes
        Route::middleware(['permission:sales.quotation.view'])->group(function () {
            Volt::route('quotations', 'quotation.index')->name('quotations.index');
            Volt::route('quotations/create', 'quotation.create')->name('quotations.create');
            Volt::route('quotations/{id}', 'quotation.show')->name('quotations.show');
            Route::get('quotations/{id}/print', [QuotationPrintController::class, 'show'])->name('quotations.print');
        });

        // Order Routes
        Route::middleware(['permission:sales.order.view'])->group(function () {
            Volt::route('orders', 'sales-order.index')->name('orders.index');
        });

        // Order Create Route
        Route::middleware(['permission:sales.order.create'])->group(function () {
            Volt::route('orders/create/{id?}', 'sales-order.create')->name('orders.create');
        });

        // Invoice and Print Route
        Route::middleware(['permission:sales.order.view'])->group(function () {
            Route::get('orders/{id}/invoice', [InvoiceController::class, 'show'])->name('orders.invoice');
            Route::get('orders/{id}/print', [SalesOrderPrintController::class, 'show'])->name('orders.print');
            Route::get('orders/{id}/shipping-label', [ShippingLabelPrintController::class, 'show'])->name('orders.shipping-label');
        });

        // Return Routes
        Route::middleware(['permission:sales.return.view'])->group(function () {
            Volt::route('returns', 'sales-returns.index')->name('returns.index');
        });
        Route::middleware(['permission:sales.return.create'])->group(function () {
            Volt::route('returns/create', 'sales-returns.form')->name('returns.create');
            Volt::route('returns/{id}', 'sales-returns.form')->name('returns.show');
        });
    });
});
