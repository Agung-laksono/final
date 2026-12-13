<?php

use App\Models\Setting;
use App\Models\User;
use App\Services\BusinessModeService;
use App\Services\NavigationService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\WorkflowSettingSeeder;
use Illuminate\Support\Facades\Cache;
use Livewire\Volt\Volt;
use Modules\Finance\Models\FinanceAccount;
use Modules\Finance\Models\FinanceTransaction;
use Modules\Inventory\Models\InventoryRequest;
use Modules\Inventory\Models\Item;
use Modules\Inventory\Models\Warehouse;
use Modules\Production\Models\ProductionOrder;
use Modules\Production\Models\ProductionRecipe;
use Modules\Production\Models\ProductionRecipeItem;
use Modules\Purchase\Models\PurchaseOrder;
use Modules\Purchase\Models\PurchaseQueue;
use Modules\Purchase\Models\PurchaseReturn;
use Modules\Purchase\Models\Vendor;
use Modules\Sales\Models\Customer;
use Modules\Sales\Models\SalesOrder;
use Modules\Sales\Models\SalesPayment;
use Modules\Sales\Models\SalesReturn;

beforeEach(function () {
    $this->seed([
        RolePermissionSeeder::class,
        WorkflowSettingSeeder::class,
    ]);
    app(BusinessModeService::class)->clearCache();
});

function setWorkflowFlag(string $key, bool $enabled): void
{
    Setting::updateOrCreate(['key' => $key], ['value' => $enabled ? '1' : '0']);
    Cache::forget("workflow_setting_{$key}");
    Cache::forget("setting_{$key}");
}

test('end-to-end solo workflow runs SO deficit -> pivot -> WO & PO -> receipt -> direct PO & SO payments', function () {
    $owner = User::factory()->create();
    $owner->assignRole('Super Admin');

    $modeService = app(BusinessModeService::class);
    $modeService->setMode('solo');
    $defaults = $modeService->ensureSoloDefaults($owner->id);

    $account = FinanceAccount::create([
        'name' => 'Kas Utama Solo',
        'type' => 'cash',
        'initial_balance' => 2000000,
        'current_balance' => 2000000,
        'is_active' => true,
    ]);

    $rawMat = Item::create([
        'code' => 'E2E-RM-01',
        'name' => 'Kayu Jati Solo E2E',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $defaults['type_id'],
        'category_id' => $defaults['category_id'],
        'purchase_price' => 300000,
        'selling_price' => 0,
        'is_active' => true,
        'requires_label' => false,
    ]);

    $fg = Item::create([
        'code' => 'E2E-FG-01',
        'name' => 'Meja Makan Solo E2E',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $defaults['type_id'],
        'category_id' => $defaults['category_id'],
        'purchase_price' => 0,
        'selling_price' => 1500000,
        'is_active' => true,
        'requires_label' => false,
    ]);

    $recipe = ProductionRecipe::create(['item_id' => $fg->id, 'is_active' => true]);
    ProductionRecipeItem::create(['production_recipe_id' => $recipe->id, 'item_id' => $rawMat->id, 'qty' => 2]);

    $customer = Customer::create([
        'name' => 'Budi Pelanggan Solo',
        'type' => 'Reguler',
        'phone' => '0811111111',
    ]);

    $vendor = Vendor::create([
        'name' => 'Supplier Kayu Solo',
        'phone' => '0822222222',
    ]);

    $this->actingAs($owner);

    // 1. SO & Inventory Request defisit produk jadi
    $so = SalesOrder::create([
        'so_number' => 'ODM-E2E-SOLO',
        'customer_id' => $customer->id,
        'brand_id' => $defaults['brand_id'],
        'order_date' => now()->format('Y-m-d'),
        'status' => 'processing',
        'payment_status' => 'unpaid',
        'total_amount' => 1500000,
        'created_by' => $owner->id,
    ]);
    $so->items()->create([
        'item_id' => $fg->id,
        'qty' => 1,
        'unit_price' => 1500000,
        'subtotal' => 1500000,
    ]);

    $fgRequest = InventoryRequest::create([
        'item_id' => $fg->id,
        'source_type' => 'sales',
        'reference_number' => $so->so_number,
        'requested_qty' => 1,
        'status' => 'draft',
        'created_by' => $owner->id,
    ]);

    // 2. Pivot Permintaan -> Terbitkan WO Produksi (otomatis terbitkan request defisit bahan baku)
    Volt::test('request.kanban')
        ->call('openCreateWoModal', $fgRequest->id)
        ->call('confirmRouteToProduction');

    $prodOrder = ProductionOrder::where('reference_number', $so->so_number)->first();
    $rmRequest = InventoryRequest::where('item_id', $rawMat->id)->first();
    expect($prodOrder)->not->toBeNull()
        ->and($rmRequest)->not->toBeNull()
        ->and($rmRequest->requested_qty)->toBe(2);

    // 3. Route bahan baku ke Antrean Pembelian
    Volt::test('request.kanban')
        ->call('routeToPurchase', $rmRequest->id);

    $queue = PurchaseQueue::where('item_id', $rawMat->id)->first();
    expect($queue)->not->toBeNull();

    // 4. Buat PO Pembelian & Terima Barang (auto-verified masuk gudang Mode Solo)
    $po = PurchaseOrder::create([
        'po_number' => 'PO-E2E-SOLO',
        'vendor_id' => $vendor->id,
        'order_date' => now()->format('Y-m-d'),
        'status' => 'processing',
        'total_amount' => 600000,
        'created_by' => $owner->id,
    ]);
    $po->items()->create([
        'item_id' => $rawMat->id,
        'quantity' => 2,
        'unit_price' => 300000,
        'subtotal' => 600000,
    ]);

    Volt::test('order.receipt-modal')
        ->dispatch('open-receipt-modal', orderId: $po->id)
        ->call('save')
        ->assertHasNoErrors();

    expect($po->fresh()->status)->toBe('completed')
        ->and((int) Warehouse::find($defaults['warehouse_id'])->items()->where('item_id', $rawMat->id)->first()->pivot->stock)->toBe(2);

    // 5. Bayar PO langsung di Mode Solo
    Volt::test('order.detail-modal')
        ->dispatch('open-purchase-detail-modal', orderId: $po->id)
        ->call('openPaymentModal')
        ->set('paymentAmount', 600000)
        ->set('financeAccountId', (string) $account->id)
        ->set('paymentDate', now()->format('Y-m-d'))
        ->call('processDirectPayment')
        ->assertHasNoErrors();

    expect((float) $account->fresh()->current_balance)->toBe(1400000.0);

    // 6. Catat pembayaran SO (Mode Solo auto-verified)
    Volt::test('sales-order.payment-modal')
        ->dispatch('open-payment-modal', orderId: $so->id)
        ->set('amount', 1500000)
        ->set('finance_account_id', (string) $account->id)
        ->set('payment_date', now()->format('Y-m-d'))
        ->set('payment_method', 'transfer')
        ->set('proof', 'data:image/png;base64,'.base64_encode('fake-png'))
        ->call('savePayment')
        ->assertHasNoErrors();

    expect($so->fresh()->payment_status)->toBe('paid')
        ->and((float) $account->fresh()->current_balance)->toBe(2900000.0)
        ->and(FinanceTransaction::count())->toBe(2);
});

