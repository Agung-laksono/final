<?php

use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;
use Modules\Purchase\Http\Controllers\PurchaseOrderPrintController;

Route::middleware(['auth', 'verified'])->group(function () {
    Volt::route('purchases', 'dashboard')->name('purchase.index')->middleware('permission:purchase.dashboard.view');

    // Rute Volt untuk Vendor
    Volt::route('purchase/vendors', 'vendor.index')->name('purchase.vendors.index')->middleware('permission:purchase.vendor.view');

    // Rute Volt untuk Purchase Order
    Volt::route('purchase/orders/create', 'purchase.purchase-form')
        ->name('purchase.orders.create')
        ->middleware('permission:purchase.order.create');

    Volt::route('purchase/orders/{id}/edit', 'purchase.purchase-form')
        ->name('purchase.orders.edit')
        ->middleware('permission:purchase.order.update');

    // Rute Volt untuk Dual Kanban Board
    Volt::route('purchase/queues', 'queue.kanban')->name('purchase.queues.kanban')->middleware('permission:purchase.queue.view');
    Volt::route('purchase/orders', 'order.kanban')->name('purchase.orders.kanban')->middleware('permission:purchase.order.view');

    // Rute Print Purchase Order
    Route::get('purchase/orders/{id}/print', [PurchaseOrderPrintController::class, 'show'])
        ->name('purchase.orders.print')
        ->middleware('permission:purchase.order.view');

    // Rute Volt untuk Retur Pembelian
    Volt::route('purchase/returns', 'purchase-returns.index')->name('purchase.returns.index')->middleware('permission:purchase.return.view');
    Volt::route('purchase/returns/create', 'purchase-returns.form')->name('purchase.returns.create')->middleware('permission:purchase.return.create');
    Volt::route('purchase/returns/{id}', 'purchase-returns.form')->name('purchase.returns.show')->middleware('permission:purchase.return.create');
});
