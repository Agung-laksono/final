<?php

use App\Models\Brand;
use App\Models\Setting;
use App\Models\User;
use App\Services\BusinessModeService;
use App\Services\CodeGenerator;
use App\Services\InventoryRequestRoutingService;
use App\Services\NavigationService;
use App\Services\UpdateService;
use App\Services\VoidService;
use Database\Seeders\NavigationItemSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\WorkflowSettingSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Livewire\Volt\Volt;
use Modules\CMS\Models\CmsPost;
use Modules\Finance\Models\FinanceAccount;
use Modules\Inventory\Models\Category;
use Modules\Inventory\Models\InventoryRequest;
use Modules\Inventory\Models\Item;
use Modules\Inventory\Models\ItemLabel;
use Modules\Inventory\Models\Type;
use Modules\Inventory\Models\Unit;
use Modules\Inventory\Models\Warehouse;
use Modules\Production\Models\ProductionOrder;
use Modules\Production\Models\ProductionRecipe;
use Modules\Production\Models\ProductionRecipeItem;
use Modules\Purchase\Models\PurchaseOrder;
use Modules\Purchase\Models\Vendor;
use Modules\Sales\Models\Customer;
use Modules\Sales\Models\SalesOrder;
use Modules\Sales\Models\SalesOrderItem;
use Modules\Sales\Models\SalesPayment;

beforeEach(function () {
    $this->seed([
        RolePermissionSeeder::class,
        WorkflowSettingSeeder::class,
    ]);
    app(BusinessModeService::class)->clearCache();
});

test('default installation mode is solo and ensureSoloDefaults is idempotent', function () {
    $modeService = app(BusinessModeService::class);

    expect(business_mode())->toBe('solo')
        ->and(is_solo_mode())->toBeTrue()
        ->and(is_gradual_mode())->toBeFalse()
        ->and(is_team_mode())->toBeFalse()
        ->and(requires_sales_approval())->toBeFalse()
        ->and(requires_finance_approval())->toBeFalse()
        ->and(requires_production_approval())->toBeFalse();

    $owner = User::factory()->create();
    $first = $modeService->ensureSoloDefaults($owner->id);
    $second = $modeService->ensureSoloDefaults($owner->id);

    expect($first['warehouse_id'])->not->toBeNull()
        ->and($first['brand_id'])->not->toBeNull()
        ->and($first['finance_account_id'])->not->toBeNull()
        ->and($second['warehouse_id'])->toBe($first['warehouse_id'])
        ->and(Warehouse::withoutGlobalScopes()->count())->toBe(1)
        ->and(Brand::count())->toBe(1)
        ->and(FinanceAccount::count())->toBe(1);
});

test('gradual mode delegates only selected areas while keeping others streamlined', function () {
    $modeService = app(BusinessModeService::class);
    $modeService->setMode(BusinessModeService::MODE_GRADUAL);
    $modeService->setAreaDelegated('production', true);
    $modeService->setAreaDelegated('sales', false);

    Setting::updateOrCreate(['key' => 'require_production_approval'], ['value' => '1']);
    Setting::updateOrCreate(['key' => 'require_sales_approval'], ['value' => '1']);
    Cache::forget('workflow_setting_require_production_approval');
    Cache::forget('workflow_setting_require_sales_approval');

    expect(is_gradual_mode())->toBeTrue()
        ->and(is_area_delegated('production'))->toBeTrue()
        ->and(is_area_delegated('sales'))->toBeFalse()
        ->and(requires_production_approval())->toBeTrue()
        ->and(requires_sales_approval())->toBeFalse();
});

test('navigation adapts to solo mode and gradual warehouse delegation', function () {
    expect(NavigationService::isRouteVisibleInCurrentMode('inventory.sales-deliveries'))->toBeFalse()
        ->and(NavigationService::isRouteVisibleInCurrentMode('inventory.dispatch'))->toBeFalse()
        ->and(NavigationService::isRouteVisibleInCurrentMode('finance.inbox'))->toBeFalse()
        ->and(NavigationService::isRouteVisibleInCurrentMode('sales.orders.index'))->toBeTrue()
        ->and(NavigationService::isRouteVisibleInCurrentMode('production.orders'))->toBeTrue();

    $modeService = app(BusinessModeService::class);
    $modeService->setMode(BusinessModeService::MODE_GRADUAL);
    $modeService->setAreaDelegated('warehouse', true);

    expect(NavigationService::isRouteVisibleInCurrentMode('inventory.sales-deliveries'))->toBeTrue()
        ->and(NavigationService::isRouteVisibleInCurrentMode('inventory.production-receipts'))->toBeTrue()
        ->and(NavigationService::isRouteVisibleInCurrentMode('finance.inbox'))->toBeFalse();

    $modeService->setMode(BusinessModeService::MODE_SOLO);
    Setting::updateOrCreate(['key' => 'solo_enable_production'], ['value' => '0']);
    $modeService->clearCache();

    expect(NavigationService::isRouteVisibleInCurrentMode('production.orders'))->toBeFalse();
});