test('gradual +1 mode visibility and routing follow individual area delegation flags', function () {
    $modeService = app(BusinessModeService::class);
    $modeService->setMode('gradual');
    $modeService->setAreaDelegated('warehouse', true);
    $modeService->setAreaDelegated('sales', false);
    $modeService->setAreaDelegated('purchase', false);
    $modeService->setAreaDelegated('production', false);
    $modeService->setAreaDelegated('finance', false);

    expect(NavigationService::isRouteVisibleInCurrentMode('inventory.sales-deliveries'))->toBeTrue()
        ->and(NavigationService::isRouteVisibleInCurrentMode('inventory.fulfillments'))->toBeTrue()
        ->and(NavigationService::isRouteVisibleInCurrentMode('finance.inbox'))->toBeFalse()
        ->and(NavigationService::isRouteVisibleInCurrentMode('finance.transfers'))->toBeFalse()
        ->and(requires_sales_approval())->toBeFalse()
        ->and(requires_finance_approval())->toBeFalse();
});

test('end-to-end team workflow enforces approvals across sales, payables (PO & SPK), and finance inbox', function () {
    $salesStaff = User::factory()->create();
    $salesStaff->assignRole('Staf Sales');

    $salesHead = User::factory()->create();
    $salesHead->assignRole('Kepala Sales');

    $financeHead = User::factory()->create();
    $financeHead->assignRole('Kepala Finance');

    $modeService = app(BusinessModeService::class);
    $defaults = $modeService->ensureSoloDefaults($financeHead->id);
    $modeService->setMode('team');

    foreach ([
        'require_sales_approval',
        'require_finance_approval',
        'require_purchase_approval',
        'require_production_approval',
    ] as $flag) {
        setWorkflowFlag($flag, true);
    }

    $account = FinanceAccount::create([
        'name' => 'Bank BCA Team E2E',
        'type' => 'bank',
        'initial_balance' => 5000000,
        'current_balance' => 5000000,
        'is_active' => true,
    ]);

    $customer = Customer::create([
        'name' => 'PT Pelanggan Team',
        'type' => 'Reguler',
        'phone' => '0812999888',
    ]);

    $vendor = Vendor::create([
        'name' => 'CV Vendor Team',
        'phone' => '0813777666',
    ]);

    $item = Item::create([
        'code' => 'TEAM-FG-01',
        'name' => 'Buffet Kayu Team E2E',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $defaults['type_id'],
        'category_id' => $defaults['category_id'],
        'purchase_price' => 400000,
        'selling_price' => 2000000,
        'is_active' => true,
        'requires_label' => false,
    ]);

    // 1. Kepala Sales approve SO
    $so = SalesOrder::create([
        'so_number' => 'ODM-E2E-TEAM',
        'customer_id' => $customer->id,
        'brand_id' => $defaults['brand_id'],
        'order_date' => now()->format('Y-m-d'),
        'deadline' => now()->addDays(5)->format('Y-m-d'),
        'status' => 'pending_approval',
        'payment_status' => 'unpaid',
        'total_amount' => 2000000,
        'created_by' => $salesStaff->id,
    ]);
    $so->items()->create([
        'item_id' => $item->id,
        'qty' => 1,
        'unit_price' => 2000000,
        'subtotal' => 2000000,
    ]);

    $this->actingAs($salesHead);
    Volt::test('sales-order.approval-modal')
        ->dispatch('open-approval-modal', orderId: $so->id)
        ->call('approve');

    expect($so->fresh()->status)->toBe('processing');

    // 2. Staf Sales catat pembayaran -> status pending (butuh Finance Inbox)
    $this->actingAs($salesStaff);
    Volt::test('sales-order.payment-modal')
        ->dispatch('open-payment-modal', orderId: $so->id)
        ->set('amount', 2000000)
        ->set('finance_account_id', (string) $account->id)
        ->set('payment_date', now()->format('Y-m-d'))
        ->set('payment_method', 'transfer')
        ->set('proof', 'data:image/png;base64,'.base64_encode('proof-bytes'))
        ->call('savePayment')
        ->assertHasNoErrors();

    $pendingPay = SalesPayment::where('sales_order_id', $so->id)->first();
    expect($pendingPay->status)->toBe('pending')
        ->and($so->fresh()->payment_status)->toBe('unpaid');

    // 3. Kepala Finance validasi di Finance Inbox -> SO paid & saldo bertambah
    $this->actingAs($financeHead);
    Volt::test('finance.inbox')
        ->call('approveSales', $pendingPay->id);

    expect($pendingPay->fresh()->status)->toBe('verified')
        ->and($so->fresh()->payment_status)->toBe('paid')
        ->and((float) $account->fresh()->current_balance)->toBe(7000000.0);

    // 4. Kepala Finance review & bayar PO Pembelian & SPK Maklon di Payables
    $po = PurchaseOrder::create([
        'po_number' => 'PO-E2E-TEAM',
        'vendor_id' => $vendor->id,
        'order_date' => now()->format('Y-m-d'),
        'status' => 'pending_approval',
        'total_amount' => 400000,
        'created_by' => $financeHead->id,
    ]);
    $po->items()->create(['item_id' => $item->id, 'quantity' => 1, 'unit_price' => 400000, 'subtotal' => 400000]);

    $spk = PurchaseOrder::create([
        'po_number' => 'GUNJAS-E2E-1',
        'vendor_id' => $vendor->id,
        'order_date' => now()->format('Y-m-d'),
        'status' => 'pending_approval',
        'total_amount' => 300000,
        'created_by' => $financeHead->id,
    ]);
    $spk->items()->create(['item_id' => $item->id, 'quantity' => 1, 'unit_price' => 300000, 'subtotal' => 300000]);

    $wo = ProductionOrder::create([
        'order_number' => 'PROD-E2E-TEAM',
        'item_id' => $item->id,
        'requested_qty' => 1,
        'status' => 'pending_approval',
        'phase_type' => 'finishing',
        'purchase_order_id' => $spk->id,
        'created_by' => $financeHead->id,
    ]);

    Volt::test('finance.payables')
        ->call('openApprovalModal', $po->id)
        ->call('approveSpk')
        ->call('openApprovalModal', $spk->id)
        ->call('approveSpk')
        ->call('openPaymentModal', $po->id)
        ->set('paymentAmount', 400000)
        ->set('paymentDate', now()->format('Y-m-d'))
        ->set('financeAccountId', (string) $account->id)
        ->call('processPayment');

    expect($po->fresh()->status)->toBe('processing')
        ->and($spk->fresh()->status)->toBe('processing')
        ->and($wo->fresh()->status)->toBe('in_production')
        ->and((float) $account->fresh()->current_balance)->toBe(6600000.0);
});

