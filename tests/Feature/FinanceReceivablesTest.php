<?php

use App\Models\User;
use App\Services\BusinessModeService;
use Database\Seeders\NavigationItemSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\WorkflowSettingSeeder;
use Illuminate\Support\Facades\Cache;
use Livewire\Volt\Volt;
use Modules\Finance\Models\FinanceAccount;
use Modules\Finance\Models\FinanceCategory;
use Modules\Finance\Models\FinanceReceivable;
use Modules\Finance\Models\FinanceTransaction;
use Modules\Sales\Models\Customer;
use Modules\Sales\Models\SalesOrder;

beforeEach(function () {
    $this->seed([
        RolePermissionSeeder::class,
        WorkflowSettingSeeder::class,
        NavigationItemSeeder::class,
    ]);
    Cache::forget('navigation_items_grouped');
    app(BusinessModeService::class)->clearCache();
});

test('finance receivables and other receivables appear in navigation and respect permissions', function () {
    $finance = User::factory()->create();
    $finance->assignRole('Kepala Finance');

    $this->actingAs($finance)
        ->withCookie('layout_mode', 'sidebar')
        ->get(route('finance.dashboard'))
        ->assertOk()
        ->assertSee('Piutang Penjualan')
        ->assertSee('Piutang Lainnya')
        ->assertSee(route('finance.receivables'), false)
        ->assertSee(route('finance.other-receivables'), false);

    $salesStaff = User::factory()->create();
    $salesStaff->assignRole('Staf Sales');

    $this->actingAs($salesStaff)
        ->get(route('finance.other-receivables'))
        ->assertRedirect(route('dashboard'));
});

test('sales receivables page allows recording payment into zero-balance account and updates SO status', function () {
    $finance = User::factory()->create();
    $finance->assignRole('Kepala Finance');

    $account = FinanceAccount::create([
        'name' => 'Bank BCA Penerimaan',
        'type' => 'bank',
        'initial_balance' => 0,
        'current_balance' => 0,
        'is_active' => true,
    ]);

    $customer = Customer::create([
        'name' => 'PT Pembeli Setia',
        'type' => 'Reguler',
    ]);

    $draftSo = SalesOrder::create([
        'so_number' => 'SO-DRAFT-001',
        'customer_id' => $customer->id,
        'order_date' => now()->toDateString(),
        'status' => 'draft',
        'payment_status' => 'unpaid',
        'total_amount' => 500000,
        'created_by' => $finance->id,
    ]);

    $activeSo = SalesOrder::create([
        'so_number' => 'SO-ACT-001',
        'customer_id' => $customer->id,
        'order_date' => now()->toDateString(),
        'status' => 'processing',
        'payment_status' => 'unpaid',
        'total_amount' => 1000000,
        'created_by' => $finance->id,
    ]);

    $this->actingAs($finance);

    Volt::test('finance.receivables')
        ->set('search', 'Pembeli Setia')
        ->assertSee($activeSo->so_number)
        ->assertDontSee($draftSo->so_number)
        ->call('openPaymentModal', $activeSo->id)
        ->set('financeAccountId', $account->id)
        ->set('paymentAmount', 400000)
        ->set('paymentDate', now()->toDateString())
        ->set('paymentNotes', 'DP pertama')
        ->call('processPayment')
        ->assertHasNoErrors();

    expect((float) $account->fresh()->current_balance)->toBe(400000.0);
    expect($activeSo->fresh()->payment_status)->toBe('partial');

    Volt::test('finance.receivables')
        ->call('openPaymentModal', $activeSo->id)
        ->set('financeAccountId', $account->id)
        ->set('paymentAmount', 600000)
        ->set('paymentDate', now()->toDateString())
        ->set('paymentNotes', 'Pelunasan')
        ->call('processPayment')
        ->assertHasNoErrors();

    expect((float) $account->fresh()->current_balance)->toBe(1000000.0);
    expect($activeSo->fresh()->payment_status)->toBe('paid');
});