test('solo mode SO deficit routes inline to production and preserves strict barcode tracking on labeled materials', function () {
    $owner = User::factory()->create();
    $owner->assignRole('Super Admin');
    $this->actingAs($owner);

    $defaults = app(BusinessModeService::class)->ensureSoloDefaults($owner->id);

    $rawMaterial = Item::create([
        'code' => 'MAT-KAYU-01',
        'name' => 'Rangka Jati',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $defaults['type_id'],
        'category_id' => $defaults['category_id'],
        'purchase_price' => 500000,
        'selling_price' => 0,
        'is_active' => true,
        'requires_label' => true,
    ]);

    DB::table('item_warehouse')->insert([
        'item_id' => $rawMaterial->id,
        'warehouse_id' => $defaults['warehouse_id'],
        'stock' => 2,
        'allocated_qty' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    ItemLabel::create([
        'item_id' => $rawMaterial->id,
        'label_code' => 'KAYU01',
        'status' => 'in_stock',
        'warehouse_id' => $defaults['warehouse_id'],
    ]);

    $finishedGood = Item::create([
        'code' => 'SOFA-JATI-01',
        'name' => 'Sofa Jati Custom',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $defaults['type_id'],
        'category_id' => $defaults['category_id'],
        'purchase_price' => 1500000,
        'selling_price' => 3000000,
        'is_active' => true,
        'requires_label' => true,
    ]);

    $recipe = ProductionRecipe::create([
        'item_id' => $finishedGood->id,
        'name' => 'Resep Sofa Jati',
        'is_active' => true,
    ]);

    ProductionRecipeItem::create([
        'production_recipe_id' => $recipe->id,
        'item_id' => $rawMaterial->id,
        'qty' => 1,
    ]);

    $customer = Customer::create([
        'name' => 'Budi Santoso',
        'type' => 'Reguler',
        'phone' => '08123456789',
        'city' => 'Surabaya',
        'province' => 'Jawa Timur',
    ]);

    $so = SalesOrder::create([
        'so_number' => 'ODM-TEST-001',
        'customer_id' => $customer->id,
        'order_date' => now()->format('Y-m-d'),
        'status' => 'processing',
        'total_amount' => 3000000,
        'payment_status' => 'unpaid',
        'created_by' => $owner->id,
    ]);

    SalesOrderItem::create([
        'sales_order_id' => $so->id,
        'item_id' => $finishedGood->id,
        'qty' => 1,
        'unit_price' => 3000000,
        'subtotal' => 3000000,
    ]);

    $hasDeficit = $so->checkStockAndCreateInventoryRequests();
    expect($hasDeficit)->toBeTrue();

    $request = InventoryRequest::where('reference_number', 'ODM-TEST-001')->first();
    expect($request)->not->toBeNull();

    $result = app(InventoryRequestRoutingService::class)->routeToProduction(
        requestId: $request->id,
        autoConsumeNonLabeled: true,
        actorId: $owner->id
    );

    // Karena bahan baku memiliki requires_label = true, bahan TIDAK boleh dipotong otomatis tanpa scan barcode!
    expect($result['order'])->not->toBeNull()
        ->and($result['has_labeled_materials'])->toBeTrue()
        ->and($result['auto_consumed'])->toBeFalse()
        ->and($result['order']->status)->toBe('material_fulfillment')
        ->and(ItemLabel::where('label_code', 'KAYU01')->value('status'))->toBe('in_stock');

    $summary = $so->fresh()->getTrackingSummary();
    expect($summary['total_productions'])->toBe(1)
        ->and($summary['active_productions'])->toBe(1);
});

test('non-super-admin finance and production staff are not locked out of shared data or workbench', function () {
    $owner = User::factory()->create();
    $owner->assignRole('Super Admin');
    app(BusinessModeService::class)->ensureSoloDefaults($owner->id);

    $financeStaff = User::factory()->create();
    $financeStaff->assignRole('Staf Finance');

    $this->actingAs($financeStaff);
    expect(FinanceAccount::accessibleBy()->count())->toBe(1);

    $this->get('/dashboard')
        ->assertOk()
        ->assertSee('Meja Kerja:')
        ->assertSee('Ringkasan Keuangan');

    $this->get('/finance/dashboard')->assertOk();

    $prodStaff = User::factory()->create();
    $prodStaff->assignRole('Staf Produksi');

    $unit = Unit::first();
    $type = Type::first();
    $cat = Category::first();
    $item = Item::create([
        'code' => 'MJ-001',
        'name' => 'Meja Makan Jati',
        'unit_id' => $unit->id,
        'type_id' => $type->id,
        'category_id' => $cat->id,
        'purchase_price' => 1000000,
        'selling_price' => 2000000,
        'is_active' => true,
        'requires_label' => true,
    ]);

    ProductionOrder::create([
        'order_number' => 'PROD-0001',
        'item_id' => $item->id,
        'requested_qty' => 2,
        'status' => 'in_production',
        'target_warehouse_id' => null,
        'created_by' => $owner->id,
    ]);

    $this->actingAs($prodStaff);
    expect(ProductionOrder::count())->toBe(1);

    $this->get('/dashboard')
        ->assertOk()
        ->assertSee('Tugas Produksi / SPK Aktif');

    $this->actingAs($owner);
    $this->get('/')->assertRedirect('/dashboard');
    $this->get('/dashboard')
        ->assertOk()
        ->assertSee('Kokpit Operasional');
});

test('all core pages render cleanly in solo mode and enforce finance route permissions', function () {
    $owner = User::factory()->create();
    $owner->assignRole('Super Admin');
    app(BusinessModeService::class)->ensureSoloDefaults($owner->id);

    $this->actingAs($owner);
    $this->get('/settings/workflow')->assertOk()->assertSee('Mode Operasional Usaha');
    $this->get('/settings/users')->assertOk()->assertSee('Tambah');
    $this->get('/sales/orders')->assertOk();
    $this->get('/sales/orders/create')->assertOk();
    $this->get('/production/orders')->assertOk();
    $this->get('/purchase/orders')->assertOk();
    $this->get('/inventory/requests')->assertOk();
    $this->get('/finance/dashboard')->assertOk();

    $salesStaff = User::factory()->create();
    $salesStaff->assignRole('Staf Sales');
    $this->actingAs($salesStaff);
    $this->get('/finance/dashboard')->assertRedirect('/dashboard')->assertSessionHas('error');
    $this->get('/sales/orders')->assertOk();
});

test('non-labeled BOM materials auto-consume in solo mode and quick cash transaction updates account balance', function () {
    $owner = User::factory()->create();
    $owner->assignRole('Super Admin');
    $this->actingAs($owner);

    $defaults = app(BusinessModeService::class)->ensureSoloDefaults($owner->id);

    $material = Item::create([
        'code' => 'BUSA-01',
        'name' => 'Busa Lembaran',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $defaults['type_id'],
        'category_id' => $defaults['category_id'],
        'purchase_price' => 100000,
        'selling_price' => 0,
        'is_active' => true,
        'requires_label' => false,
    ]);

    DB::table('item_warehouse')->insert([
        'item_id' => $material->id,
        'warehouse_id' => $defaults['warehouse_id'],
        'stock' => 10,
        'allocated_qty' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $sofa = Item::create([
        'code' => 'SOFA-STD-01',
        'name' => 'Sofa Standar',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $defaults['type_id'],
        'category_id' => $defaults['category_id'],
        'purchase_price' => 500000,
        'selling_price' => 1200000,
        'is_active' => true,
        'requires_label' => true,
    ]);

    $recipe = ProductionRecipe::create([
        'item_id' => $sofa->id,
        'name' => 'Resep Sofa Standar',
        'is_active' => true,
    ]);

    ProductionRecipeItem::create([
        'production_recipe_id' => $recipe->id,
        'item_id' => $material->id,
        'qty' => 2,
    ]);

    $req = InventoryRequest::create([
        'item_id' => $sofa->id,
        'source_type' => 'sales',
        'reference_number' => 'ODM-TEST-002',
        'requested_qty' => 1,
        'status' => 'draft',
        'created_by' => $owner->id,
    ]);

    $result = app(InventoryRequestRoutingService::class)->routeToProduction(
        requestId: $req->id,
        autoConsumeNonLabeled: true,
        actorId: $owner->id
    );

    expect($result['has_labeled_materials'])->toBeFalse()
        ->and($result['auto_consumed'])->toBeTrue()
        ->and($result['order']->status)->toBe('waiting_vendor')
        ->and((float) DB::table('item_warehouse')->where('item_id', $material->id)->value('stock'))->toBe(8.0);

    // Quick cash transaction test
    Volt::test('finance.quick-transaction-modal')
        ->dispatch('open-quick-transaction-modal', type: 'income')
        ->set('amount', 500000)
        ->set('description', 'Modal awal kas')
        ->call('save')
        ->assertHasNoErrors();

    expect((float) FinanceAccount::find($defaults['finance_account_id'])->current_balance)->toBe(500000.0);
});

test('finish-phase-modal generates barcode labels and adds stock in solo mode without separate QC', function () {
    $owner = User::factory()->create();
    $owner->assignRole('Super Admin');
    $this->actingAs($owner);

    $defaults = app(BusinessModeService::class)->ensureSoloDefaults($owner->id);

    $sofa = Item::create([
        'code' => 'SOFA-FIN-01',
        'name' => 'Sofa L Finishing',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $defaults['type_id'],
        'category_id' => $defaults['category_id'],
        'purchase_price' => 800000,
        'selling_price' => 1800000,
        'is_active' => true,
        'requires_label' => true,
    ]);

    $prod = ProductionOrder::create([
        'order_number' => 'PROD-SOLO-01',
        'item_id' => $sofa->id,
        'requested_qty' => 2,
        'status' => 'in_production',
        'phase_type' => 'finishing',
        'target_warehouse_id' => null,
        'created_by' => $owner->id,
    ]);

    Volt::test('work-order.finish-phase-modal')
        ->dispatch('open-finish-phase-modal', orderId: $prod->id, phase: 'internal')
        ->set('next_action', 'receiving')
        ->set('completed_qty', 2)
        ->call('save')
        ->assertHasNoErrors();

    $prod->refresh();
    expect($prod->status)->toBe('completed')
        ->and((int) $prod->target_warehouse_id)->toBe($defaults['warehouse_id'])
        ->and((float) DB::table('item_warehouse')->where('item_id', $sofa->id)->value('stock'))->toBe(2.0)
        ->and(ItemLabel::where('item_id', $sofa->id)->where('status', 'in_stock')->count())->toBe(2);
});

test('solo mode uses original layout shell with solo-cockpit and disambiguates embedded modals', function () {
    $owner = User::factory()->create();
    $owner->assignRole('Super Admin');
    $this->actingAs($owner);

    $defaults = app(BusinessModeService::class)->ensureSoloDefaults($owner->id);

    $this->get('/dashboard')
        ->assertOk()
        ->assertSee('floating-layout')
        ->assertSee('Kokpit Operasional')
        ->assertSee('Mode Solo (1 Orang)')
        ->assertSee('Pesanan Baru (SO)')
        ->assertSee('Catat Belanja (PO)');

    $this->get('/solo')->assertNotFound();

    Volt::test('dashboard.solo-cockpit')
        ->assertSet('activeTab', 'orders')
        ->set('activeTab', 'production')
        ->assertSee('Tidak ada pekerjaan produksi yang sedang berjalan.')
        ->set('activeTab', 'procurement')
        ->assertSee('Kebutuhan Stok / Bahan Menunggu Tindakan (Opsi A)');

    // Disambiguation: embedded SO, Production, and Purchase modals do not collide on open events
    $item = Item::create([
        'code' => 'SOLO-ITM-01',
        'name' => 'Kursi Solo',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $defaults['type_id'],
        'category_id' => $defaults['category_id'],
        'purchase_price' => 300000,
        'selling_price' => 600000,
        'is_active' => true,
        'requires_label' => false,
    ]);

    $prod = ProductionOrder::create([
        'order_number' => 'PROD-DISAMB-01',
        'item_id' => $item->id,
        'requested_qty' => 1,
        'status' => 'material_fulfillment',
        'created_by' => $owner->id,
    ]);

    $cockpitHtml = Volt::test('dashboard.solo-cockpit')->html();
    expect(substr_count($cockpitHtml, '&quot;open-detail-modal&quot;'))->toBe(1)
        ->and(substr_count($cockpitHtml, '&quot;open-purchase-detail-modal&quot;'))->toBe(1)
        ->and(substr_count($cockpitHtml, '&quot;open-fulfillment-modal&quot;'))->toBe(1)
        ->and(substr_count($cockpitHtml, '&quot;open-prod-fulfillment-modal&quot;'))->toBe(1);

    Volt::test('work-order.fulfillment-modal')
        ->assertSet('show', false)
        ->dispatch('open-prod-fulfillment-modal', orderId: $prod->id)
        ->assertSet('show', true);

    $vendor = Vendor::create([
        'name' => 'Vendor Solo',
        'type' => 'Supplier',
        'phone' => '08111222333',
        'city' => 'Jepara',
        'province' => 'Jawa Tengah',
    ]);

    $po = PurchaseOrder::create([
        'po_number' => 'PEM-SOLO-01',
        'vendor_id' => $vendor->id,
        'order_date' => now()->format('Y-m-d'),
        'status' => 'processing',
        'total_amount' => 300000,
        'created_by' => $owner->id,
    ]);

    Volt::test('order.detail-modal')
        ->assertSet('show', false)
        ->dispatch('open-purchase-detail-modal', orderId: $po->id)
        ->assertSet('show', true);

    // Switching to gradual mode returns to multi-module dashboard shell
    app(BusinessModeService::class)->setMode(BusinessModeService::MODE_GRADUAL);

    $this->get('/dashboard')
        ->assertOk()
        ->assertSee('floating-layout')
        ->assertSee('Kokpit Operasional');
});

test('sales order approval modal displays full order details, stock availability, and saves notes on approve or reject', function () {
    $modeService = app(BusinessModeService::class);
    $modeService->setMode(BusinessModeService::MODE_TEAM);

    $salesStaff = User::factory()->create(['name' => 'Rudi Sales']);
    $salesStaff->assignRole('Staf Sales');

    $salesHead = User::factory()->create(['name' => 'Pak Hendra']);
    $salesHead->assignRole('Kepala Sales');

    $defaults = $modeService->ensureSoloDefaults($salesHead->id);
    $brand = Brand::first();

    $item = Item::create([
        'code' => 'SOFA-APR-01',
        'name' => 'Kursi Teras Jari',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $defaults['type_id'],
        'category_id' => $defaults['category_id'],
        'purchase_price' => 1000000,
        'selling_price' => 1800000,
        'is_active' => true,
        'requires_label' => false,
    ]);

    // Beri stok fisik 1 pcs supaya permintaan 2 pcs memunculkan defisit 1
    DB::table('item_warehouse')->insert([
        'item_id' => $item->id,
        'warehouse_id' => $defaults['warehouse_id'],
        'stock' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $customer = Customer::create([
        'name' => 'Deni Saputra',
        'type' => 'Reguler',
        'phone' => '081234567890',
        'address' => 'Jl. Raya Kudus No. 10',
        'city' => 'Kudus',
        'province' => 'Jawa Tengah',
    ]);

    $so = SalesOrder::create([
        'so_number' => 'ODM-APR-001',
        'customer_id' => $customer->id,
        'brand_id' => $brand?->id,
        'order_date' => now()->format('Y-m-d'),
        'deadline' => now()->addDays(5)->format('Y-m-d'),
        'status' => 'pending_approval',
        'payment_status' => 'partial',
        'packing_fee' => 50000,
        'shipping_fee' => 150000,
        'discount' => 100000,
        'tax' => 25000,
        'total_amount' => 3725000,
        'courier_vendor' => 'Indah Cargo',
        'recipient_name' => 'Ibu Sinta',
        'recipient_phone' => '08561112223',
        'shipping_address' => 'Jl. Pengiriman Khusus No. 99, Semarang',
        'notes' => 'Kirim sebelum jam 4 sore',
        'created_by' => $salesStaff->id,
    ]);

    SalesOrderItem::create([
        'sales_order_id' => $so->id,
        'item_id' => $item->id,
        'qty' => 2,
        'unit_price' => 1800000,
        'subtotal' => 3600000,
        'custom_attributes' => [
            ['key' => 'Finishing', 'value' => 'Natural Jati'],
        ],
        'notes' => 'Bantalan warna krem',
    ]);

    $this->actingAs($salesHead);

    Volt::test('sales-order.approval-modal')
        ->dispatch('open-approval-modal', orderId: $so->id)
        ->assertSet('show', true)
        ->assertSee('ODM-APR-001')
        ->assertSee('Deadline:')
        ->assertSee('Sisa 5 hari')
        ->assertSee('Rudi Sales')
        ->assertSee('Indah Cargo')
        ->assertSee('Ibu Sinta')
        ->assertSee('Jl. Pengiriman Khusus No. 99, Semarang')
        ->assertSee('Kirim sebelum jam 4 sore')
        ->assertSee('Biaya Packing')
        ->assertSee('Ongkos Kirim')
        ->assertSee('Pajak / PPN')
        ->assertSee('Diskon')
        ->assertSee('Finishing:')
        ->assertSee('Natural Jati')
        ->assertSee('Bantalan warna krem')
        ->assertSee('Stok Fisik:')
        ->assertSee('Defisit 1')
        ->set('notes', 'Prioritas minggu ini')
        ->call('approve')
        ->assertSet('show', false);

    $so->refresh();
    expect($so->status)->toBe('processing')
        ->and($so->notes)->toContain('Kirim sebelum jam 4 sore')
        ->and($so->notes)->toContain('(Disetujui)]: Prioritas minggu ini')
        ->and(InventoryRequest::where('reference_number', 'ODM-APR-001')->value('requested_qty'))->toBe(1);

    $rejectedSo = SalesOrder::create([
        'so_number' => 'ODM-APR-002',
        'customer_id' => $customer->id,
        'order_date' => now()->format('Y-m-d'),
        'status' => 'pending_approval',
        'payment_status' => 'unpaid',
        'total_amount' => 1800000,
        'created_by' => $salesStaff->id,
    ]);

    Volt::test('sales-order.approval-modal')
        ->dispatch('open-approval-modal', orderId: $rejectedSo->id)
        ->assertSet('showRejectConfirm', false)
        ->set('showRejectConfirm', true)
        ->assertSee('Konfirmasi Penolakan Pesanan')
        ->set('notes', 'Margin terlalu tipis')
        ->call('reject')
        ->assertSet('showRejectConfirm', false)
        ->assertSet('show', false);

    $rejectedSo->refresh();
    expect($rejectedSo->status)->toBe('rejected')
        ->and($rejectedSo->notes)->toContain('(Ditolak)]: Margin terlalu tipis');
});

test('cancelled, rejected, and voided sales orders appear in Dibatalkan column and can be restored from detail modal', function () {
    $modeService = app(BusinessModeService::class);
    $modeService->setMode(BusinessModeService::MODE_TEAM);

    $salesHead = User::factory()->create(['name' => 'Kepala Sales Restore']);
    $salesHead->assignRole('Kepala Sales');
    $defaults = $modeService->ensureSoloDefaults($salesHead->id);

    $item = Item::create([
        'code' => 'RST-ITM-01',
        'name' => 'Lemari Jati 3 Pintu',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $defaults['type_id'],
        'category_id' => $defaults['category_id'],
        'purchase_price' => 1500000,
        'selling_price' => 3000000,
        'is_active' => true,
        'requires_label' => false,
    ]);

    $customer = Customer::create([
        'name' => 'Andi Restore',
        'type' => 'Reguler',
        'phone' => '081999888777',
        'city' => 'Jepara',
        'province' => 'Jawa Tengah',
        'deposit_balance' => 0,
    ]);

    $rejectedSo = SalesOrder::create([
        'so_number' => 'ODM-RST-REJ',
        'customer_id' => $customer->id,
        'order_date' => now()->format('Y-m-d'),
        'status' => 'rejected',
        'payment_status' => 'unpaid',
        'total_amount' => 3000000,
        'created_by' => $salesHead->id,
    ]);

    $voidSo = SalesOrder::create([
        'so_number' => 'ODM-RST-VOID',
        'customer_id' => $customer->id,
        'order_date' => now()->format('Y-m-d'),
        'status' => 'processing',
        'payment_status' => 'partial',
        'total_amount' => 3000000,
        'created_by' => $salesHead->id,
    ]);

    SalesOrderItem::create([
        'sales_order_id' => $voidSo->id,
        'item_id' => $item->id,
        'qty' => 1,
        'unit_price' => 3000000,
        'subtotal' => 3000000,
    ]);

    SalesPayment::create([
        'sales_order_id' => $voidSo->id,
        'amount' => 500000,
        'payment_date' => now()->format('Y-m-d'),
        'payment_method' => 'transfer',
        'status' => 'verified',
        'created_by' => $salesHead->id,
    ]);

    $spk = ProductionOrder::create([
        'order_number' => 'PROD-RST-01',
        'item_id' => $item->id,
        'requested_qty' => 1,
        'status' => 'material_fulfillment',
        'notes' => 'SPK untuk SO '.$voidSo->so_number,
        'created_by' => $salesHead->id,
    ]);

    app(VoidService::class)->voidSalesOrder($voidSo, 'store_credit', 'void');

    expect($voidSo->fresh()->status)->toBe('void')
        ->and($spk->fresh()->status)->toBe('void')
        ->and((float) $customer->fresh()->deposit_balance)->toBe(500000.0);

    $this->actingAs($salesHead);

    // Keduanya muncul di Kanban Dibatalkan (Void)
    Volt::test('sales-order.index')
        ->assertSee('ODM-RST-REJ')
        ->assertSee('ODM-RST-VOID');

    // Pulihkan SO yang ditolak ke Menunggu Persetujuan via detail-modal (menu titik 3)
    Volt::test('sales-order.detail-modal')
        ->dispatch('open-detail-modal', orderId: $rejectedSo->id)
        ->assertSee('Pulihkan (Restore)')
        ->call('openRestoreModal')
        ->assertSet('showRestoreModal', true)
        ->set('restoreTargetStatus', 'pending_approval')
        ->set('restoreNotes', 'Harga sudah dinegosiasi ulang')
        ->call('restoreOrder')
        ->assertSet('showRestoreModal', false)
        ->assertSet('show', false);

    expect($rejectedSo->fresh()->status)->toBe('pending_approval')
        ->and($rejectedSo->fresh()->notes)->toContain('Restore dari rejected → pending_approval')
        ->and($rejectedSo->fresh()->notes)->toContain('Harga sudah dinegosiasi ulang');

    // Pulihkan SO yang di-void ke Diproses Gudang beserta reversal deposit & SPK
    Volt::test('sales-order.detail-modal')
        ->dispatch('open-detail-modal', orderId: $voidSo->id)
        ->call('openRestoreModal')
        ->assertSet('showRestoreModal', true)
        ->set('restoreTargetStatus', 'processing')
        ->set('restoreReverseCredit', true)
        ->set('restoreVoidedSpk', true)
        ->call('restoreOrder')
        ->assertSet('showRestoreModal', false)
        ->assertSet('show', false);

    expect($voidSo->fresh()->status)->toBe('processing')
        ->and($spk->fresh()->status)->toBe('material_fulfillment')
        ->and((float) $customer->fresh()->deposit_balance)->toBe(0.0)
        // Karena SPK dipulihkan kembali ke material_fulfillment, ATP sudah mencukupi sehingga tidak membuat request ganda
        ->and(InventoryRequest::where('reference_number', 'ODM-RST-VOID')->exists())->toBeFalse();
});

test('sales order modals and payment recalculation strictly separate verified, pending, and rejected payments', function () {
    $modeService = app(BusinessModeService::class);
    $modeService->setMode(BusinessModeService::MODE_TEAM);

    $salesHead = User::factory()->create(['name' => 'Kepala Sales Verifikasi']);
    $salesHead->assignRole('Kepala Sales');
    $defaults = $modeService->ensureSoloDefaults($salesHead->id);

    $customer = Customer::create([
        'name' => 'Deni Saputra',
        'type' => 'Reguler',
        'phone' => '081346467695',
        'city' => 'Jepara',
        'province' => 'Jawa Tengah',
    ]);

    $so = SalesOrder::create([
        'so_number' => 'ODM-PAY-001',
        'customer_id' => $customer->id,
        'order_date' => now()->format('Y-m-d'),
        'status' => 'pending_approval',
        'payment_status' => 'unpaid',
        'total_amount' => 3500000,
        'created_by' => $salesHead->id,
    ]);

    SalesPayment::create([
        'sales_order_id' => $so->id,
        'amount' => 1000000,
        'payment_date' => now()->format('Y-m-d'),
        'payment_method' => 'transfer',
        'finance_account_id' => $defaults['finance_account_id'],
        'status' => 'pending',
        'created_by' => $salesHead->id,
    ]);

    SalesPayment::create([
        'sales_order_id' => $so->id,
        'amount' => 500000,
        'payment_date' => now()->format('Y-m-d'),
        'payment_method' => 'transfer',
        'finance_account_id' => $defaults['finance_account_id'],
        'status' => 'rejected',
        'rejection_reason' => 'Bukti buram',
        'created_by' => $salesHead->id,
    ]);

    $so->recalculatePaymentStatus();
    $summary = $so->fresh()->getPaymentSummary();

    expect($so->fresh()->payment_status)->toBe('unpaid')
        ->and($summary['verified'])->toBe(0.0)
        ->and($summary['pending'])->toBe(1000000.0)
        ->and($summary['rejected'])->toBe(500000.0)
        ->and($summary['remaining_verified'])->toBe(3500000.0)
        ->and($summary['remaining_after_pending'])->toBe(2500000.0)
        ->and($summary['effective_status'])->toBe('unpaid');

    $this->actingAs($salesHead);

    Volt::test('sales-order.approval-modal')
        ->dispatch('open-approval-modal', orderId: $so->id)
        ->assertSee('BELUM BAYAR')
        ->assertSee('PENDING VERIFIKASI')
        ->assertSee('Telah Dibayar (Tervalidasi)')
        ->assertSee('Menunggu Verifikasi Finance')
        ->assertSee('Rp 1.000.000')
        ->assertSee('Sisa Tagihan (Belum Tervalidasi)')
        ->assertSee('Rp 3.500.000')
        ->assertSee('Estimasi Sisa Jika Diverifikasi')
        ->assertSee('Rp 2.500.000')
        ->assertSee('Pending Verifikasi')
        ->assertSee('Bukti buram');

    Volt::test('sales-order.detail-modal')
        ->dispatch('open-detail-modal', orderId: $so->id)
        ->assertSee('BELUM BAYAR')
        ->assertSee('PENDING VERIFIKASI')
        ->assertSee('Tervalidasi:')
        ->assertSee('Menunggu Verifikasi:')
        ->assertSee('Rp 1.000.000')
        ->assertSee('Rp 3.500.000')
        ->assertSee('1 Pending Verifikasi');

    // Jika pembayaran 1.500.000 diverifikasi Finance, status berubah menjadi partial dan sisa tervalidasi menjadi 2.000.000
    SalesPayment::create([
        'sales_order_id' => $so->id,
        'amount' => 1500000,
        'payment_date' => now()->format('Y-m-d'),
        'payment_method' => 'transfer',
        'finance_account_id' => $defaults['finance_account_id'],
        'status' => 'verified',
        'verified_by' => $salesHead->id,
        'verified_at' => now(),
        'created_by' => $salesHead->id,
    ]);

    $so->recalculatePaymentStatus();
    $updatedSummary = $so->fresh()->getPaymentSummary();

    expect($so->fresh()->payment_status)->toBe('partial')
        ->and($updatedSummary['verified'])->toBe(1500000.0)
        ->and($updatedSummary['pending'])->toBe(1000000.0)
        ->and($updatedSummary['remaining_verified'])->toBe(2000000.0)
        ->and($updatedSummary['remaining_after_pending'])->toBe(1000000.0)
        ->and($updatedSummary['effective_status'])->toBe('partial');
});

test('sales order detail modal shows inline procurement and fulfillment only in solo mode and hides them in team mode', function () {
    $modeService = app(BusinessModeService::class);
    $owner = User::factory()->create(['name' => 'Owner Mode Test']);
    $owner->assignRole('Super Admin');
    $defaults = $modeService->ensureSoloDefaults($owner->id);

    $item = Item::create([
        'code' => 'MODE-ITM-01',
        'name' => 'Busa Dudukan',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $defaults['type_id'],
        'category_id' => $defaults['category_id'],
        'purchase_price' => 300000,
        'selling_price' => 600000,
        'is_active' => true,
        'requires_label' => false,
    ]);

    $customer = Customer::create([
        'name' => 'Erma Test',
        'type' => 'Reguler',
        'phone' => '081237556676',
        'city' => 'Pati',
        'province' => 'Jawa Tengah',
    ]);

    $so = SalesOrder::create([
        'so_number' => 'ODM-MODE-01',
        'customer_id' => $customer->id,
        'order_date' => now()->format('Y-m-d'),
        'status' => 'processing',
        'payment_status' => 'unpaid',
        'total_amount' => 600000,
        'created_by' => $owner->id,
    ]);

    SalesOrderItem::create([
        'sales_order_id' => $so->id,
        'item_id' => $item->id,
        'qty' => 1,
        'unit_price' => 600000,
        'subtotal' => 600000,
    ]);

    $req = InventoryRequest::create([
        'item_id' => $item->id,
        'source_type' => 'sales',
        'reference_number' => $so->so_number,
        'requested_qty' => 1,
        'status' => 'draft',
        'created_by' => $owner->id,
    ]);

    $this->actingAs($owner);

    // 1. Mode Solo: tombol Opsi A (Buat Produksi / Buat PO Belanja) dan Siapkan Barang / Scan ID tampil
    $modeService->setMode(BusinessModeService::MODE_SOLO);

    Volt::test('sales-order.detail-modal')
        ->dispatch('open-detail-modal', orderId: $so->id)
        ->assertSee('Pilih Tindak Lanjut (Opsi A)')
        ->assertSee('Buat Produksi')
        ->assertSee('Buat PO Belanja')
        ->assertSee('Siapkan Barang / Scan ID');

    // 2. Switch ke Mode Team: shortcut Solo hilang, berubah menjadi info Menunggu Tindak Lanjut Tim Gudang / PPIC
    $modeService->setMode(BusinessModeService::MODE_TEAM);

    Volt::test('sales-order.detail-modal')
        ->dispatch('open-detail-modal', orderId: $so->id)
        ->assertDontSee('Pilih Tindak Lanjut (Opsi A)')
        ->assertDontSee('Buat Produksi')
        ->assertDontSee('Buat PO Belanja')
        ->assertDontSee('Siapkan Barang / Scan ID')
        ->assertSee('Menunggu Tindak Lanjut Tim Gudang / PPIC')
        ->assertSee('Antrean PPIC (DRAFT)')
        ->call('inlineRouteToPurchase', $req->id)
        ->assertForbidden();
});

test('CodeGenerator avoids duplicate production order numbers when suffixed codes exist', function () {
    $owner = User::factory()->create();
    $owner->assignRole('Super Admin');
    $defaults = app(BusinessModeService::class)->ensureSoloDefaults($owner->id);

    $item = Item::create([
        'code' => 'CG-PROD-01',
        'name' => 'Sketsel Kaligrafi Test',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $defaults['type_id'],
        'category_id' => $defaults['category_id'],
        'purchase_price' => 500000,
        'selling_price' => 1700000,
        'is_active' => true,
        'requires_label' => false,
    ]);

    foreach (['PROD-0001-A', 'PROD-0002-A', 'PROD-0003'] as $code) {
        ProductionOrder::create([
            'order_number' => $code,
            'item_id' => $item->id,
            'requested_qty' => 1,
            'status' => 'waiting_material',
            'created_by' => $owner->id,
        ]);
    }

    expect(CodeGenerator::generateNextCode(ProductionOrder::class, 'order_number', 'PROD-'))
        ->toBe('PROD-0004');

    $req = InventoryRequest::create([
        'item_id' => $item->id,
        'source_type' => 'sales',
        'reference_number' => 'ODM-CG-01',
        'requested_qty' => 1,
        'status' => 'review',
        'created_by' => $owner->id,
    ]);

    $result = app(InventoryRequestRoutingService::class)->routeToProduction(
        requestId: $req->id,
        targetQty: 1,
        notes: 'Uji terbit WO',
        autoConsumeNonLabeled: false,
        actorId: $owner->id
    );

    expect($result['order'])->not->toBeNull()
        ->and($result['order']->order_number)->toBe('PROD-0004')
        ->and($req->fresh()->status)->toBe('routed');
});

test('visual BOM recipe modal computes HPP, margin, buildable capacity, supports cloning/stepping, and allows Kepala Gudang to save', function () {
    $owner = User::factory()->create();
    $owner->assignRole('Super Admin');
    $defaults = app(BusinessModeService::class)->ensureSoloDefaults($owner->id);

    $warehouseHead = User::factory()->create(['name' => 'Kepala Gudang BOM']);
    $warehouseHead->assignRole('Kepala Gudang');

    $finishedA = Item::create([
        'code' => 'BOM-FG-01',
        'alias' => 'KURSI TERAS',
        'name' => 'Kursi Teras Tamu Jari',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $defaults['type_id'],
        'category_id' => $defaults['category_id'],
        'purchase_price' => 0,
        'selling_price' => 1800000,
        'is_active' => true,
        'requires_label' => false,
    ]);

    $finishedB = Item::create([
        'code' => 'BOM-FG-02',
        'name' => 'Kursi Teras Model B',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $defaults['type_id'],
        'category_id' => $defaults['category_id'],
        'purchase_price' => 0,
        'selling_price' => 2000000,
        'is_active' => true,
        'requires_label' => false,
    ]);

    $rawWood = Item::create([
        'code' => 'BOM-RM-01',
        'name' => 'Rangka Kayu Jati',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $defaults['type_id'],
        'category_id' => $defaults['category_id'],
        'purchase_price' => 400000,
        'selling_price' => 0,
        'is_active' => true,
        'requires_label' => true,
    ]);

    $rawFoam = Item::create([
        'code' => 'BOM-RM-02',
        'name' => 'Busa Jok',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $defaults['type_id'],
        'category_id' => $defaults['category_id'],
        'purchase_price' => 100000,
        'selling_price' => 0,
        'is_active' => true,
        'requires_label' => false,
    ]);

    // Rangka Kayu Jati punya stok 6 (ATP 6), Busa Jok stok 3 (ATP 3)
    DB::table('item_warehouse')->insert([
        [
            'item_id' => $rawWood->id,
            'warehouse_id' => $defaults['warehouse_id'],
            'stock' => 6,
            'allocated_qty' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'item_id' => $rawFoam->id,
            'warehouse_id' => $defaults['warehouse_id'],
            'stock' => 3,
            'allocated_qty' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);

    $this->actingAs($warehouseHead);

    // Tambah bahan ke Kursi Teras A, cek kalkulasi HPP (2*400k + 1*100k = 900k), margin (900k), & max buildable = 3 unit (karena kayu 6/2=3, busa 3/1=3)
    Volt::test('recipe.form-modal')
        ->dispatch('open-recipe-modal', itemId: $finishedA->id)
        ->assertSet('show', true)
        ->assertSee('KURSI TERAS')
        ->assertSee('Rp 1.800.000')
        // Self-reference ditolak
        ->call('addMaterialToRecipe', $finishedA->id, $finishedA->code, $finishedA->name, 'pcs', null)
        ->assertCount('materials', 0)
        // Tambah Rangka Kayu Jati lalu increment qty ke 2
        ->call('addMaterialToRecipe', $rawWood->id, $rawWood->code, $rawWood->name, 'pcs', null)
        ->call('incrementQty', 0)
        ->call('addMaterialToRecipe', $rawFoam->id, $rawFoam->code, $rawFoam->name, 'pcs', null)
        ->assertSee('Rp 900.000')
        ->assertSee('Siap Rakit 3')
        ->assertSee('Wajib Scan ID')
        ->call('save')
        ->assertSet('show', false);

    $recipeA = ProductionRecipe::with('items')->where('item_id', $finishedA->id)->first();
    expect($recipeA)->not->toBeNull()
        ->and($recipeA->items)->toHaveCount(2);

    // Uji salin resep dari Kursi Teras A ke Kursi Teras B
    Volt::test('recipe.form-modal')
        ->dispatch('open-recipe-modal', itemId: $finishedB->id)
        ->set('cloneRecipeId', $recipeA->id)
        ->call('applyTemplateRecipe')
        ->assertCount('materials', 2)
        ->call('save')
        ->assertSet('show', false);

    expect(ProductionRecipe::where('item_id', $finishedB->id)->exists())->toBeTrue();
});

test('custom BOM modal aligns with ATP indicators, HPP summary, stepper controls, and atomic WO creation', function () {
    $owner = User::factory()->create();
    $owner->assignRole('Super Admin');
    $defaults = app(BusinessModeService::class)->ensureSoloDefaults($owner->id);

    $product = Item::create([
        'code' => 'CBOM-FG-01',
        'name' => 'Meja Custom Jati',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $defaults['type_id'],
        'category_id' => $defaults['category_id'],
        'purchase_price' => 0,
        'selling_price' => 2500000,
        'is_active' => true,
        'requires_label' => false,
    ]);

    $rawBoard = Item::create([
        'code' => 'CBOM-RM-01',
        'name' => 'Papan Jati 200cm',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $defaults['type_id'],
        'category_id' => $defaults['category_id'],
        'purchase_price' => 300000,
        'selling_price' => 0,
        'is_active' => true,
        'requires_label' => false,
    ]);

    DB::table('item_warehouse')->insert([
        'item_id' => $rawBoard->id,
        'warehouse_id' => $defaults['warehouse_id'],
        'stock' => 2,
        'allocated_qty' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $req = InventoryRequest::create([
        'item_id' => $product->id,
        'source_type' => 'sales',
        'reference_number' => 'ODM-CBOM-01',
        'requested_qty' => 2,
        'notes' => '[CUSTOM] Ukuran 200cm',
        'status' => 'review',
        'created_by' => $owner->id,
    ]);

    $this->actingAs($owner);

    // Qty per unit = 2 papan -> untuk 2x batch butuh 4 papan, ATP = 2, defisit = 2
    Volt::test('request.custom-bom-modal')
        ->dispatch('open-custom-bom-modal', requestId: $req->id, qty: 2)
        ->assertSet('show', true)
        ->call('addItem', $rawBoard->id, $rawBoard->name, 'pcs', null)
        ->call('incrementQty', 0)
        ->assertSee('HPP/Unit: Rp 600.000')
        ->assertSee('Batch (2x): Rp 1.200.000')
        ->assertSee('1 Bahan Defisit')
        ->call('saveAndRoute')
        ->assertSet('show', false);

    $wo = ProductionOrder::where('reference_number', 'ODM-CBOM-01')->first();
    $deficitReq = InventoryRequest::where('reference_number', $wo->order_number)->first();

    expect($wo)->not->toBeNull()
        ->and($wo->status)->toBe('waiting_material')
        ->and($req->fresh()->status)->toBe('routed')
        ->and($deficitReq)->not->toBeNull()
        ->and((int) $deficitReq->requested_qty)->toBe(2);
});

test('gallery modal defaults to Bahan Baku Utama for BOM materials and syncs unselected items', function () {
    $owner = User::factory()->create();
    $owner->assignRole('Super Admin');
    $defaults = app(BusinessModeService::class)->ensureSoloDefaults($owner->id);

    $typeProduct = Type::where('name', 'like', '%produk jadi%')->first() ?? Type::firstOrCreate(['name' => 'Produk Jadi']);
    $typeRaw = Type::where('name', 'like', '%bahan baku utama%')->first() ?? Type::firstOrCreate(['name' => 'Bahan Baku Utama']);

    $finished = Item::create([
        'code' => 'GAL-FG-01',
        'alias' => 'KURSI TERAS',
        'name' => 'Kursi Teras Tamu Jari Lengkap',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $typeProduct->id,
        'category_id' => $defaults['category_id'],
        'purchase_price' => 0,
        'selling_price' => 1800000,
        'is_active' => true,
        'requires_label' => false,
    ]);

    $raw = Item::create([
        'code' => 'GAL-RM-01',
        'alias' => 'JENDELA',
        'name' => 'Jendela L100xT150 Kayu Jati Panjang',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $typeRaw->id,
        'category_id' => $defaults['category_id'],
        'purchase_price' => 1100000,
        'selling_price' => 0,
        'is_active' => true,
        'requires_label' => true,
    ]);

    $this->actingAs($owner);

    // 1. Opening gallery with production_material defaults to Bahan Baku Utama type
    Volt::test('global.item-gallery-modal')
        ->dispatch('open-gallery', context: 'production_material')
        ->assertSet('typeId', $typeRaw->id)
        ->assertSee('Cari dan pilih bahan baku utama untuk komposisi BOM.')
        ->dispatch('open-gallery', context: 'production_product')
        ->assertSet('typeId', $typeProduct->id);

    // 2. Removing material or receiving gallery-unselect-item removes item & dispatches synced list
    Volt::test('recipe.form-modal')
        ->dispatch('open-recipe-modal', itemId: $finished->id)
        ->call('addMaterialToRecipe', $raw->id, $raw->code, $raw->name, 'Pieces', null)
        ->assertCount('materials', 1)
        ->assertSee('Jendela L100xT150 Kayu Jati Panjang')
        ->assertDispatched('update-request-items', fn ($event, $params) => count($params['items'] ?? []) === 1 && ($params['items'][0]['item_id'] ?? null) === $raw->id)
        ->dispatch('gallery-unselect-item', item_id: $raw->id)
        ->assertCount('materials', 0)
        ->assertDispatched('update-request-items', fn ($event, $params) => count($params['items'] ?? []) === 0);
});

test('inventory requests kanban handles null item type safely and deleting a type reassigns items to Bahan Baku Utama', function () {
    $owner = User::factory()->create();
    $owner->assignRole('Super Admin');
    $defaults = app(BusinessModeService::class)->ensureSoloDefaults($owner->id);

    $typeRaw = Type::where('name', 'like', '%bahan baku utama%')->first() ?? Type::firstOrCreate(['name' => 'Bahan Baku Utama']);
    $extraType = Type::create(['name' => 'Bahan']);

    $orphanItem = Item::create([
        'code' => 'TYPE-NULL-01',
        'name' => 'Kaca Meja Tanpa Tipe',
        'unit_id' => $defaults['unit_id'],
        'type_id' => null,
        'category_id' => $defaults['category_id'],
        'purchase_price' => 100000,
        'selling_price' => 0,
        'is_active' => true,
        'requires_label' => false,
    ]);

    $extraItem = Item::create([
        'code' => 'TYPE-DEL-01',
        'name' => 'Aksesoris Bahan',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $extraType->id,
        'category_id' => $defaults['category_id'],
        'purchase_price' => 50000,
        'selling_price' => 0,
        'is_active' => true,
        'requires_label' => false,
    ]);

    InventoryRequest::create([
        'item_id' => $orphanItem->id,
        'source_type' => 'sales',
        'reference_number' => 'ODM-NULLTYPE-01',
        'requested_qty' => 1,
        'status' => 'review',
        'created_by' => $owner->id,
    ]);

    $this->actingAs($owner);

    $this->get('/inventory/requests')
        ->assertOk()
        ->assertSee('Kaca Meja Tanpa Tipe')
        ->assertSee('Belum Bertipe');

    Volt::test('global.item-form-modal')
        ->set('type_id', $extraType->id)
        ->call('deleteType');

    expect($extraItem->fresh()->type_id)->toBe($typeRaw->id)
        ->and(Type::find($extraType->id))->toBeNull();
});

test('visual request kanban displays SO customer/deadline, BOM readiness, filters by type, and confirms reject', function () {
    $owner = User::factory()->create();
    $owner->assignRole('Super Admin');
    $defaults = app(BusinessModeService::class)->ensureSoloDefaults($owner->id);

    $typeProduct = Type::where('name', 'like', '%produk jadi%')->first() ?? Type::firstOrCreate(['name' => 'Produk jadi']);
    $typeRaw = Type::where('name', 'like', '%bahan baku utama%')->first() ?? Type::firstOrCreate(['name' => 'Bahan Baku Utama']);

    $fgWithBom = Item::create([
        'code' => 'VK-FG-01',
        'name' => 'Kursi Tamu Jati Visual',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $typeProduct->id,
        'category_id' => $defaults['category_id'],
        'purchase_price' => 0,
        'selling_price' => 2500000,
        'is_active' => true,
        'requires_label' => false,
    ]);

    $rawMat = Item::create([
        'code' => 'VK-RM-01',
        'name' => 'Kayu Jati Perhutani',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $typeRaw->id,
        'category_id' => $defaults['category_id'],
        'purchase_price' => 500000,
        'selling_price' => 0,
        'is_active' => true,
        'requires_label' => false,
    ]);

    $recipe = ProductionRecipe::create([
        'item_id' => $fgWithBom->id,
        'is_active' => true,
    ]);
    ProductionRecipeItem::create([
        'production_recipe_id' => $recipe->id,
        'item_id' => $rawMat->id,
        'qty' => 2,
    ]);

    $customer = Customer::create([
        'name' => 'Pelanggan Visual Priority',
        'type' => 'Reguler',
        'phone' => '08123456789',
        'city' => 'Semarang',
        'province' => 'Jawa Tengah',
    ]);

    SalesOrder::create([
        'so_number' => 'ODM-VIS-01',
        'customer_id' => $customer->id,
        'order_date' => now()->format('Y-m-d'),
        'deadline' => now()->addDays(2)->format('Y-m-d'),
        'status' => 'processing',
        'payment_status' => 'unpaid',
        'total_amount' => 2500000,
        'created_by' => $owner->id,
    ]);

    $reqFg = InventoryRequest::create([
        'item_id' => $fgWithBom->id,
        'source_type' => 'sales',
        'reference_number' => 'ODM-VIS-01',
        'requested_qty' => 1,
        'notes' => 'Defisit stok untuk pesanan pelanggan (ATP: 0, Dipesan: 1)',
        'status' => 'review',
        'created_by' => $owner->id,
    ]);

    $reqRm = InventoryRequest::create([
        'item_id' => $rawMat->id,
        'source_type' => 'production',
        'reference_number' => 'PROD-VIS-01',
        'requested_qty' => 2,
        'notes' => 'Auto-Generated: Defisit bahan baku untuk PROD-VIS-01 (Produksi Kursi Tamu Jati Visual). Butuh: 2, ATP: 0.',
        'status' => 'draft',
        'created_by' => $owner->id,
    ]);

    $this->actingAs($owner);

    Volt::test('request.kanban')
        ->assertSee('Kursi Tamu Jati Visual')
        ->assertSee('Pelanggan Visual Priority')
        ->assertSee('Sisa 2h')
        ->assertSee('BOM: 1 bahan')
        ->assertSee('Kesiapan Stok & Jalur Masuk', false)
        ->assertSee('Kayu Jati Perhutani')
        ->assertSee('Untuk produksi:')
        ->call('setTypeFilter', 'produk_jadi')
        ->assertSee('ODM-VIS-01')
        ->assertSee('Kursi Tamu Jati Visual')
        ->assertDontSee('PROD-VIS-01')
        ->assertDontSee('Untuk produksi:')
        ->call('setTypeFilter', 'bahan_baku')
        ->assertSee('PROD-VIS-01')
        ->assertSee('Kayu Jati Perhutani')
        ->assertDontSee('ODM-VIS-01')
        ->assertDontSee('Pelanggan Visual Priority')
        ->call('setTypeFilter', 'all')
        ->call('confirmReject', $reqRm->id)
        ->assertSet('rejectTargetId', $reqRm->id)
        ->call('executeReject');

    expect($reqRm->fresh()->status)->toBe('rejected')
        ->and($reqFg->fresh()->status)->toBe('review');

    Volt::test('recipe.form-modal')
        ->dispatch('open-recipe-modal', ['itemId' => $fgWithBom->id, 'lockTarget' => true])
        ->assertDontSee('>Ganti<', false)
        ->dispatch('open-recipe-modal', ['itemId' => $fgWithBom->id])
        ->assertSee('>Ganti<', false);
});

test('finance payables approval modal distinguishes purchase PO from production SPK', function () {
    $owner = User::factory()->create();
    $owner->assignRole('Super Admin');
    $defaults = app(BusinessModeService::class)->ensureSoloDefaults($owner->id);

    $unitSet = Unit::firstOrCreate(['name' => 'Set']);
    $itemKayu = Item::create([
        'code' => 'FIN-RM-01',
        'name' => 'Papan Kayu Jati',
        'unit_id' => $unitSet->id,
        'type_id' => $defaults['type_id'],
        'category_id' => $defaults['category_id'],
        'purchase_price' => 250000,
        'selling_price' => 0,
        'is_active' => true,
        'requires_label' => false,
    ]);

    $itemKursi = Item::create([
        'code' => 'FIN-FG-01',
        'name' => 'Kursi Ukiran Jati',
        'unit_id' => $unitSet->id,
        'type_id' => $defaults['type_id'],
        'category_id' => $defaults['category_id'],
        'purchase_price' => 0,
        'selling_price' => 1500000,
        'is_active' => true,
        'requires_label' => false,
    ]);

    $supplier = Vendor::create([
        'name' => 'CV Timber Supplier',
        'phone' => '0811111111',
    ]);

    $pengrajin = Vendor::create([
        'name' => 'Bengkel Ukir Jepara',
        'phone' => '0822222222',
    ]);

    $purchasePo = PurchaseOrder::create([
        'po_number' => 'PO-REV-001',
        'vendor_id' => $supplier->id,
        'order_date' => now()->format('Y-m-d'),
        'expected_delivery_date' => now()->addDays(3)->format('Y-m-d'),
        'status' => 'pending_approval',
        'shipping_fee' => 50000,
        'discount' => 10000,
        'tax' => 15000,
        'total_amount' => 555000,
        'notes' => 'Beli kayu kering oven',
        'created_by' => $owner->id,
    ]);
    $purchasePo->items()->create([
        'item_id' => $itemKayu->id,
        'quantity' => 2,
        'unit_price' => 250000,
        'subtotal' => 500000,
    ]);

    $spkPo = PurchaseOrder::create([
        'po_number' => 'GUNJAS-0099',
        'vendor_id' => $pengrajin->id,
        'order_date' => now()->format('Y-m-d'),
        'expected_delivery_date' => now()->addDays(5)->format('Y-m-d'),
        'status' => 'pending_approval',
        'total_amount' => 300000,
        'notes' => 'Jasa ukir & amplas halus',
        'created_by' => $owner->id,
    ]);
    $spkPo->items()->create([
        'item_id' => $itemKursi->id,
        'quantity' => 1,
        'unit_price' => 300000,
        'subtotal' => 300000,
    ]);

    $prodOrder = ProductionOrder::create([
        'order_number' => 'PROD-REV-01',
        'item_id' => $itemKursi->id,
        'requested_qty' => 1,
        'status' => 'pending_approval',
        'phase_type' => 'finishing',
        'vendor_cost' => 300000,
        'purchase_order_id' => $spkPo->id,
        'created_by' => $owner->id,
    ]);

    $this->actingAs($owner);

    $component = Volt::test('finance.payables')
        ->assertSee('PO Pembelian')
        ->assertSee('SPK Produksi')
        ->assertSee('Rincian Barang Pembelian:')
        ->assertSee('Rincian Jasa Produksi:')
        ->call('openApprovalModal', $purchasePo->id)
        ->assertSee('Review Pengajuan Pembelian (PO)')
        ->assertSee('Rincian Barang yang Dibeli:')
        ->assertSee('Ongkos Kirim')
        ->assertSee('Diskon Global')
        ->assertSee('Pajak / PPN')
        ->assertSee('Setujui PO')
        ->assertSee('Tolak PO')
        ->assertDontSee('Review Pengajuan SPK Produksi')
        ->call('approveSpk');

    expect($purchasePo->fresh()->status)->toBe('processing')
        ->and($prodOrder->fresh()->status)->toBe('pending_approval');

    $component
        ->call('openApprovalModal', $spkPo->id)
        ->assertSee('Review Pengajuan SPK Produksi')
        ->assertSee('PROD-REV-01')
        ->assertSee('Rincian Pekerjaan & Biaya Jasa:')
        ->assertSee('Setujui SPK')
        ->assertSee('Tolak SPK')
        ->assertDontSee('Review Pengajuan Pembelian (PO)')
        ->call('approveSpk');

    expect($spkPo->fresh()->status)->toBe('processing')
        ->and($prodOrder->fresh()->status)->toBe('in_production');

    $rejectedPo = PurchaseOrder::create([
        'po_number' => 'PO-REV-002',
        'vendor_id' => $supplier->id,
        'order_date' => now()->format('Y-m-d'),
        'status' => 'pending_approval',
        'total_amount' => 250000,
        'created_by' => $owner->id,
    ]);
    $rejectedPo->items()->create([
        'item_id' => $itemKayu->id,
        'quantity' => 1,
        'unit_price' => 250000,
        'subtotal' => 250000,
    ]);

    Volt::test('finance.payables')
        ->call('openApprovalModal', $rejectedPo->id)
        ->set('rejectReason', 'Harga vendor terlalu mahal')
        ->call('submitRejectSpk');

    expect($rejectedPo->fresh()->status)->toBe('rejected')
        ->and($rejectedPo->fresh()->notes)->toContain('[DITOLAK]: Harga vendor terlalu mahal');
});

test('SPK detail modal shows payment feature in solo and undelegated gradual owner only, hides in team and delegated finance', function () {
    $owner = User::factory()->create();
    $owner->assignRole('Super Admin');

    $prodHead = User::factory()->create();
    $prodHead->assignRole('Kepala Produksi');

    $modeService = app(BusinessModeService::class);
    $defaults = $modeService->ensureSoloDefaults($owner->id);

    $item = Item::create([
        'code' => 'SPK-PAY-01',
        'name' => 'Lemari Ukiran Test',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $defaults['type_id'],
        'category_id' => $defaults['category_id'],
        'purchase_price' => 0,
        'selling_price' => 2000000,
        'is_active' => true,
        'requires_label' => false,
    ]);

    $vendor = Vendor::create([
        'name' => 'Vendor Maklon Mode Test',
        'phone' => '08123456780',
    ]);

    $spkPo = PurchaseOrder::create([
        'po_number' => 'GUNJAS-7777',
        'vendor_id' => $vendor->id,
        'order_date' => now()->format('Y-m-d'),
        'status' => 'processing',
        'total_amount' => 500000,
        'created_by' => $owner->id,
    ]);
    $spkPo->items()->create([
        'item_id' => $item->id,
        'quantity' => 1,
        'unit_price' => 500000,
        'subtotal' => 500000,
    ]);

    // 1. Mode Solo -> Owner melihat fitur pembayaran
    $modeService->setMode('solo');
    $this->actingAs($owner);
    Volt::test('work-order.po-detail-modal')
        ->dispatch('open-po-detail-modal', poId: $spkPo->id)
        ->assertSee('Pembayaran & Keuangan', false)
        ->assertSee('Catat Pembayaran Baru')
        ->assertSee('Total Tagihan');

    // 2. Mode +1 (Gradual) dengan finance belum didelegasikan:
    //    - Owner tetap melihat, Kepala Produksi TIDAK melihat & dilarang addPayment (403)
    $modeService->setMode('gradual');
    $modeService->setAreaDelegated('production', true);
    $modeService->setAreaDelegated('finance', false);

    $this->actingAs($owner);
    Volt::test('work-order.po-detail-modal')
        ->dispatch('open-po-detail-modal', poId: $spkPo->id)
        ->assertSee('Pembayaran & Keuangan', false)
        ->assertSee('Catat Pembayaran Baru');

    $this->actingAs($prodHead);
    Volt::test('work-order.po-detail-modal')
        ->dispatch('open-po-detail-modal', poId: $spkPo->id)
        ->assertDontSee('Pembayaran & Keuangan', false)
        ->assertDontSee('Catat Pembayaran Baru')
        ->assertDontSee('Total Tagihan')
        ->call('addPayment')
        ->assertForbidden();

    // 3. Mode +1 dengan finance sudah didelegasikan -> hilang juga untuk Owner
    $modeService->setAreaDelegated('finance', true);
    $this->actingAs($owner);
    Volt::test('work-order.po-detail-modal')
        ->dispatch('open-po-detail-modal', poId: $spkPo->id)
        ->assertDontSee('Pembayaran & Keuangan', false)
        ->assertDontSee('Catat Pembayaran Baru')
        ->call('addPayment')
        ->assertForbidden();

    // 4. Mode Team -> hilang sepenuhnya dari modal SPK Produksi
    $modeService->setMode('team');
    Volt::test('work-order.po-detail-modal')
        ->dispatch('open-po-detail-modal', poId: $spkPo->id)
        ->assertDontSee('Pembayaran & Keuangan', false)
        ->assertDontSee('Catat Pembayaran Baru')
        ->assertDontSee('Total Tagihan')
        ->call('addPayment')
        ->assertForbidden();
});

test('purchase detail modal allows direct payment in solo and undelegated gradual owner, records ledger, and hides in team', function () {
    $owner = User::factory()->create();
    $owner->assignRole('Super Admin');

    $purchasingHead = User::factory()->create();
    $purchasingHead->assignRole('Kepala Purchasing');

    $modeService = app(BusinessModeService::class);
    $defaults = $modeService->ensureSoloDefaults($owner->id);

    $account = FinanceAccount::create([
        'name' => 'Kas Operasional Solo',
        'type' => 'cash',
        'initial_balance' => 1000000,
        'current_balance' => 1000000,
        'is_active' => true,
    ]);

    $item = Item::create([
        'code' => 'PO-PAY-01',
        'name' => 'Kayu Mahoni Grade A',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $defaults['type_id'],
        'category_id' => $defaults['category_id'],
        'purchase_price' => 250000,
        'selling_price' => 0,
        'is_active' => true,
        'requires_label' => false,
    ]);

    $vendor = Vendor::create([
        'name' => 'UD Sumber Kayu',
        'phone' => '081333444555',
    ]);

    $po = PurchaseOrder::create([
        'po_number' => 'PO-DIR-001',
        'vendor_id' => $vendor->id,
        'order_date' => now()->format('Y-m-d'),
        'status' => 'processing',
        'total_amount' => 500000,
        'created_by' => $owner->id,
    ]);
    $po->items()->create([
        'item_id' => $item->id,
        'quantity' => 2,
        'unit_price' => 250000,
        'subtotal' => 500000,
    ]);

    // 1. Mode Solo -> Owner melihat Bayar Langsung dan bisa bayar langsung ke ledger
    $modeService->setMode('solo');
    $this->actingAs($owner);

    Volt::test('order.detail-modal')
        ->dispatch('open-purchase-detail-modal', orderId: $po->id)
        ->assertSee('>Bayar<', false)
        ->assertSee('Sisa Hutang:')
        ->call('openPaymentModal')
        ->assertSet('showPaymentModal', true)
        ->set('paymentAmount', 300000)
        ->set('financeAccountId', (string) $account->id)
        ->set('paymentDate', now()->format('Y-m-d'))
        ->set('paymentMethod', 'transfer')
        ->set('paymentNotes', 'DP PO-DIR-001')
        ->call('processDirectPayment')
        ->assertHasNoErrors();

    expect($po->payments()->where('status', 'verified')->sum('amount'))->toBe(300000)
        ->and((float) $account->fresh()->current_balance)->toBe(700000.0);

    // 2. Mode +1 (Gradual) dengan finance belum didelegasikan:
    //    - Kepala Purchasing tidak melihat tombol bayar & ditolak 403
    //    - Owner masih bisa mengakses
    $modeService->setMode('gradual');
    $modeService->setAreaDelegated('purchase', true);
    $modeService->setAreaDelegated('finance', false);

    $this->actingAs($purchasingHead);
    Volt::test('order.detail-modal')
        ->dispatch('open-purchase-detail-modal', orderId: $po->id)
        ->assertDontSee('>Bayar<', false)
        ->call('openPaymentModal')
        ->assertForbidden();

    $this->actingAs($owner);
    Volt::test('order.detail-modal')
        ->dispatch('open-purchase-detail-modal', orderId: $po->id)
        ->assertSee('>Bayar<', false);

    // 3. Mode +1 dengan finance sudah didelegasikan & Mode Team -> tersembunyi untuk semua
    $modeService->setAreaDelegated('finance', true);
    Volt::test('order.detail-modal')
        ->dispatch('open-purchase-detail-modal', orderId: $po->id)
        ->assertDontSee('>Bayar<', false)
        ->call('openPaymentModal')
        ->assertForbidden();

    $modeService->setMode('team');
    Volt::test('order.detail-modal')
        ->dispatch('open-purchase-detail-modal', orderId: $po->id)
        ->assertDontSee('>Bayar<', false)
        ->call('processDirectPayment')
        ->assertForbidden();
});

test('dashboard announcement widget displays only as unread alert and popup then hides once read', function () {
    $owner = User::factory()->create();
    $owner->assignRole('Super Admin');
    $this->actingAs($owner);

    // 1. Tanpa pengumuman belum dibaca -> widget kosong (tidak memakan layar)
    Volt::test('dashboard.announcement-widget')
        ->assertSet('showUnreadModal', false)
        ->assertDontSee('Informasi Belum Dibaca');

    // 2. Ada 2 pengumuman diterbitkan -> alert + pop-up otomatis tampil
    $post1 = CmsPost::create([
        'title' => 'Pengumuman Penting Pertama',
        'slug' => 'pengumuman-penting-pertama',
        'content' => '<p>Isi pengumuman pertama untuk tim.</p>',
        'status' => 'published',
        'author_id' => $owner->id,
    ]);
    $post2 = CmsPost::create([
        'title' => 'Pengumuman Penting Kedua',
        'slug' => 'pengumuman-penting-kedua',
        'content' => '<p>Isi pengumuman kedua untuk tim.</p>',
        'status' => 'published',
        'author_id' => $owner->id,
    ]);

    Volt::test('dashboard.announcement-widget')
        ->assertSet('showUnreadModal', true)
        ->assertSee('2 Belum Dibaca')
        ->assertSee('Informasi Belum Dibaca')
        ->assertSee('Pengumuman Penting Pertama')
        ->call('dismissPopup')
        ->assertSet('showUnreadModal', false)
        ->assertSee('2 Belum Dibaca')
        ->call('markAsRead', $post1->id)
        ->assertDispatched('open-announcement-modal', id: $post1->id)
        ->assertSee('1 Belum Dibaca')
        ->call('markAllAsRead')
        ->assertSet('showUnreadModal', false)
        ->assertDontSee('Informasi Belum Dibaca');

    expect($post1->readers()->where('users.id', $owner->id)->exists())->toBeTrue()
        ->and($post2->readers()->where('users.id', $owner->id)->exists())->toBeTrue();
});

test('dashboard solo cockpit supports statusFilter action_needed and mobile quick actions', function () {
    $owner = User::factory()->create();
    $owner->assignRole('Super Admin');
    $this->actingAs($owner);

    $modeService = app(BusinessModeService::class);
    $modeService->setMode('solo');
    $defaults = $modeService->ensureSoloDefaults($owner->id);

    $customer = Customer::create([
        'name' => 'Pelanggan Cockpit',
        'phone' => '08123456789',
        'city' => 'Jepara',
    ]);

    $paidSo = SalesOrder::create([
        'so_number' => 'SO-PAID-001',
        'customer_id' => $customer->id,
        'brand_id' => $defaults['brand_id'],
        'warehouse_id' => $defaults['warehouse_id'],
        'order_date' => now()->format('Y-m-d'),
        'status' => 'processing',
        'payment_status' => 'paid',
        'total_amount' => 1000000,
        'created_by' => $owner->id,
    ]);

    $unpaidSo = SalesOrder::create([
        'so_number' => 'SO-UNPAID-002',
        'customer_id' => $customer->id,
        'brand_id' => $defaults['brand_id'],
        'warehouse_id' => $defaults['warehouse_id'],
        'order_date' => now()->format('Y-m-d'),
        'status' => 'processing',
        'payment_status' => 'unpaid',
        'total_amount' => 1500000,
        'created_by' => $owner->id,
    ]);

    Volt::test('dashboard.solo-cockpit')
        ->assertSet('showListModal', false)
        ->assertSet('modalLoaded', false)
        ->assertSee('SO Baru')
        ->assertSee('Belanja PO')
        ->assertSee('Catat Kas')
        ->assertSee('+ Produk')
        ->assertSee('Pesanan Aktif')
        ->assertSee('Saldo Kas')
        ->assertSee('Daftar Kerja Operasional')
        ->assertSee('animate-pulse')
        ->assertDontSee($paidSo->so_number)
        ->call('openListModal', 'orders')
        ->assertSet('showListModal', true)
        ->assertSet('modalLoaded', true)
        ->assertSet('activeTab', 'orders')
        ->assertSee($paidSo->so_number)
        ->assertSee($unpaidSo->so_number)
        ->set('statusFilter', 'action_needed')
        ->assertDontSee($paidSo->so_number)
        ->assertSee($unpaidSo->so_number)
        ->call('openListModal', 'procurement')
        ->assertSet('showListModal', true)
        ->assertSet('activeTab', 'procurement')
        ->call('openListModal', 'finance')
        ->assertSet('showListModal', true)
        ->assertSet('activeTab', 'finance')
        ->assertSee('Total Saldo Aktif')
        ->assertSee('Rincian Rekening')
        ->assertSee('Mutasi Transaksi Terakhir');

    // Ensure full /dashboard route renders cleanly in Solo Mode and Team Staff Mode
    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Kokpit Operasional')
        ->assertSee('pb-24', false);

    $modeService->setMode('team');
    $salesHead = User::factory()->create();
    $salesHead->assignRole('Kepala Sales');
    $this->actingAs($salesHead)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Meja Kerja: '.$salesHead->name)
        ->assertDontSee('Kokpit Operasional');
});

test('update service syncs build assets and service worker to external hosting document root without overwriting custom index or htaccess', function () {
    $tempRoot = sys_get_temp_dir().'/update_service_test_'.uniqid();
    $sourcePublic = $tempRoot.'/source_public';
    $externalDocRoot = $tempRoot.'/cpanel_public_html';

    File::ensureDirectoryExists($sourcePublic.'/build/assets');
    File::ensureDirectoryExists($externalDocRoot.'/build/assets');

    // Paket update terbaru dari GitHub
    file_put_contents($sourcePublic.'/index.php', 'DEFAULT LARAVEL INDEX');
    file_put_contents($sourcePublic.'/.htaccess', 'DEFAULT LARAVEL HTACCESS');
    file_put_contents($sourcePublic.'/sw.js', 'const CACHE_NAME = "new-sw";');
    file_put_contents($sourcePublic.'/build/manifest.json', '{"resources/css/app.css":{"file":"assets/app-NEW123.css"}}');
    file_put_contents($sourcePublic.'/build/assets/app-NEW123.css', 'body{color:green}');

    // Keadaan web root hosting cPanel sebelum update (masih ada CSS lama & file hot nyangkut)
    file_put_contents($externalDocRoot.'/index.php', 'CUSTOM CPANEL INDEX');
    file_put_contents($externalDocRoot.'/.htaccess', 'CUSTOM CPANEL HTACCESS');
    file_put_contents($externalDocRoot.'/sw.js', 'const CACHE_NAME = "old-sw";');
    file_put_contents($externalDocRoot.'/hot', 'http://127.0.0.1:5173');
    file_put_contents($externalDocRoot.'/build/assets/app-OLD999.css', 'body{color:red}');

    $previousDocRoot = $_SERVER['DOCUMENT_ROOT'] ?? null;
    $_SERVER['DOCUMENT_ROOT'] = $externalDocRoot;

    try {
        $service = app(UpdateService::class);
        $resolved = $service->resolveExternalPublicPaths();
        expect($resolved)->toContain(realpath($externalDocRoot));

        $service->syncPublicAssetsToExternalWebRoots($sourcePublic);

        // Build baru tersalin bersih, hash lama & file hot terhapus, sw.js terupdate
        expect(file_exists($externalDocRoot.'/build/assets/app-NEW123.css'))->toBeTrue()
            ->and(file_exists($externalDocRoot.'/build/assets/app-OLD999.css'))->toBeFalse()
            ->and(file_exists($externalDocRoot.'/hot'))->toBeFalse()
            ->and(file_get_contents($externalDocRoot.'/sw.js'))->toBe('const CACHE_NAME = "new-sw";')
            ->and(file_get_contents($externalDocRoot.'/build/manifest.json'))->toContain('app-NEW123.css')
            // Custom cPanel index.php & .htaccess wajib tetap utuh
            ->and(file_get_contents($externalDocRoot.'/index.php'))->toBe('CUSTOM CPANEL INDEX')
            ->and(file_get_contents($externalDocRoot.'/.htaccess'))->toBe('CUSTOM CPANEL HTACCESS');
    } finally {
        if ($previousDocRoot === null) {
            unset($_SERVER['DOCUMENT_ROOT']);
        } else {
            $_SERVER['DOCUMENT_ROOT'] = $previousDocRoot;
        }
        File::deleteDirectory($tempRoot);
    }
});

test('sidebar layout switches to floating below 1024px and respects business mode routing on desktop', function () {
    $this->seed(NavigationItemSeeder::class);
    Cache::forget('navigation_items_grouped');

    $owner = User::factory()->create();
    $owner->assignRole('Super Admin');
    app(BusinessModeService::class)->ensureSoloDefaults($owner->id);

    $dashboardResponse = $this->actingAs($owner)
        ->withCookie('layout_mode', 'sidebar')
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('floating-layout')
        ->assertSee('max-lg:hidden!', false)
        ->assertSee('lg:hidden', false)
        ->assertSee('speed-dial-menu', false)
        ->assertSee('Dokumentasi')
        ->assertSee('Pengumuman')
        ->assertSeeInOrder(['Keuangan', 'Boards', 'Komunikasi', 'Dokumentasi', 'Pengumuman'])
        // Di Mode Solo, modul Keuangan tidak boleh mengarahkan ke finance.inbox melainkan rute Keuangan pertama yang aktif di mode ini (finance.payables)
        ->assertDontSee(route('finance.inbox'), false)
        ->assertSee(route('finance.payables'), false);

    $dashboardHtml = $dashboardResponse->getContent();
    expect(preg_match('/<a\b[^>]*href="'.preg_quote(route('settings.index'), '/').'"[^>]*data-flux-sidebar-item[^>]*>/', $dashboardHtml))->toBe(0)
        ->and(preg_match('/<a\b[^>]*href="'.preg_quote(route('inventory.items'), '/').'"[^>]*data-flux-sidebar-item[^>]*>/', $dashboardHtml))->toBe(1)
        ->and(preg_match('/<a\b[^>]*href="'.preg_quote(route('purchase.orders.kanban'), '/').'"[^>]*data-flux-sidebar-item[^>]*>/', $dashboardHtml))->toBe(1)
        ->and(preg_match('/<a\b[^>]*href="'.preg_quote(route('production.orders'), '/').'"[^>]*data-flux-sidebar-item[^>]*>/', $dashboardHtml))->toBe(1)
        ->and(preg_match('/<a\b[^>]*href="'.preg_quote(route('sales.orders.index'), '/').'"[^>]*data-flux-sidebar-item[^>]*>/', $dashboardHtml))->toBe(1);

    // Saat mengunjungi modul Penjualan di mode sidebar, sub-menu Penjualan muncul di header desktop (>= 1024px)
    // dan navigasi floating tersedia untuk layar kecil (< 1024px)
    $this->actingAs($owner)
        ->withCookie('layout_mode', 'sidebar')
        ->get(route('sales.orders.index'))
        ->assertOk()
        ->assertSee('Daftar Sales Order')
        ->assertSee('speed-dial-menu', false);

    // Pastikan mode floating tetap merender komponen partial floating-nav dengan normal
    $this->actingAs($owner)
        ->withCookie('layout_mode', 'floating')
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('floating-layout')
        ->assertSee('speed-dial-menu', false);
});

test('item list lightbox gallery payload updates dynamically when filtered or searched', function () {
    $owner = User::factory()->create();
    $owner->assignRole('Super Admin');
    $defaults = app(BusinessModeService::class)->ensureSoloDefaults($owner->id);

    $kursi = Item::create([
        'code' => 'ITM-KURSI-01',
        'name' => 'Kursi Tamu Jati',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $defaults['type_id'],
        'category_id' => $defaults['category_id'],
        'image' => 'items/kursi-tamu.jpg',
        'purchase_price' => 500000,
        'selling_price' => 900000,
        'is_active' => true,
        'is_approved' => true,
    ]);

    $meja = Item::create([
        'code' => 'ITM-MEJA-02',
        'name' => 'Meja Makan Minimalis',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $defaults['type_id'],
        'category_id' => $defaults['category_id'],
        'image' => 'items/meja-makan.jpg',
        'purchase_price' => 600000,
        'selling_price' => 1200000,
        'is_active' => true,
        'is_approved' => true,
    ]);

    $this->actingAs($owner);

    $component = Volt::test('item-input.item-list')
        ->assertSee('id="item-gallery-payload"', false)
        ->assertSee('kursi-tamu.jpg')
        ->assertSee('meja-makan.jpg')
        ->set('search', 'Kursi Tamu');

    $html = $component->html();
    expect(preg_match('/id="item-gallery-payload"[^>]*data-items="([^"]*)"/', $html, $matches))->toBe(1);
    $payload = json_decode(html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'), true);

    expect($payload)->toHaveCount(1)
        ->and($payload[0]['id'])->toBe($kursi->id)
        ->and($payload[0]['name'])->toBe('Kursi Tamu Jati')
        ->and($html)->toContain("id: {$kursi->id}");
});

test('inventory dashboard submenu is only marked current on inventory route and not on sibling inventory routes', function () {
    $this->seed(NavigationItemSeeder::class);
    Cache::forget('navigation_items_grouped');

    $owner = User::factory()->create();
    $owner->assignRole('Super Admin');

    app(BusinessModeService::class)->setMode(BusinessModeService::MODE_TEAM);

    $receiptsHtml = $this->actingAs($owner)
        ->withCookie('layout_mode', 'sidebar')
        ->get(route('inventory.production-receipts'))
        ->assertOk()
        ->getContent();

    expect(preg_match('/<a\b[^>]*href="'.preg_quote(route('inventory'), '/').'"[^>]*data-flux-navbar-items[^>]*>/', $receiptsHtml, $dashLink))->toBe(1)
        ->and($dashLink[0])->not->toContain('data-current="data-current"')
        ->and(preg_match('/<a\b[^>]*href="'.preg_quote(route('inventory.production-receipts'), '/').'"[^>]*data-flux-navbar-items[^>]*>/', $receiptsHtml, $receiptLink))->toBe(1)
        ->and($receiptLink[0])->toContain('data-current="data-current"');

    $dashHtml = $this->actingAs($owner)
        ->withCookie('layout_mode', 'sidebar')
        ->get(route('inventory'))
        ->assertOk()
        ->getContent();

    expect(preg_match('/<a\b[^>]*href="'.preg_quote(route('inventory'), '/').'"[^>]*data-flux-navbar-items[^>]*>/', $dashHtml, $activeDashLink))->toBe(1)
        ->and($activeDashLink[0])->toContain('data-current="data-current"');
});

test('sidebar header submenu is patented icon-only with active label pill and unified page toolbar docking', function () {
    $this->seed(NavigationItemSeeder::class);
    Cache::forget('navigation_items_grouped');

    $owner = User::factory()->create();
    $owner->assignRole('Super Admin');
    app(BusinessModeService::class)->setMode(BusinessModeService::MODE_TEAM);

    $receiptsHtml = $this->actingAs($owner)
        ->withCookie('layout_mode', 'sidebar')
        ->get(route('inventory.production-receipts'))
        ->assertOk()
        ->assertSee('data-layout-mode="sidebar"', false)
        ->assertSee('id="header-page-controls-spacer"', false)
        ->assertSee('updateHeaderToolbarSpace', false)
        ->assertSee('data-docked-toolbar', false)
        ->assertDontSee('@js(', false)
        ->assertDontSee('Mode Tampilan Sub-Menu', false)
        ->getContent();

    // Active sub-menu link displays icon + label pill in sky accent, while inactive link uses icon-only + tooltip
    expect(preg_match('/<a\b[^>]*href="'.preg_quote(route('inventory.production-receipts'), '/').'"[^>]*data-flux-navbar-items[^>]*>.*?<\/a>/s', $receiptsHtml, $activeMatch))->toBe(1)
        ->and($activeMatch[0])->toContain('bg-sky-600!')
        ->and($activeMatch[0])->toContain('Penerimaan Fisik (QC)')
        ->and(preg_match('/<a\b[^>]*href="'.preg_quote(route('inventory.items'), '/').'"[^>]*data-flux-navbar-items[^>]*>.*?<\/a>/s', $receiptsHtml, $inactiveMatch))->toBe(1)
        ->and($inactiveMatch[0])->toContain('w-9!')
        ->and($inactiveMatch[0])->toContain('aria-label="Data Barang"')
        ->and($inactiveMatch[0])->not->toContain('>Data Barang<');

    $this->actingAs($owner)
        ->withCookie('layout_mode', 'sidebar')
        ->get(route('appearance.edit'))
        ->assertOk()
        ->assertDontSee('Tampilan Sub-Menu Header (Mode Sidebar)');

    // Floating mode leaves body without sidebar layout marker so page toolbars remain in normal floating position
    $this->actingAs($owner)
        ->withCookie('layout_mode', 'floating')
        ->get(route('sales.orders.index'))
        ->assertOk()
        ->assertDontSee('data-layout-mode="sidebar"', false)
        ->assertSee('data-docked-toolbar', false);

    // Purchase/Sales create links are omitted from the Sidebar header sub-menu, while Daftar PO/SO stays active on create pages
    $purchaseOrdersHtml = $this->actingAs($owner)
        ->withCookie('layout_mode', 'sidebar')
        ->get(route('purchase.orders.create'))
        ->assertOk()
        ->getContent();
    expect(preg_match('/<a\b[^>]*href="'.preg_quote(route('purchase.orders.create'), '/').'"[^>]*data-flux-navbar-items[^>]*>/', $purchaseOrdersHtml))->toBe(0)
        ->and(preg_match('/<a\b[^>]*href="'.preg_quote(route('purchase.orders.kanban'), '/').'"[^>]*data-flux-navbar-items[^>]*>.*?<\/a>/s', $purchaseOrdersHtml, $poActiveMatch))->toBe(1)
        ->and($poActiveMatch[0])->toContain('data-current="data-current"')
        ->and($poActiveMatch[0])->toContain('Daftar Purchase Order');

    $salesCreateHtml = $this->actingAs($owner)
        ->withCookie('layout_mode', 'sidebar')
        ->get(route('sales.orders.create'))
        ->assertOk()
        ->getContent();
    expect(preg_match('/<a\b[^>]*href="'.preg_quote(route('sales.orders.create'), '/').'"[^>]*data-flux-navbar-items[^>]*>/', $salesCreateHtml))->toBe(0)
        ->and(preg_match('/<a\b[^>]*href="'.preg_quote(route('sales.orders.index'), '/').'"[^>]*data-flux-navbar-items[^>]*>.*?<\/a>/s', $salesCreateHtml, $soActiveMatch))->toBe(1)
        ->and($soActiveMatch[0])->toContain('data-current="data-current"')
        ->and($soActiveMatch[0])->toContain('Daftar Sales Order');
});

test('post-login redirect routes single-division staff to their workspace and multi-role or admin users to dashboard', function () {
    $modeService = app(BusinessModeService::class);
    $modeService->setMode(BusinessModeService::MODE_TEAM);

    $admin = User::factory()->create(['password' => 'password123']);
    $admin->assignRole('Super Admin');

    $salesUser = User::factory()->create(['password' => 'password123']);
    $salesUser->assignRole('Kepala Sales');

    $warehouseSameDivUser = User::factory()->create(['password' => 'password123']);
    $warehouseSameDivUser->assignRole(['Kepala Gudang', 'Staf Gudang PPIC']);

    $multiDivUser = User::factory()->create(['password' => 'password123']);
    $multiDivUser->assignRole(['Kepala Gudang', 'Staf Purchasing']);

    $financeUser = User::factory()->create(['password' => 'password123']);
    $financeUser->assignRole('Staf Finance');

    $this->post('/login', ['email' => $admin->email, 'password' => 'password123'])
        ->assertRedirect(route('dashboard'));
    $this->post('/logout');

    $this->post('/login', ['email' => $salesUser->email, 'password' => 'password123'])
        ->assertRedirect(route('sales.orders.index'));
    $this->post('/logout');

    $this->post('/login', ['email' => $warehouseSameDivUser->email, 'password' => 'password123'])
        ->assertRedirect(route('inventory.items'));
    $this->post('/logout');

    $this->post('/login', ['email' => $multiDivUser->email, 'password' => 'password123'])
        ->assertRedirect(route('dashboard'));
    $this->post('/logout');

    $this->post('/login', ['email' => $financeUser->email, 'password' => 'password123'])
        ->assertRedirect(route('finance.inbox'));
    $this->post('/logout');

    // In Solo mode, even division role redirects to /dashboard cockpit
    $modeService->setMode(BusinessModeService::MODE_SOLO);
    $this->post('/login', ['email' => $salesUser->email, 'password' => 'password123'])
        ->assertRedirect(route('dashboard'));
    $this->post('/logout');

    // Preserves intended URL when user visited a protected link before login
    $modeService->setMode(BusinessModeService::MODE_TEAM);
    $this->withSession(['url.intended' => route('inventory.requests')])
        ->post('/login', ['email' => $salesUser->email, 'password' => 'password123'])
        ->assertRedirect(route('inventory.requests'));
});

test('sales orders table mode keeps body scrollable by resetting kanban viewport lock when kanban wrapper is hidden', function () {
    $owner = User::factory()->create();
    $owner->assignRole('Super Admin');
    app(BusinessModeService::class)->setMode(BusinessModeService::MODE_TEAM);

    $this->actingAs($owner)
        ->withSession(['sales_view_mode' => 'table'])
        ->withCookie('layout_mode', 'sidebar')
        ->get(route('sales.orders.index'))
        ->assertOk()
        ->assertSee('wire:key="view-kanban-wrapper" class="w-full h-full relative hidden"', false)
        ->assertSee('wire:key="view-table-wrapper" class="w-full block"', false)
        ->assertSee('syncViewport()', false)
        ->assertSee('resetViewport(', false)
        ->assertDontSee('$cleanup(', false);
});

test('system update service supports 4 recent commits, SHA downloads, maintenance lock, and full-screen locked overlay', function () {
    Setting::updateOrCreate(
        ['key' => 'system_current_sha'],
        ['value' => '2222222bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb']
    );

    Http::fake([
        'api.github.com/repos/Agung-laksono/final/branches*' => Http::response([
            ['name' => 'main'],
        ], 200),
        'api.github.com/repos/Agung-laksono/final/commits*' => Http::response([
            [
                'sha' => '1111111aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
                'html_url' => 'https://github.com/Agung-laksono/final/commit/1111111',
                'commit' => [
                    'message' => "feat: tambah laporan stok\n\ndeskripsi detail",
                    'author' => ['name' => 'Agung', 'date' => '2026-12-14T08:00:00Z'],
                ],
            ],
            [
                'sha' => '2222222bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb',
                'html_url' => 'https://github.com/Agung-laksono/final/commit/2222222',
                'commit' => [
                    'message' => 'fix: perbaiki scroll table',
                    'author' => ['name' => 'Agung', 'date' => '2026-12-14T07:00:00Z'],
                ],
            ],
            [
                'sha' => '3333333ccccccccccccccccccccccccccccccccc',
                'html_url' => 'https://github.com/Agung-laksono/final/commit/3333333',
                'commit' => [
                    'message' => 'chore: rapikan sidebar',
                    'author' => ['name' => 'Agung', 'date' => '2026-12-14T06:00:00Z'],
                ],
            ],
        ], 200),
    ]);

    $service = app(UpdateService::class);
    $check = $service->checkLatestUpdate('Agung-laksono/final', 'main');

    expect($check['status'])->toBe('success')
        ->and($check['is_up_to_date'])->toBeFalse()
        ->and($check['commits'])->toHaveCount(3)
        ->and($check['commits'][0]['short_sha'])->toBe('1111111')
        ->and($check['commits'][0]['is_installed'])->toBeFalse()
        ->and($check['commits'][1]['short_sha'])->toBe('2222222')
        ->and($check['commits'][1]['is_installed'])->toBeTrue()
        ->and($service->resolveDownloadUrl('Agung-laksono/final', 'main', '2222222bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb'))
        ->toBe('https://github.com/Agung-laksono/final/archive/2222222bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb.zip')
        ->and($service->resolveDownloadUrl('Agung-laksono/final', 'main', null))
        ->toBe('https://github.com/Agung-laksono/final/archive/refs/heads/main.zip');

    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');
    $otherUser = User::factory()->create();
    $otherUser->assignRole('Staf Sales');

    $this->actingAs($admin);

    $component = Volt::test('settings.system')
        ->assertSee('1111111')
        ->assertSee('feat: tambah laporan stok')
        ->assertSee('2222222')
        ->assertSee('3333333')
        ->assertDontSee('id="system-update-lock-overlay"', false)
        ->set('gracePeriodSeconds', 0)
        ->set('selectedCommitSha', '2222222bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb')
        ->assertSee('Pasang Ulang Versi Ini')
        ->call('startStepUpdate')
        ->assertSet('isUpdating', true)
        ->assertSet('showUpdateOverlay', true)
        ->assertSee('id="system-update-lock-overlay"', false)
        ->assertSee('Pembaruan Sistem Sedang Berlangsung')
        ->assertDispatched('run-update-step', step: 1);

    try {
        // Other users receive 503 maintenance lock while update is active, admin still passes
        $this->actingAs($otherUser)->get(route('dashboard'))->assertStatus(503)->assertHeader('X-System-Updating', '1');
        $this->actingAs($admin)->get(route('settings.system'))->assertOk();
    } finally {
        // Release lock & verify other user recovers
        $service->releaseUpdateLock();
    }
    $this->actingAs($otherUser)->get(route('dashboard'))->assertOk();
});

test('system update countdown warns users then locks login and routes in maintenance mode when countdown reaches zero', function () {
    Http::fake([
        'api.github.com/repos/Agung-laksono/final/branches*' => Http::response([['name' => 'main']], 200),
        'api.github.com/repos/Agung-laksono/final/commits*' => Http::response([
            [
                'sha' => 'aaaaaaa111111111111111111111111111111111',
                'html_url' => 'https://github.com/Agung-laksono/final/commit/aaaaaaa',
                'commit' => [
                    'message' => 'feat: countdown maintenance mode',
                    'author' => ['name' => 'Agung', 'date' => '2026-12-14T09:00:00Z'],
                ],
            ],
            [
                'sha' => 'bbbbbbb222222222222222222222222222222222',
                'html_url' => 'https://github.com/Agung-laksono/final/commit/bbbbbbb',
                'commit' => [
                    'message' => 'chore: baseline',
                    'author' => ['name' => 'Agung', 'date' => '2026-12-14T08:00:00Z'],
                ],
            ],
        ], 200),
    ]);

    $service = app(UpdateService::class);
    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');
    $staff = User::factory()->create();
    $staff->assignRole('Staf Sales');

    try {
        $this->actingAs($admin);

        // 1. Mulai dengan hitung mundur 30 detik
        $component = Volt::test('settings.system')
            ->set('gracePeriodSeconds', 30)
            ->call('startStepUpdate')
            ->assertSet('isCountingDown', true)
            ->assertSet('isUpdating', false)
            ->assertSet('showUpdateOverlay', true)
            ->assertSee('Peringatan Hitung Mundur Aktif')
            ->assertSee('Batalkan')
            ->assertSee('Kunci & Mulai Sekarang');

        // 2. Endpoint status melaporkan fase countdown; user lain & /login tetap 200 OK dengan modal global terpasang
        $this->getJson(route('system.update-status'))
            ->assertOk()
            ->assertJson([
                'active' => true,
                'phase' => 'countdown',
                'updating' => false,
            ]);

        $this->actingAs($staff)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('id="system-update-lock-modal-root"', false);

        auth()->logout();
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('id="system-update-lock-modal-root"', false);

        // 3. Test pembatalan sebelum waktu habis mengembalikan status idle
        $this->actingAs($admin);
        $component->call('cancelCountdown')
            ->assertSet('isCountingDown', false)
            ->assertSet('showUpdateOverlay', false);

        $this->getJson(route('system.update-status'))
            ->assertOk()
            ->assertJson([
                'active' => false,
                'phase' => 'idle',
                'updating' => false,
            ]);

        // 4. Hitung mundur 0 / skipCountdownAndStartNow mengunci aplikasi & login menjadi 503 Maintenance Mode
        $component->set('gracePeriodSeconds', 30)
            ->call('startStepUpdate')
            ->assertSet('isCountingDown', true)
            ->call('skipCountdownAndStartNow')
            ->assertSet('isCountingDown', false)
            ->assertSet('isUpdating', true)
            ->assertDispatched('run-update-step', step: 1);

        // File lock harus tahan terhadap cache:clear / flush (bagian dari optimize:clear)
        Artisan::call('cache:clear');
        cache()->flush();
        expect($service->isLockedForMaintenance())->toBeTrue();

        $this->getJson(route('system.update-status'))
            ->assertOk()
            ->assertJson([
                'active' => true,
                'phase' => 'updating',
                'updating' => true,
            ]);

        // Staf, guest /login, maupun JSON request ditahan dengan 503 + header X-System-Updating: 1
        $this->actingAs($staff)->get(route('dashboard'))
            ->assertStatus(503)
            ->assertHeader('X-System-Updating', '1');

        $this->actingAs($staff)->getJson(route('dashboard'))
            ->assertStatus(503)
            ->assertHeader('X-System-Updating', '1');

        auth()->logout();
        $this->get(route('login'))
            ->assertStatus(503)
            ->assertHeader('X-System-Updating', '1');

        // Admin yang menjalankan update tetap memiliki akses ke /settings/system
        $this->actingAs($admin)->get(route('settings.system'))->assertOk();
    } finally {
        $service->releaseUpdateLock();
    }

    // Setelah kunci dilepas, semua halaman & login kembali normal
    auth()->logout();
    $this->get(route('login'))->assertOk();
    $this->actingAs($staff)->get(route('dashboard'))->assertOk();
    $this->getJson(route('system.update-status'))
        ->assertOk()
        ->assertJson([
            'active' => false,
            'phase' => 'idle',
            'updating' => false,
        ]);
});

test('gradual sales delegation keeps staff payments pending for owner validation and hides inline procurement buttons from staf sales', function () {
    $owner = User::factory()->create();
    $owner->assignRole('Super Admin');

    $defaults = app(BusinessModeService::class)->ensureSoloDefaults($owner->id);

    $salesStaff = User::factory()->create(['brand_id' => $defaults['brand_id']]);
    $salesStaff->assignRole('Staf Sales');

    // Hubungkan brand dengan rekening kas agar Staf Sales bisa memilih rekening saat input bayar
    $brand = Brand::find($defaults['brand_id']);
    $brand->financeAccounts()->sync([$defaults['finance_account_id']]);

    $modeService = app(BusinessModeService::class);
    $modeService->setMode(BusinessModeService::MODE_GRADUAL);
    $modeService->setAreaDelegated('sales', true);
    $modeService->setAreaDelegated('finance', false);
    $modeService->setAreaDelegated('warehouse', false);

    expect(can_auto_verify_sales_payment($salesStaff))->toBeFalse()
        ->and(can_auto_verify_sales_payment($owner))->toBeTrue();

    $customer = Customer::create(['name' => 'Toko Melati']);
    $item = Item::create([
        'code' => 'PRD-GRAD-01',
        'name' => 'Meja Kerja Jati',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $defaults['type_id'],
        'category_id' => $defaults['category_id'],
        'purchase_price' => 400000,
        'selling_price' => 1000000,
        'is_active' => true,
        'is_approved' => true,
    ]);

    $so = SalesOrder::create([
        'so_number' => 'SO-GRAD-001',
        'customer_id' => $customer->id,
        'brand_id' => $defaults['brand_id'],
        'order_date' => now()->toDateString(),
        'status' => 'processing',
        'payment_status' => 'unpaid',
        'total_amount' => 1000000,
        'created_by' => $salesStaff->id,
    ]);

    SalesOrderItem::create([
        'sales_order_id' => $so->id,
        'item_id' => $item->id,
        'qty' => 1,
        'unit_price' => 1000000,
        'subtotal' => 1000000,
    ]);

    $so->checkStockAndCreateInventoryRequests();

    // 1. Staf Sales tidak melihat tombol Buat Produksi / Buat PO Belanja di detail SO
    $this->actingAs($salesStaff);
    Volt::test('sales-order.detail-modal')
        ->dispatch('open-detail-modal', orderId: $so->id)
        ->assertDontSee('Buat Produksi')
        ->assertDontSee('Buat PO Belanja')
        ->assertSee('Menunggu Tindak Lanjut Owner / Pengadaan');

    // Sedangkan Owner tetap melihat kedua tombol pengadaan inline
    $this->actingAs($owner);
    Volt::test('sales-order.detail-modal')
        ->dispatch('open-detail-modal', orderId: $so->id)
        ->assertSee('Buat Produksi')
        ->assertSee('Buat PO Belanja');

    // 2. Staf Sales menginput pembayaran -> wajib berstatus pending (tidak langsung verified)
    $this->actingAs($salesStaff);
    Volt::test('sales-order.payment-modal')
        ->dispatch('open-payment-modal', orderId: $so->id)
        ->set('amount', 1000000)
        ->set('payment_method', 'transfer')
        ->set('finance_account_id', $defaults['finance_account_id'])
        ->set('payment_date', now()->toDateString())
        ->set('proof', 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==')
        ->call('savePayment')
        ->assertHasNoErrors();

    $payment = SalesPayment::where('sales_order_id', $so->id)->first();
    expect($payment)->not->toBeNull()
        ->and($payment->status)->toBe('pending');

    $account = FinanceAccount::find($defaults['finance_account_id']);
    expect((float) $account->current_balance)->toBe(0.0)
        ->and($so->fresh()->payment_status)->toBe('unpaid');

    // 3. Owner memvalidasi pembayaran tersebut langsung dari Kokpit (/dashboard)
    $this->actingAs($owner);
    Volt::test('dashboard.solo-cockpit')
        ->call('openListModal', 'finance')
        ->assertSee('Pembayaran Pelanggan Menunggu Validasi')
        ->assertSee($so->so_number)
        ->call('verifySalesPayment', $payment->id);

    expect($payment->fresh()->status)->toBe('verified')
        ->and((float) $account->fresh()->current_balance)->toBe(1000000.0)
        ->and($so->fresh()->payment_status)->toBe('paid');
});

test('only super admin can force complete single or bulk processing sales orders and cleanup pending requests', function () {
    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('Super Admin');

    $manager = User::factory()->create();
    $manager->assignRole('Manager');

    $defaults = app(BusinessModeService::class)->ensureSoloDefaults($superAdmin->id);
    app(BusinessModeService::class)->setMode(BusinessModeService::MODE_TEAM);

    $customer = Customer::create(['name' => 'UD Rintisan Jaya']);
    $item = Item::create([
        'code' => 'PRD-FORCE-01',
        'name' => 'Lemari Kaca',
        'unit_id' => $defaults['unit_id'],
        'type_id' => $defaults['type_id'],
        'category_id' => $defaults['category_id'],
        'purchase_price' => 300000,
        'selling_price' => 750000,
        'requires_label' => true,
        'is_active' => true,
        'is_approved' => true,
    ]);

    $label = ItemLabel::create([
        'item_id' => $item->id,
        'warehouse_id' => $defaults['warehouse_id'],
        'label_code' => 'LBL-FORCE-01',
        'status' => 'booked',
    ]);

    $soSingle = SalesOrder::create([
        'so_number' => 'SO-FORCE-001',
        'customer_id' => $customer->id,
        'brand_id' => $defaults['brand_id'],
        'order_date' => now()->subMonths(4)->toDateString(),
        'status' => 'processing',
        'payment_status' => 'unpaid',
        'total_amount' => 750000,
        'created_by' => $superAdmin->id,
    ]);

    $soItem = SalesOrderItem::create([
        'sales_order_id' => $soSingle->id,
        'item_id' => $item->id,
        'qty' => 1,
        'unit_price' => 750000,
        'subtotal' => 750000,
    ]);

    \Modules\Sales\Models\SalesOrderFulfillment::create([
        'sales_order_id' => $soSingle->id,
        'sales_order_item_id' => $soItem->id,
        'item_id' => $item->id,
        'item_label_id' => $label->id,
    ]);

    $reqSingle = InventoryRequest::create([
        'item_id' => $item->id,
        'source_type' => 'sales',
        'reference_number' => $soSingle->so_number,
        'requested_qty' => 1,
        'status' => 'draft',
    ]);

    $soBulk1 = SalesOrder::create([
        'so_number' => 'SO-BULK-001',
        'customer_id' => $customer->id,
        'brand_id' => $defaults['brand_id'],
        'order_date' => now()->subMonths(3)->toDateString(),
        'status' => 'processing',
        'payment_status' => 'paid',
        'total_amount' => 500000,
        'created_by' => $superAdmin->id,
    ]);

    $soBulk2 = SalesOrder::create([
        'so_number' => 'SO-BULK-002',
        'customer_id' => $customer->id,
        'brand_id' => $defaults['brand_id'],
        'order_date' => now()->subMonths(2)->toDateString(),
        'status' => 'packing',
        'payment_status' => 'partial',
        'total_amount' => 500000,
        'created_by' => $superAdmin->id,
    ]);

    $reqBulk = InventoryRequest::create([
        'item_id' => $item->id,
        'source_type' => 'sales',
        'reference_number' => $soBulk1->so_number,
        'requested_qty' => 2,
        'status' => 'review',
    ]);

    // 1. Manager (non-Super Admin) tidak boleh melihat / mengakses Paksa Selesai maupun Bulk Action
    $this->actingAs($manager);
    Volt::test('sales-order.detail-modal')
        ->dispatch('open-detail-modal', orderId: $soSingle->id)
        ->assertDontSee('Paksa Selesai');

    Volt::test('sales-order.completed-modal')
        ->dispatch('open-completed-modal', orderId: $soSingle->id)
        ->assertSet('show', false);

    Volt::test('sales-order.index')
        ->set('viewMode', 'table')
        ->assertDontSee('Paksa Selesai Massal')
        ->call('openBulkForceCompleteModal')
        ->assertForbidden();

    // 2. Super Admin dapat memaksa selesai 1 SO dari status processing (walau unpaid)
    $this->actingAs($superAdmin);
    Volt::test('sales-order.detail-modal')
        ->dispatch('open-detail-modal', orderId: $soSingle->id)
        ->assertSee('Paksa Selesai');

    Volt::test('sales-order.completed-modal')
        ->dispatch('open-completed-modal', orderId: $soSingle->id)
        ->assertSet('show', true)
        ->assertSet('isForceComplete', true)
        ->set('notes', 'Order lama sudah dikirim offline')
        ->call('save')
        ->assertSet('show', false);

    expect($soSingle->fresh()->status)->toBe('completed')
        ->and($soSingle->fresh()->notes)->toContain('Paksa Selesai oleh')
        ->and($reqSingle->fresh()->status)->toBe('archived')
        ->and($label->fresh()->status)->toBe('in_stock');

    // 3. Super Admin dapat memilih banyak SO di tampilan Tabel dan memaksa selesai massal
    Volt::test('sales-order.index')
        ->set('viewMode', 'table')
        ->set('selectedOrderIds', [(string) $soBulk1->id, (string) $soBulk2->id])
        ->call('openBulkForceCompleteModal')
        ->assertSet('showBulkForceCompleteModal', true)
        ->set('bulkForceNotes', 'Pembersihan order tertumpuk 4 bulan')
        ->call('executeBulkForceComplete')
        ->assertHasNoErrors()
        ->assertSet('showBulkForceCompleteModal', false)
        ->assertSet('selectedOrderIds', []);

    expect($soBulk1->fresh()->status)->toBe('completed')
        ->and($soBulk2->fresh()->status)->toBe('completed')
        ->and($reqBulk->fresh()->status)->toBe('archived');
});

test('settings layout hides duplicate vertical settings sidebar on desktop when layout_mode is sidebar', function () {
    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('Super Admin');

    $sidebarHtml = $this->actingAs($superAdmin)
        ->withCookie('layout_mode', 'sidebar')
        ->get(route('settings.workflow'))
        ->assertOk()
        ->getContent();

    expect($sidebarHtml)->toContain('settings-sidebar w-full lg:hidden')
        ->and($sidebarHtml)->toContain('md:gap-8 lg:gap-0');

    $floatingHtml = $this->actingAs($superAdmin)
        ->withCookie('layout_mode', 'floating')
        ->get(route('settings.workflow'))
        ->assertOk()
        ->getContent();

    expect($floatingHtml)->not->toContain('settings-sidebar w-full lg:hidden')
        ->and($floatingHtml)->toContain('class="settings-sidebar w-full "');
});