test('warehouse stock transfer, sales return, and purchase return update stock and statuses accurately', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');
    $defaults = app(BusinessModeService::class)->ensureSoloDefaults($admin->id);

    $whFrom = Warehouse::find($defaults['warehouse_id']);
    $whTo = Warehouse::create(['code' => 'WH-E2E-02', 'name' => 'Gudang Cabang E2E', 'address' => 'Jepara']);

    $item = Item::create([
        'code' => 'TR-E2E-01',
        'name' => 'Kursi Lipat E2E',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $defaults['type_id'],
        'category_id' => $defaults['category_id'],
        'purchase_price' => 100000,
        'selling_price' => 250000,
        'is_active' => true,
        'requires_label' => false,
    ]);

    $whFrom->items()->attach($item->id, ['stock' => 10]);

    $this->actingAs($admin);

    // 1. Transfer antar gudang
    Volt::test('item-transfer.transfer-form')
        ->set('from_warehouse_id', (string) $whFrom->id)
        ->set('to_warehouse_id', (string) $whTo->id)
        ->set('transfer_date', now()->format('Y-m-d'))
        ->set('transfer_items', [[
            'item_id' => $item->id,
            'quantity' => 4,
            'available_stock' => 10,
            'item_name' => $item->name,
            'sku' => $item->code,
            'requires_label' => false,
            'labels' => [],
        ]])
        ->call('save')
        ->assertHasNoErrors();

    expect((int) $whFrom->items()->where('item_id', $item->id)->first()->pivot->stock)->toBe(6)
        ->and((int) $whTo->items()->where('item_id', $item->id)->first()->pivot->stock)->toBe(4);

    // 2. Retur Penjualan -> approve -> stok gudang utama bertambah (+2)
    $customer = Customer::create(['name' => 'Customer Retur', 'type' => 'Reguler', 'phone' => '08111']);
    $so = SalesOrder::create([
        'so_number' => 'ODM-RET-01',
        'customer_id' => $customer->id,
        'order_date' => now()->format('Y-m-d'),
        'status' => 'completed',
        'payment_status' => 'paid',
        'total_amount' => 500000,
        'created_by' => $admin->id,
    ]);
    $soItem = $so->items()->create(['item_id' => $item->id, 'qty' => 2, 'unit_price' => 250000, 'subtotal' => 500000]);

    Volt::test('sales-returns.form')
        ->set('sales_order_id', (string) $so->id)
        ->set('return_date', now()->format('Y-m-d'))
        ->set('reason', 'Salah kirim warna')
        ->set('return_items', [
            $soItem->id => ['selected' => true, 'qty' => 2, 'condition' => 'good'],
        ])
        ->call('save')
        ->assertHasNoErrors();

    $salesReturn = SalesReturn::where('sales_order_id', $so->id)->first();
    expect($salesReturn)->not->toBeNull();

    Volt::test('sales-returns.form', ['id' => $salesReturn->id])
        ->call('approve');

    expect($salesReturn->fresh()->status)->toBe('approved')
        ->and($so->fresh()->payment_status)->toBe('refund_pending')
        ->and((int) $whFrom->items()->where('item_id', $item->id)->first()->pivot->stock)->toBe(8);

    // 3. Retur Pembelian -> approve -> stok gudang utama berkurang (-3)
    $vendor = Vendor::create(['name' => 'Vendor Retur', 'phone' => '08222']);
    $po = PurchaseOrder::create([
        'po_number' => 'PO-RET-01',
        'vendor_id' => $vendor->id,
        'order_date' => now()->format('Y-m-d'),
        'status' => 'completed',
        'total_amount' => 300000,
        'created_by' => $admin->id,
    ]);
    $po->items()->create(['item_id' => $item->id, 'quantity' => 3, 'unit_price' => 100000, 'subtotal' => 300000]);

    Volt::test('purchase-returns.form')
        ->set('purchase_order_id', (string) $po->id)
        ->set('return_date', now()->format('Y-m-d'))
        ->set('reason', 'Kayu retak')
        ->set('return_items', [
            $item->id => ['selected' => true, 'qty' => 3, 'condition' => 'damaged'],
        ])
        ->call('save')
        ->assertHasNoErrors();

    $purchaseReturn = PurchaseReturn::where('purchase_order_id', $po->id)->first();
    expect($purchaseReturn)->not->toBeNull();

    Volt::test('purchase-returns.form', ['id' => $purchaseReturn->id])
        ->call('approve');

    expect($purchaseReturn->fresh()->status)->toBe('approved')
        ->and((int) $whFrom->items()->where('item_id', $item->id)->first()->pivot->stock)->toBe(5);
});
