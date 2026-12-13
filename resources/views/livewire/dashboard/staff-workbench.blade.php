<?php

use function Livewire\Volt\{state, computed, on};
use Modules\Finance\Models\FinanceAccount;
use Modules\Inventory\Models\InventoryRequest;
use Modules\Production\Models\ProductionOrder;
use Modules\Purchase\Models\PurchaseOrder;
use Modules\Sales\Models\SalesOrder;
use Modules\Sales\Models\SalesPayment;

on([
    'status-updated' => function () {},
    'refresh-sales-orders' => function () {},
]);

$capabilities = computed(function () {
    $user = auth()->user();

    return [
        'production' => $user->can('production.order.view') || $user->can('production.dashboard.view'),
        'warehouse' => $user->can('inventory.sales.delivery') || $user->can('inventory.production.fulfillment') || $user->can('inventory.receipt.view'),
        'sales' => $user->can('sales.order.view') || $user->can('sales.order.create'),
        'purchase' => $user->can('purchase.order.view') || $user->can('purchase.queue.view'),
        'finance' => $user->can('finance.dashboard.view') || $user->can('finance.inbox.view'),
    ];
});

$productionTasks = computed(function () {
    if (! $this->capabilities['production']) {
        return collect();
    }

    return ProductionOrder::with(['item', 'purchaseOrder.vendor'])
        ->whereNotIn('status', ['completed', 'archived'])
        ->latest('updated_at')
        ->limit(15)
        ->get();
});

$warehouseDeliveries = computed(function () {
    if (! $this->capabilities['warehouse']) {
        return collect();
    }

    return SalesOrder::with(['customer', 'items'])
        ->whereIn('status', ['processing', 'packing'])
        ->latest('updated_at')
        ->limit(10)
        ->get();
});

$warehouseMaterialNeeds = computed(function () {
    if (! $this->capabilities['warehouse']) {
        return collect();
    }

    return ProductionOrder::with(['item'])
        ->whereIn('status', ['material_fulfillment', 'waiting_material'])
        ->latest('updated_at')
        ->limit(10)
        ->get();
});

$salesOrders = computed(function () {
    if (! $this->capabilities['sales']) {
        return collect();
    }

    $user = auth()->user();

    return SalesOrder::with(['customer', 'payments'])
        ->whereNotIn('status', ['completed', 'cancelled', 'void', 'merged', 'archived'])
        ->when($user->hasRole('Staf Sales') && ! $user->hasAnyRole(['Kepala Sales', 'Manager', 'Super Admin']), function ($q) use ($user) {
            if ($user->brand_id) {
                $q->where('brand_id', $user->brand_id);
            } else {
                $q->where('created_by', $user->id);
            }
        })
        ->latest('id')
        ->limit(12)
        ->get();
});

$purchaseQueues = computed(function () {
    if (! $this->capabilities['purchase']) {
        return collect();
    }

    return InventoryRequest::with('item.unit')
        ->whereIn('status', ['draft', 'review'])
        ->latest('id')
        ->limit(10)
        ->get();
});

$financePending = computed(function () {
    if (! $this->capabilities['finance']) {
        return ['pending_sales' => 0, 'balance' => 0];
    }

    return [
        'pending_sales' => SalesPayment::where('status', 'pending')->count(),
        'balance' => FinanceAccount::accessibleBy()->where('is_active', true)->sum('current_balance'),
    ];
});

?>

