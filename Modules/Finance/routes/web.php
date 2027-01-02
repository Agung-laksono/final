<?php

use Livewire\Volt\Volt;

Route::middleware(['auth', 'verified'])->prefix('finance')->name('finance.')->group(function () {
    Volt::route('dashboard', 'finance.dashboard')->name('dashboard')->middleware('permission:finance.dashboard.view');
    Volt::route('inbox', 'finance.inbox')->name('inbox')->middleware('permission:finance.inbox.view');
    Volt::route('accounts', 'finance.accounts')->name('accounts')->middleware('permission:finance.accounts.view');
    Volt::route('categories', 'finance.categories')->name('categories')->middleware('permission:finance.categories.view');
    Volt::route('ledger', 'finance.ledger')->name('ledger')->middleware('permission:finance.ledger.view');
    Volt::route('transactions', 'finance.transactions')->name('transactions')->middleware('permission:finance.ledger.view');
    Volt::route('transfers', 'finance.transfers')->name('transfers')->middleware('permission:finance.transfers.view');
    Volt::route('payables', 'finance.payables')->name('payables')->middleware('permission:finance.payables.view');
    Volt::route('receivables', 'finance.receivables')->name('receivables')->middleware('permission:finance.receivables.view|finance.dashboard.view|sales.payment.validate');
    Volt::route('other-receivables', 'finance.other-receivables')->name('other-receivables')->middleware('permission:finance.receivables.view|finance.dashboard.view');
});