test('other receivables lifecycle handles disbursement, non-cash entry, partial/full payment, and write-off', function () {
    $finance = User::factory()->create();
    $finance->assignRole('Kepala Finance');

    $employee = User::factory()->create(['name' => 'Budi Karyawan', 'email' => 'budi@example.com']);

    $sourceAccount = FinanceAccount::create([
        'name' => 'Kas Operasional',
        'type' => 'cash',
        'initial_balance' => 2000000,
        'current_balance' => 2000000,
        'is_active' => true,
    ]);

    $destAccount = FinanceAccount::create([
        'name' => 'Bank Mandiri',
        'type' => 'bank',
        'initial_balance' => 0,
        'current_balance' => 0,
        'is_active' => true,
    ]);

    $expenseCat = FinanceCategory::create([
        'name' => 'Kasbon Karyawan',
        'type' => 'expense',
        'is_active' => true,
    ]);

    $incomeCat = FinanceCategory::create([
        'name' => 'Pengembalian Kasbon',
        'type' => 'income',
        'is_active' => true,
    ]);

    $this->actingAs($finance);

    // 1. Create employee loan disbursed from Kas Operasional
    Volt::test('finance.other-receivables')
        ->call('openCreateModal')
        ->set('type', 'employee_loan')
        ->set('user_id', $employee->id)
        ->set('amount', 500000)
        ->set('receivable_date', now()->toDateString())
        ->set('due_date', now()->addDays(14)->toDateString())
        ->set('disburse_from_account', true)
        ->set('finance_account_id', $sourceAccount->id)
        ->set('finance_category_id', $expenseCat->id)
        ->set('description', 'Kasbon darurat')
        ->call('saveReceivable')
        ->assertHasNoErrors();

    $loan = FinanceReceivable::where('debtor_name', 'Budi Karyawan')->firstOrFail();
    expect($loan->status)->toBe('unpaid');
    expect((float) $sourceAccount->fresh()->current_balance)->toBe(1500000.0);
    expect(FinanceTransaction::where('reference_type', FinanceReceivable::class)->where('reference_id', $loan->id)->value('type'))->toBe('expense');

    // 2. Partial payment into Bank Mandiri
    Volt::test('finance.other-receivables')
        ->call('openDetailModal', $loan->id)
        ->set('paymentAmount', 200000)
        ->set('paymentDate', now()->toDateString())
        ->set('paymentAccountId', $destAccount->id)
        ->set('paymentCategoryId', $incomeCat->id)
        ->set('paymentNotes', 'Cicilan 1')
        ->call('recordPayment')
        ->assertHasNoErrors();

    expect($loan->fresh()->status)->toBe('partial');
    expect((float) $loan->fresh()->paid_amount)->toBe(200000.0);
    expect((float) $destAccount->fresh()->current_balance)->toBe(200000.0);

    // 3. Full payment using fillFullRemaining
    Volt::test('finance.other-receivables')
        ->call('openDetailModal', $loan->id)
        ->call('fillFullRemaining')
        ->set('paymentDate', now()->toDateString())
        ->set('paymentAccountId', $destAccount->id)
        ->set('paymentNotes', 'Pelunasan')
        ->call('recordPayment')
        ->assertHasNoErrors();

    expect($loan->fresh()->status)->toBe('paid');
    expect((float) $loan->fresh()->paid_amount)->toBe(500000.0);
    expect((float) $destAccount->fresh()->current_balance)->toBe(500000.0);

    // 4. Non-cash receivable + write-off
    Volt::test('finance.other-receivables')
        ->call('openCreateModal')
        ->set('type', 'third_party')
        ->set('debtor_name', 'CV Rekanan Lama')
        ->set('amount', 300000)
        ->set('receivable_date', now()->toDateString())
        ->set('disburse_from_account', false)
        ->set('description', 'Saldo piutang awal')
        ->call('saveReceivable')
        ->assertHasNoErrors();

    $nonCash = FinanceReceivable::where('debtor_name', 'CV Rekanan Lama')->firstOrFail();
    expect((float) $sourceAccount->fresh()->current_balance)->toBe(1500000.0);

    Volt::test('finance.other-receivables')
        ->call('openCloseModal', $nonCash->id)
        ->set('closeTargetStatus', 'written_off')
        ->set('closeReason', 'Tidak dapat ditagih lagi')
        ->call('submitCloseReceivable')
        ->assertHasNoErrors();

    expect($nonCash->fresh()->status)->toBe('written_off');
});