<div class="space-y-4 sm:space-y-5">
    <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 rounded-2xl p-3.5 sm:p-5 shadow-xs flex flex-col lg:flex-row lg:items-center justify-between gap-3 sm:gap-4">
        <div class="min-w-0">
            <h1 class="text-base sm:text-xl font-bold text-zinc-900 dark:text-white truncate">Meja Kerja: {{ auth()->user()->name }}</h1>
            <p class="text-xs sm:text-sm text-zinc-500 dark:text-zinc-400 mt-1 flex items-center flex-wrap gap-1.5">
                <span>Peran aktif:</span>
                @foreach(auth()->user()->roles as $role)
                    <flux:badge size="sm" color="blue">{{ $role->name }}</flux:badge>
                @endforeach
            </p>
        </div>

        <div class="grid grid-cols-2 sm:flex sm:flex-wrap gap-2">
            @can('sales.order.create')
                <flux:button href="{{ route('sales.orders.create') }}" wire:navigate variant="primary" class="!bg-emerald-600 hover:!bg-emerald-700 !border-emerald-600 !text-white min-h-[38px] justify-center" icon="plus" size="sm">Buat Sales Order</flux:button>
            @endcan
            @can('production.order.view')
                <flux:button href="{{ route('production.orders') }}" wire:navigate variant="outline" icon="wrench-screwdriver" size="sm" class="min-h-[38px] justify-center">Papan Produksi</flux:button>
            @endcan
            @can('inventory.sales.delivery')
                <flux:button href="{{ route('inventory.sales-deliveries') }}" wire:navigate variant="outline" icon="truck" size="sm" class="min-h-[38px] justify-center">Pengiriman Gudang</flux:button>
            @endcan
            @can('finance.inbox.view')
                <flux:button href="{{ route('finance.inbox') }}" wire:navigate variant="outline" icon="banknotes" size="sm" class="min-h-[38px] justify-center">Validasi Pembayaran</flux:button>
            @endcan
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 sm:gap-5">
        {{-- Blok Produksi --}}
        @if($this->capabilities['production'])
            <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 rounded-2xl p-4 shadow-sm space-y-3">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-bold text-zinc-900 dark:text-white flex items-center gap-2">
                        <flux:icon.wrench-screwdriver class="w-4 h-4 text-purple-500" />
                        Tugas Produksi / SPK Aktif ({{ $this->productionTasks->count() }})
                    </h2>
                    <a href="{{ route('production.orders') }}" wire:navigate class="text-xs text-purple-600 hover:underline">Buka Kanban &rarr;</a>
                </div>
                <div class="space-y-2 max-h-[260px] overflow-y-auto pr-1">
                    @forelse($this->productionTasks as $prod)
                        <div class="p-3 rounded-xl bg-zinc-50 dark:bg-zinc-800/50 border border-zinc-200 dark:border-zinc-700 flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="font-mono text-xs font-bold">{{ $prod->order_number }}</span>
                                    <flux:badge size="sm" color="purple">{{ strtoupper(str_replace('_', ' ', $prod->status)) }}</flux:badge>
                                </div>
                                <div class="text-xs font-medium text-zinc-700 dark:text-zinc-300 mt-1 truncate">
                                    {{ $prod->item->name ?? 'Produk' }} ({{ $prod->requested_qty }} unit)
                                </div>
                            </div>
                            <flux:button size="sm" variant="subtle" class="min-h-[36px]" wire:click="$dispatch('open-prod-detail-modal', { orderId: {{ $prod->id }} })">Detail</flux:button>
                        </div>
                    @empty
                        <p class="text-xs text-zinc-500 py-4 text-center">Belum ada SPK produksi aktif.</p>
                    @endforelse
                </div>
            </div>
        @endif

        {{-- Blok Gudang --}}
        @if($this->capabilities['warehouse'])
            <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 rounded-2xl p-4 shadow-sm space-y-3">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-bold text-zinc-900 dark:text-white flex items-center gap-2">
                        <flux:icon.truck class="w-4 h-4 text-amber-500" />
                        Antrean Packing & Bahan Gudang
                    </h2>
                    @can('inventory.sales.delivery')
                        <a href="{{ route('inventory.sales-deliveries') }}" wire:navigate class="text-xs text-amber-600 hover:underline">Buka Pengiriman &rarr;</a>
                    @endcan
                </div>
                <div class="space-y-2 max-h-[260px] overflow-y-auto pr-1">
                    @foreach($this->warehouseDeliveries as $so)
                        <div class="p-3 rounded-xl bg-zinc-50 dark:bg-zinc-800/50 border border-zinc-200 dark:border-zinc-700 flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="font-mono text-xs font-bold">{{ $so->so_number }}</span>
                                    <flux:badge size="sm" color="amber">{{ strtoupper($so->status) }}</flux:badge>
                                </div>
                                <div class="text-xs text-zinc-500 mt-1 truncate">{{ $so->customer->name ?? 'Pelanggan' }} ({{ $so->items->count() }} item)</div>
                            </div>
                            <flux:button size="sm" variant="outline" class="min-h-[36px]" wire:click="$dispatch('open-fulfillment-modal', { orderId: {{ $so->id }} })">Siapkan</flux:button>
                        </div>
                    @endforeach
                    @foreach($this->warehouseMaterialNeeds as $wo)
                        <div class="p-3 rounded-xl bg-purple-50/40 dark:bg-purple-950/20 border border-purple-200 dark:border-purple-800/40 flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <span class="font-mono text-xs font-bold">{{ $wo->order_number }}</span>
                                <div class="text-xs text-zinc-600 dark:text-zinc-300 truncate">Bahan Produksi: {{ $wo->item->name ?? '-' }}</div>
                            </div>
                            <a href="{{ route('inventory.fulfillments') }}" wire:navigate class="text-xs font-semibold text-purple-600 hover:underline">Proses</a>
                        </div>
                    @endforeach
                    @if($this->warehouseDeliveries->isEmpty() && $this->warehouseMaterialNeeds->isEmpty())
                        <p class="text-xs text-zinc-500 py-4 text-center">Antrean gudang sedang kosong.</p>
                    @endif
                </div>
            </div>
        @endif

        {{-- Blok Sales --}}
        @if($this->capabilities['sales'])
            <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 rounded-2xl p-4 shadow-sm space-y-3">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-bold text-zinc-900 dark:text-white flex items-center gap-2">
                        <flux:icon.calculator class="w-4 h-4 text-emerald-500" />
                        Pesanan Penjualan Aktif ({{ $this->salesOrders->count() }})
                    </h2>
                    <a href="{{ route('sales.orders.index') }}" wire:navigate class="text-xs text-emerald-600 hover:underline">Semua SO &rarr;</a>
                </div>
                <div class="space-y-2 max-h-[260px] overflow-y-auto pr-1">
                    @forelse($this->salesOrders as $so)
                        <div class="p-3 rounded-xl bg-zinc-50 dark:bg-zinc-800/50 border border-zinc-200 dark:border-zinc-700 flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="font-mono text-xs font-bold">{{ $so->so_number }}</span>
                                    <flux:badge size="sm" color="blue">{{ strtoupper($so->status) }}</flux:badge>
                                </div>
                                <div class="text-xs text-zinc-600 dark:text-zinc-300 mt-1 truncate">{{ $so->customer->name ?? '-' }}</div>
                            </div>
                            <flux:button size="sm" variant="subtle" class="min-h-[36px]" wire:click="$dispatch('open-detail-modal', { orderId: {{ $so->id }} })">Lacak</flux:button>
                        </div>
                    @empty
                        <p class="text-xs text-zinc-500 py-4 text-center">Belum ada pesanan penjualan aktif.</p>
                    @endforelse
                </div>
            </div>
        @endif

        {{-- Blok Finance --}}
        @if($this->capabilities['finance'])
            <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 rounded-2xl p-4 shadow-sm space-y-3">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-bold text-zinc-900 dark:text-white flex items-center gap-2">
                        <flux:icon.banknotes class="w-4 h-4 text-indigo-500" />
                        Ringkasan Keuangan
                    </h2>
                    <a href="{{ route('finance.dashboard') }}" wire:navigate class="text-xs text-indigo-600 hover:underline">Dashboard Keuangan &rarr;</a>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div class="p-3 rounded-xl bg-zinc-50 dark:bg-zinc-800/50 border border-zinc-200 dark:border-zinc-700">
                        <div class="text-xs text-zinc-500">Total Saldo Kas/Bank</div>
                        <div class="text-lg font-bold text-zinc-900 dark:text-white mt-1">Rp {{ number_format($this->financePending['balance'], 0, ',', '.') }}</div>
                    </div>
                    <div class="p-3 rounded-xl bg-zinc-50 dark:bg-zinc-800/50 border border-zinc-200 dark:border-zinc-700">
                        <div class="text-xs text-zinc-500">Menunggu Validasi</div>
                        <div class="text-lg font-bold text-amber-600 mt-1">{{ $this->financePending['pending_sales'] }} Pembayaran</div>
                    </div>
                </div>
            </div>
        @endif
    </div>

    <livewire:sales-order.detail-modal />
    <livewire:sales-order.fulfillment-modal />
    <livewire:work-order.prod-detail-modal />
</div>
