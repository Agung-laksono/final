<?php

use function Livewire\Volt\{state, computed, on, mount};
use App\Services\BusinessModeService;
use App\Services\InventoryRequestRoutingService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Finance\Models\FinanceAccount;
use Modules\Finance\Models\FinanceTransaction;
use Modules\Finance\Services\FinanceService;
use Modules\Inventory\Models\InventoryRequest;
use Modules\Inventory\Models\Item;
use Modules\Production\Models\ProductionOrder;
use Modules\Purchase\Models\PurchaseOrder;
use Modules\Sales\Models\SalesOrder;
use Modules\Sales\Models\SalesPayment;

state([
    'activeTab' => 'orders', // 'orders' | 'production' | 'procurement' | 'finance' | 'low_stock'
    'showListModal' => false,
    'modalLoaded' => false,
    'statusFilter' => 'all', // 'all' | 'action_needed'
    'search' => '',
]);

$openListModal = function (string $tab = 'orders') {
    $this->activeTab = $tab;
    $this->showListModal = true;
    $this->modalLoaded = true;
};

mount(function () {
    if (is_solo_mode()) {
        app(BusinessModeService::class)->ensureSoloDefaults(auth()->id());
    }
});

on([
    'status-updated' => function () {},
    'transaction-saved' => function () {},
    'refresh-sales-orders' => function () {},
    'refresh-purchase-orders' => function () {},
    'payment-saved' => function () {},
    'maklon-po-created' => function () {},
    'item-saved' => function () {},
    'echo:kanban,KanbanUpdated' => function () {},
]);

$summary = computed(function () {
    $activeSalesCount = SalesOrder::whereNotIn('status', ['completed', 'cancelled', 'void', 'merged', 'archived'])->count();

    $totalReceivable = SalesOrder::with(['payments' => fn ($q) => $q->where('status', 'verified')])
        ->whereNotIn('status', ['draft', 'cancelled', 'rejected', 'void', 'merged', 'archived'])
        ->get()
        ->sum(function ($so) {
            $paid = $so->payments->sum('amount');
            return max(0, (float) ($so->total_amount ?? 0) - (float) $paid);
        });

    $activeProductions = ProductionOrder::whereNotIn('status', ['completed', 'archived'])->get();
    $prodWaitingMaterial = $activeProductions->whereIn('status', ['waiting_material', 'material_fulfillment', 'material_issued'])->count();
    $prodInVendor = $activeProductions->whereIn('status', ['waiting_vendor', 'in_production'])->count();
    $prodReceiving = $activeProductions->where('status', 'receiving')->count();

    $pendingRequestsCount = InventoryRequest::whereIn('status', ['draft', 'review'])->count();
    $activePoCount = PurchaseOrder::whereIn('status', ['draft', 'pending_approval', 'processing', 'partially_received'])->count();
    $pendingSalesPaymentsCount = SalesPayment::where('status', 'pending')->count();

    $cashBalance = FinanceAccount::accessibleBy()->where('is_active', true)->sum('current_balance');
    $monthIncome = FinanceTransaction::where('type', 'income')
        ->whereMonth('transaction_date', now()->month)
        ->whereYear('transaction_date', now()->year)
        ->sum('amount');
    $monthExpense = FinanceTransaction::where('type', 'expense')
        ->whereMonth('transaction_date', now()->month)
        ->whereYear('transaction_date', now()->year)
        ->sum('amount');

    return [
        'active_sales_count' => $activeSalesCount,
        'total_receivable' => $totalReceivable,
        'active_prod_count' => $activeProductions->count(),
        'prod_waiting_material' => $prodWaitingMaterial,
        'prod_in_vendor' => $prodInVendor,
        'prod_receiving' => $prodReceiving,
        'pending_requests_count' => $pendingRequestsCount,
        'active_po_count' => $activePoCount,
        'pending_sales_payments_count' => $pendingSalesPaymentsCount,
        'cash_balance' => $cashBalance,
        'month_income' => $monthIncome,
        'month_expense' => $monthExpense,
    ];
});

$activeOrders = computed(function () {
    $orders = SalesOrder::with(['customer', 'payments', 'items.item'])
        ->whereNotIn('status', ['completed', 'cancelled', 'void', 'merged', 'archived'])
        ->when($this->search, function ($q) {
            $term = '%' . $this->search . '%';
            $q->where(function ($sq) use ($term) {
                $sq->where('so_number', 'like', $term)
                    ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', $term)->orWhere('city', 'like', $term));
            });
        })
        ->orderByRaw('CASE WHEN deadline IS NULL THEN 1 ELSE 0 END, deadline ASC')
        ->latest('id')
        ->limit(25)
        ->get();

    $soNumbers = $orders->pluck('so_number')->filter()->values();
    $prodsByRef = ProductionOrder::with('purchaseOrder.vendor')
        ->whereIn('reference_number', $soNumbers)
        ->whereNotIn('status', ['archived'])
        ->get()
        ->groupBy('reference_number');

    $reqsByRef = InventoryRequest::whereIn('reference_number', $soNumbers)
        ->whereIn('status', ['draft', 'review'])
        ->get()
        ->groupBy('reference_number');

    return $orders->map(function ($order) use ($prodsByRef, $reqsByRef) {
        $prods = $prodsByRef->get($order->so_number, collect());
        $reqs = $reqsByRef->get($order->so_number, collect());
        $verifiedPaid = $order->payments->where('status', 'verified')->sum('amount');

        $order->setAttribute('linked_productions', $prods);
        $order->setAttribute('linked_pending_requests', $reqs);
        $order->setAttribute('verified_paid_amount', $verifiedPaid);

        return $order;
    })->when($this->statusFilter === 'action_needed', function ($collection) {
        return $collection->filter(function ($order) {
            return $order->payment_status !== 'paid'
                || $order->payments->where('status', 'pending')->isNotEmpty()
                || ($order->linked_pending_requests ?? collect())->isNotEmpty()
                || ($order->linked_productions ?? collect())->isNotEmpty();
        })->values();
    });
});

$activeProductions = computed(function () {
    return ProductionOrder::with(['item', 'purchaseOrder.vendor', 'histories'])
        ->whereNotIn('status', ['completed', 'archived'])
        ->when($this->search, function ($q) {
            $term = '%' . $this->search . '%';
            $q->where(function ($sq) use ($term) {
                $sq->where('order_number', 'like', $term)
                    ->orWhere('reference_number', 'like', $term)
                    ->orWhereHas('item', fn ($iq) => $iq->where('name', 'like', $term));
            });
        })
        ->latest('updated_at')
        ->limit(30)
        ->get();
});

$pendingRequests = computed(function () {
    return InventoryRequest::with(['item.unit', 'item.type'])
        ->whereIn('status', ['draft', 'review'])
        ->when($this->search, function ($q) {
            $term = '%' . $this->search . '%';
            $q->where(function ($sq) use ($term) {
                $sq->where('reference_number', 'like', $term)
                    ->orWhereHas('item', fn ($iq) => $iq->where('name', 'like', $term));
            });
        })
        ->latest('id')
        ->limit(25)
        ->get();
});

$activePurchaseOrders = computed(function () {
    return PurchaseOrder::with(['vendor', 'items.item'])
        ->whereIn('status', ['draft', 'pending_approval', 'processing', 'partially_received'])
        ->when($this->search, function ($q) {
            $term = '%' . $this->search . '%';
            $q->where(function ($sq) use ($term) {
                $sq->where('po_number', 'like', $term)
                    ->orWhereHas('vendor', fn ($vq) => $vq->where('name', 'like', $term));
            });
        })
        ->latest('id')
        ->limit(20)
        ->get();
});

$lowStockItems = computed(function () {
    return Item::where('is_active', true)
        ->where('min_stock', '>', 0)
        ->with('unit')
        ->get()
        ->filter(function ($item) {
            $stock = (float) DB::table('item_warehouse')->where('item_id', $item->id)->sum('stock');
            $item->setAttribute('current_total_stock', $stock);
            return $stock <= $item->min_stock;
        })
        ->take(8);
});

$financeAccounts = computed(function () {
    return FinanceAccount::accessibleBy()
        ->where('is_active', true)
        ->orderByDesc('current_balance')
        ->get();
});

$recentFinanceTransactions = computed(function () {
    $accountIds = $this->financeAccounts->pluck('id');
    if ($accountIds->isEmpty()) {
        return collect();
    }

    return FinanceTransaction::with(['account', 'category'])
        ->whereIn('finance_account_id', $accountIds)
        ->when($this->search, function ($q) {
            $term = '%'.$this->search.'%';
            $q->where(function ($sq) use ($term) {
                $sq->where('description', 'like', $term)
                    ->orWhereHas('account', fn ($aq) => $aq->where('name', 'like', $term))
                    ->orWhereHas('category', fn ($cq) => $cq->where('name', 'like', $term));
            });
        })
        ->latest('transaction_date')
        ->latest('id')
        ->limit(20)
        ->get();
});

$pendingSalesPayments = computed(function () {
    return SalesPayment::with(['salesOrder.customer', 'creator', 'financeAccount'])
        ->where('status', 'pending')
        ->when($this->search, function ($q) {
            $term = '%'.$this->search.'%';
            $q->where(function ($sq) use ($term) {
                $sq->whereHas('salesOrder', fn ($soq) => $soq->where('so_number', 'like', $term)
                    ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', $term)))
                    ->orWhereHas('creator', fn ($uq) => $uq->where('name', 'like', $term));
            });
        })
        ->latest('id')
        ->limit(20)
        ->get();
});

$verifySalesPayment = function (int $paymentId) {
    abort_unless(auth()->user()->can('sales.payment.validate') || auth()->user()->hasAnyRole(['Super Admin', 'Manager']), 403);

    $payment = SalesPayment::with(['salesOrder', 'financeAccount'])->find($paymentId);
    if (! $payment || $payment->status !== 'pending') {
        return;
    }

    if (! $payment->finance_account_id) {
        \Flux::toast('Rekening tujuan belum ditentukan pada pembayaran ini.', variant: 'warning');
        return;
    }

    app(FinanceService::class)->approveSalesPayment($payment, $payment->finance_account_id, auth()->id());
    \Flux::toast('Pembayaran berhasil divalidasi & masuk ke saldo kas.', variant: 'success');
    $this->dispatch('status-updated');
    $this->dispatch('payment-saved');
};

$rejectSalesPayment = function (int $paymentId) {
    abort_unless(auth()->user()->can('sales.payment.validate') || auth()->user()->hasAnyRole(['Super Admin', 'Manager']), 403);

    $payment = SalesPayment::with(['salesOrder'])->find($paymentId);
    if (! $payment || $payment->status !== 'pending') {
        return;
    }

    app(FinanceService::class)->rejectPayment($payment, 'Ditolak oleh verifikator dari Kokpit', auth()->id());
    \Flux::toast('Pembayaran ditolak.', variant: 'warning');
    $this->dispatch('status-updated');
    $this->dispatch('payment-saved');
};

$routeToPurchase = function ($requestId) {
    abort_unless(auth()->user()->can('inventory.request.update') || auth()->user()->hasAnyRole(['Super Admin', 'Manager']), 403);

    $queue = app(InventoryRequestRoutingService::class)->routeToPurchase((int) $requestId, auth()->id());
    if ($queue) {
        \Flux::toast('Kebutuhan barang dialihkan ke Antrean Belanja (PO).', variant: 'success');
    }
};

$routeToProduction = function ($requestId) {
    abort_unless(auth()->user()->can('inventory.request.update') || auth()->user()->hasAnyRole(['Super Admin', 'Manager']), 403);

    $routing = app(InventoryRequestRoutingService::class);
    $readiness = $routing->checkProductionReadiness((int) $requestId);

    if (! $readiness['ready']) {
        if ($readiness['reason'] === 'custom_bom' && $readiness['request']) {
            $this->dispatch('open-custom-bom-modal', requestId: $readiness['request']->id, qty: $readiness['request']->requested_qty);
            return;
        }
        if ($readiness['reason'] === 'missing_recipe') {
            \Flux::toast('Produk ini belum memiliki Resep Produksi (BOM) aktif. Silakan buat resep terlebih dahulu atau pilih Beli/PO.', variant: 'warning');
            return;
        }
        return;
    }

    $result = $routing->routeToProduction(
        requestId: (int) $requestId,
        autoConsumeNonLabeled: ! is_area_delegated('warehouse'),
        actorId: auth()->id()
    );

    if ($result['order']) {
        if ($result['has_deficit']) {
            \Flux::toast("SPK {$result['order']->order_number} dibuat. Bahan baku kurang — kebutuhan bahan otomatis diterbitkan!", variant: 'warning');
        } elseif ($result['has_labeled_materials']) {
            \Flux::toast("SPK {$result['order']->order_number} dibuat. Wajib scan/input ID barcode bahan baku sebelum mulai.", variant: 'info');
            $this->dispatch('open-prod-fulfillment-modal', orderId: $result['order']->id);
        } else {
            \Flux::toast("SPK {$result['order']->order_number} berhasil dibuat & siap dikerjakan.", variant: 'success');
        }
    }
};

$startMaklon = function ($prodId) {
    abort_unless(auth()->user()->can('production.order.create') || auth()->user()->can('production.order.update'), 403);

    $token = Str::random(40);
    Cache::put('maklon_create_'.$token, [(int) $prodId], now()->addMinutes(30));

    return $this->redirectRoute('production.orders.maklon.create', ['token' => $token], navigate: true);
};

?>

<div
    x-data="{
        modalLoading: false,
        pendingTab: '{{ $activeTab }}',
        init() {
            this.$wire.$watch('activeTab', (val) => {
                this.pendingTab = val;
            });
        },
        openInstant(tab) {
            this.pendingTab = tab;
            this.modalLoading = true;
            try {
                if (window.Flux && typeof window.Flux.modal === 'function') {
                    window.Flux.modal('cockpit-list-modal').show();
                } else if (this.$flux && typeof this.$flux.modal === 'function') {
                    this.$flux.modal('cockpit-list-modal').show();
                }
            } catch (e) {}
            this.$wire.openListModal(tab).finally(() => {
                this.modalLoading = false;
            });
        },
        closeInstant() {
            this.modalLoading = false;
            try {
                if (window.Flux && typeof window.Flux.modal === 'function') {
                    window.Flux.modal('cockpit-list-modal').close();
                } else if (this.$flux && typeof this.$flux.modal === 'function') {
                    this.$flux.modal('cockpit-list-modal').close();
                }
            } catch (e) {}
            this.$wire.set('showListModal', false);
        }
    }"
    class="space-y-3 sm:space-y-4"
>
    {{-- Header + Mode Indicator --}}
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-2.5 sm:gap-4 bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 rounded-2xl p-3 sm:p-5 shadow-xs">
        <div class="min-w-0">
            <div class="flex items-center gap-2 flex-wrap">
                <h1 class="text-base sm:text-xl font-bold text-zinc-900 dark:text-white">Kokpit Operasional</h1>
                <flux:badge size="sm" color="{{ is_solo_mode() ? 'indigo' : (is_gradual_mode() ? 'amber' : 'emerald') }}">
                    {{ is_solo_mode() ? 'Mode Solo (1 Orang)' : (is_gradual_mode() ? 'Mode Bertahap (+1 Tim)' : 'Mode Tim Penuh') }}
                </flux:badge>
            </div>
            <p class="hidden sm:block text-xs sm:text-sm text-zinc-500 dark:text-zinc-400 mt-1">
                Pantau progres pemesanan, produksi pengrajin/maklon, kebutuhan belanja, dan posisi kas dari satu tempat.
            </p>
        </div>

        {{-- 4 Quick Actions (2x2 Thumb-friendly di HP, 4-col di Tablet, Inline di Desktop) --}}
        <div class="grid grid-cols-2 sm:grid-cols-4 lg:flex lg:flex-wrap gap-2">
            @can('sales.order.create')
                <flux:button href="{{ route('sales.orders.create') }}" wire:navigate variant="primary" class="!bg-emerald-600 hover:!bg-emerald-700 !border-emerald-600 !text-white min-h-[40px] justify-center" icon="plus" size="sm">
                    <span class="sm:hidden">SO Baru</span>
                    <span class="hidden sm:inline">Pesanan Baru (SO)</span>
                </flux:button>
            @endcan
            @can('purchase.order.create')
                <flux:button href="{{ route('purchase.orders.create') }}" wire:navigate variant="primary" class="!bg-blue-600 hover:!bg-blue-700 !border-blue-600 !text-white min-h-[40px] justify-center" icon="shopping-cart" size="sm">
                    <span class="sm:hidden">Belanja PO</span>
                    <span class="hidden sm:inline">Catat Belanja (PO)</span>
                </flux:button>
            @endcan
            <flux:button type="button" wire:click="$dispatch('open-quick-transaction-modal', { type: 'expense' })" variant="outline" icon="banknotes" size="sm" class="min-h-[40px] justify-center">
                Catat Kas
            </flux:button>
            @can('inventory.item.create')
                <flux:button type="button" wire:click="$dispatch('open-item-modal')" variant="ghost" icon="cube" size="sm" class="min-h-[40px] justify-center border border-zinc-200 dark:border-zinc-700 lg:border-transparent">
                    + Produk
                </flux:button>
            @endcan
        </div>
    </div>

    {{-- 4 KPI Operational Cards (2x2 di HP, 4-col di Tablet & Desktop) --}}
    {{-- 4 KPI Operational Cards (2x2 di HP & Tablet Portrait agar angka tidak terpotong, 4-col di Desktop/Tablet Landscape) --}}
    @php $s = $this->summary; @endphp
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-3.5">
        <button type="button" @click="openInstant('orders')" class="text-left bg-white dark:bg-zinc-900 border {{ $showListModal && $activeTab === 'orders' ? 'border-emerald-500 ring-1 ring-emerald-500' : 'border-zinc-200 dark:border-zinc-700' }} rounded-xl p-2.5 sm:p-4 shadow-xs hover:border-emerald-400 active:scale-[0.99] transition-all min-w-0 group">
            <div class="flex items-center justify-between gap-1.5">
                <span class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-zinc-500 truncate">Pesanan Aktif</span>
                <span class="p-1.5 sm:p-2 rounded-lg bg-emerald-50 dark:bg-emerald-900/30 text-emerald-600 dark:text-emerald-400 shrink-0">
                    <flux:icon.clipboard-document-list class="w-3.5 h-3.5 sm:w-4 sm:h-4" />
                </span>
            </div>
            <div class="text-lg sm:text-2xl font-black text-zinc-900 dark:text-white mt-1 sm:mt-2 truncate">{{ $s['active_sales_count'] }} <span class="text-[11px] sm:text-xs font-medium text-zinc-500">SO</span></div>
            <div class="flex items-center justify-between gap-1 mt-1">
                <span class="text-[11px] sm:text-xs text-zinc-500 truncate">Piutang: <strong class="text-amber-600 dark:text-amber-400">Rp {{ number_format($s['total_receivable'], 0, ',', '.') }}</strong></span>
                <span class="text-[10px] font-semibold text-emerald-600 dark:text-emerald-400 shrink-0 opacity-80 group-hover:opacity-100">Buka &rarr;</span>
            </div>
        </button>

        @if(is_production_enabled())
        <button type="button" @click="openInstant('production')" class="text-left bg-white dark:bg-zinc-900 border {{ $showListModal && $activeTab === 'production' ? 'border-purple-500 ring-1 ring-purple-500' : 'border-zinc-200 dark:border-zinc-700' }} rounded-xl p-2.5 sm:p-4 shadow-xs hover:border-purple-400 active:scale-[0.99] transition-all min-w-0 group">
            <div class="flex items-center justify-between gap-1.5">
                <span class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-zinc-500 truncate">Produksi</span>
                <span class="p-1.5 sm:p-2 rounded-lg bg-purple-50 dark:bg-purple-900/30 text-purple-600 dark:text-purple-400 shrink-0">
                    <flux:icon.wrench-screwdriver class="w-3.5 h-3.5 sm:w-4 sm:h-4" />
                </span>
            </div>
            <div class="text-lg sm:text-2xl font-black text-zinc-900 dark:text-white mt-1 sm:mt-2 truncate">{{ $s['active_prod_count'] }} <span class="text-[11px] sm:text-xs font-medium text-zinc-500">SPK</span></div>
            <div class="flex items-center justify-between gap-1 mt-1">
                <span class="text-[11px] sm:text-xs text-zinc-500 truncate">
                    Bhn: <strong>{{ $s['prod_waiting_material'] }}</strong> • Prs: <strong>{{ $s['prod_in_vendor'] }}</strong> • QC: <strong>{{ $s['prod_receiving'] }}</strong>
                </span>
                <span class="text-[10px] font-semibold text-purple-600 dark:text-purple-400 shrink-0 opacity-80 group-hover:opacity-100">Buka &rarr;</span>
            </div>
        </button>
        @endif

        <button type="button" @click="openInstant('procurement')" class="text-left bg-white dark:bg-zinc-900 border {{ $showListModal && $activeTab === 'procurement' ? 'border-sky-500 ring-1 ring-sky-500' : 'border-zinc-200 dark:border-zinc-700' }} rounded-xl p-2.5 sm:p-4 shadow-xs hover:border-sky-400 active:scale-[0.99] transition-all min-w-0 group">
            <div class="flex items-center justify-between gap-1.5">
                <span class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-zinc-500 truncate">Stok & PO</span>
                <span class="p-1.5 sm:p-2 rounded-lg bg-sky-50 dark:bg-sky-900/30 text-sky-600 dark:text-sky-400 shrink-0">
                    <flux:icon.shopping-cart class="w-3.5 h-3.5 sm:w-4 sm:h-4" />
                </span>
            </div>
            <div class="text-lg sm:text-2xl font-black text-zinc-900 dark:text-white mt-1 sm:mt-2 truncate">{{ $s['pending_requests_count'] }} <span class="text-[11px] sm:text-xs font-medium text-zinc-500">butuh</span></div>
            <div class="flex items-center justify-between gap-1 mt-1">
                <span class="text-[11px] sm:text-xs text-zinc-500 truncate">PO berjalan: <strong class="text-sky-600 dark:text-sky-400">{{ $s['active_po_count'] }} PO</strong></span>
                <span class="text-[10px] font-semibold text-sky-600 dark:text-sky-400 shrink-0 opacity-80 group-hover:opacity-100">Buka &rarr;</span>
            </div>
        </button>

        <button type="button" @click="openInstant('finance')" class="text-left bg-white dark:bg-zinc-900 border {{ $showListModal && $activeTab === 'finance' ? 'border-indigo-500 ring-1 ring-indigo-500' : 'border-zinc-200 dark:border-zinc-700' }} rounded-xl p-2.5 sm:p-4 shadow-xs hover:border-indigo-400 active:scale-[0.99] transition-all min-w-0 group">
            <div class="flex items-center justify-between gap-1.5">
                <span class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-zinc-500 truncate">Saldo Kas</span>
                <span class="p-1.5 sm:p-2 rounded-lg bg-indigo-50 dark:bg-indigo-900/30 text-indigo-600 dark:text-indigo-400 shrink-0">
                    <flux:icon.banknotes class="w-3.5 h-3.5 sm:w-4 sm:h-4" />
                </span>
            </div>
            <div class="text-base sm:text-2xl font-black text-zinc-900 dark:text-white mt-1 sm:mt-2 truncate" title="Rp {{ number_format($s['cash_balance'], 0, ',', '.') }}">Rp {{ number_format($s['cash_balance'], 0, ',', '.') }}</div>
            <div class="flex items-center justify-between gap-1 mt-1">
                <span class="text-[11px] sm:text-xs text-zinc-500 truncate">
                    @if($s['pending_sales_payments_count'] > 0)
                        <span class="text-amber-600 dark:text-amber-400 font-bold">{{ $s['pending_sales_payments_count'] }} butuh validasi</span>
                    @else
                        Masuk: <span class="text-emerald-600 font-semibold">+{{ number_format($s['month_income'], 0, ',', '.') }}</span>
                    @endif
                </span>
                <span class="text-[10px] font-semibold text-indigo-600 dark:text-indigo-400 shrink-0 opacity-80 group-hover:opacity-100">Buka &rarr;</span>
            </div>
        </button>
    </div>

    {{-- Ringkasan Antrean Kerja (1 Layar Compact — Daftar Detail dibuka di Modal) --}}
    <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 rounded-2xl p-3 sm:p-4 shadow-xs space-y-2.5">
        <div class="flex items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-bold text-zinc-900 dark:text-white">Daftar Kerja Operasional</h2>
                <p class="hidden sm:block text-xs text-zinc-500 dark:text-zinc-400">Ketuk salah satu daftar atau kartu KPI di atas untuk memproses item di jendela modal tanpa menggulir halaman.</p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
            <button type="button" @click="openInstant('orders')" class="p-2.5 sm:p-3 rounded-xl border border-emerald-200/80 dark:border-emerald-900/50 bg-emerald-50/40 dark:bg-emerald-950/20 hover:border-emerald-400 active:scale-[0.99] transition-all flex items-center justify-between gap-3 text-left">
                <div class="min-w-0">
                    <div class="text-xs sm:text-sm font-bold text-zinc-900 dark:text-white truncate">Progres Pemesanan</div>
                    <div class="text-[11px] sm:text-xs text-zinc-500 dark:text-zinc-400 mt-0.5 truncate">{{ $s['active_sales_count'] }} SO aktif berjalan</div>
                </div>
                <flux:badge size="sm" color="emerald" class="shrink-0">Buka Daftar</flux:badge>
            </button>

            @if(is_production_enabled())
                <button type="button" @click="openInstant('production')" class="p-2.5 sm:p-3 rounded-xl border border-purple-200/80 dark:border-purple-900/50 bg-purple-50/40 dark:bg-purple-950/20 hover:border-purple-400 active:scale-[0.99] transition-all flex items-center justify-between gap-3 text-left">
                    <div class="min-w-0">
                        <div class="text-xs sm:text-sm font-bold text-zinc-900 dark:text-white truncate">Produksi & Pengrajin</div>
                        <div class="text-[11px] sm:text-xs text-zinc-500 dark:text-zinc-400 mt-0.5 truncate">{{ $s['active_prod_count'] }} SPK aktif</div>
                    </div>
                    <flux:badge size="sm" color="purple" class="shrink-0">Buka Daftar</flux:badge>
                </button>
            @endif

            <button type="button" @click="openInstant('procurement')" class="p-2.5 sm:p-3 rounded-xl border border-sky-200/80 dark:border-sky-900/50 bg-sky-50/40 dark:bg-sky-950/20 hover:border-sky-400 active:scale-[0.99] transition-all flex items-center justify-between gap-3 text-left {{ is_production_enabled() ? 'sm:col-span-2 lg:col-span-1' : '' }}">
                <div class="min-w-0">
                    <div class="text-xs sm:text-sm font-bold text-zinc-900 dark:text-white truncate">Kebutuhan Stok & PO</div>
                    <div class="text-[11px] sm:text-xs text-zinc-500 dark:text-zinc-400 mt-0.5 truncate">{{ $s['pending_requests_count'] }} defisit &bull; {{ $s['active_po_count'] }} PO aktif</div>
                </div>
                <flux:badge size="sm" color="sky" class="shrink-0">Buka Daftar</flux:badge>
            </button>
        </div>

        @if($this->lowStockItems->isNotEmpty())
            <button type="button" @click="openInstant('low_stock')" class="w-full p-2.5 sm:p-3 rounded-xl border border-rose-200 dark:border-rose-900/40 bg-rose-50/60 dark:bg-rose-950/20 hover:border-rose-400 transition-colors flex items-center justify-between gap-3 text-left">
                <div class="flex items-center gap-2 min-w-0">
                    <flux:icon.exclamation-triangle class="w-4 h-4 text-rose-500 shrink-0" />
                    <span class="text-xs sm:text-sm font-semibold text-rose-900 dark:text-rose-200 truncate">
                        Perhatian: {{ $this->lowStockItems->count() }} Barang Stok Menipis
                    </span>
                </div>
                <span class="text-xs font-bold text-rose-600 dark:text-rose-400 shrink-0 pr-10 sm:pr-0">Cek Daftar &rarr;</span>
            </button>
        @endif
    </div>

    {{-- Modal Radar Progres Operasional Full-Screen dengan Tombol Kembali di Kiri Atas & Skeleton Instan --}}
    <flux:modal name="cockpit-list-modal" wire:model="showListModal" wire:key="cockpit-list-modal" variant="bare" :closable="false" style="width: 100vw; height: 100dvh; max-width: none; max-height: none; margin: 0;" class="!fixed !inset-0 !w-screen !h-dvh !max-w-none !max-h-none !m-0 !p-0 !rounded-none !border-0 !shadow-none bg-zinc-50 dark:bg-zinc-950">
        <div class="flex flex-col w-full h-dvh bg-zinc-50 dark:bg-zinc-950">
            {{-- Modal Header + Back Arrow + Tabs + Filter/Search --}}
            <div class="p-3.5 sm:px-6 sm:py-4 border-b border-zinc-200 dark:border-zinc-800 space-y-3 bg-white dark:bg-zinc-900 shrink-0">
                <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <flux:button type="button" variant="subtle" icon="arrow-left" size="sm" aria-label="Kembali" @click="closeInstant()" class="min-w-[38px] min-h-[38px] !px-2.5 shrink-0" />
                        <flux:heading size="lg" class="!mb-0 text-base sm:text-lg truncate">Daftar Kerja Operasional</flux:heading>
                    </div>
                </div>

                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-2.5">
                    <div class="grid grid-cols-2 sm:flex sm:flex-wrap items-center gap-1.5 min-w-0">
                        <button type="button" @click="openInstant('orders')"
                            :class="pendingTab === 'orders' ? 'bg-emerald-600 text-white shadow-xs' : 'bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-200 dark:hover:bg-zinc-700'"
                            class="whitespace-nowrap px-2.5 sm:px-3 py-2 rounded-lg text-xs font-bold transition-colors text-center">
                            <span class="sm:hidden">Pesanan ({{ $s['active_sales_count'] }})</span>
                            <span class="hidden sm:inline">Progres Pemesanan ({{ $s['active_sales_count'] }})</span>
                        </button>
                        @if(is_production_enabled())
                        <button type="button" @click="openInstant('production')"
                            :class="pendingTab === 'production' ? 'bg-purple-600 text-white shadow-xs' : 'bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-200 dark:hover:bg-zinc-700'"
                            class="whitespace-nowrap px-2.5 sm:px-3 py-2 rounded-lg text-xs font-bold transition-colors text-center">
                            <span class="sm:hidden">Produksi ({{ $s['active_prod_count'] }})</span>
                            <span class="hidden sm:inline">Progres Produksi &amp; Pengrajin ({{ $s['active_prod_count'] }})</span>
                        </button>
                        @endif
                        <button type="button" @click="openInstant('procurement')"
                            :class="pendingTab === 'procurement' ? 'bg-sky-600 text-white shadow-xs' : 'bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-200 dark:hover:bg-zinc-700'"
                            class="whitespace-nowrap px-2.5 sm:px-3 py-2 rounded-lg text-xs font-bold transition-colors text-center">
                            <span class="sm:hidden">Stok &amp; PO ({{ $s['pending_requests_count'] + $s['active_po_count'] }})</span>
                            <span class="hidden sm:inline">Kebutuhan Stok &amp; PO ({{ $s['pending_requests_count'] + $s['active_po_count'] }})</span>
                        </button>
                        <button type="button" @click="openInstant('finance')"
                            :class="pendingTab === 'finance' ? 'bg-indigo-600 text-white shadow-xs' : 'bg-zinc-100 dark:bg-zinc-800 text-indigo-600 dark:text-indigo-300 hover:bg-indigo-50 dark:hover:bg-indigo-950/30'"
                            class="whitespace-nowrap px-2.5 sm:px-3 py-2 rounded-lg text-xs font-bold transition-colors text-center">
                            Saldo Kas @if($s['pending_sales_payments_count'] > 0) ({{ $s['pending_sales_payments_count'] }} Validasi) @endif
                        </button>
                        @if($this->lowStockItems->isNotEmpty())
                        <button type="button" @click="openInstant('low_stock')"
                            :class="pendingTab === 'low_stock' ? 'bg-rose-600 text-white shadow-xs' : 'bg-zinc-100 dark:bg-zinc-800 text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/30'"
                            class="whitespace-nowrap px-2.5 sm:px-3 py-2 rounded-lg text-xs font-bold transition-colors text-center">
                            Stok Menipis ({{ $this->lowStockItems->count() }})
                        </button>
                        @endif
                    </div>

                    <div wire:key="cockpit-filter-bar" x-show="pendingTab !== 'low_stock'" class="flex flex-col sm:flex-row sm:items-center gap-2 w-full lg:w-auto shrink-0">
                        <div wire:key="cockpit-status-filter" x-show="pendingTab === 'orders'" class="flex items-center bg-zinc-100 dark:bg-zinc-800 p-0.5 rounded-lg border border-zinc-200 dark:border-zinc-700 shrink-0 self-start sm:self-auto">
                            <button type="button" wire:click="$set('statusFilter', 'all')" class="px-2.5 py-1 rounded-md text-[11px] font-semibold transition-colors {{ $statusFilter === 'all' ? 'bg-white dark:bg-zinc-900 text-zinc-900 dark:text-white shadow-xs' : 'text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200' }}">
                                Semua
                            </button>
                            <button type="button" wire:click="$set('statusFilter', 'action_needed')" class="px-2.5 py-1 rounded-md text-[11px] font-semibold transition-colors {{ $statusFilter === 'action_needed' ? 'bg-white dark:bg-zinc-900 text-amber-700 dark:text-amber-300 shadow-xs' : 'text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200' }}">
                                Perlu Tindakan
                            </button>
                        </div>
                        <div class="w-full sm:w-64 lg:w-72">
                            <flux:input wire:model.live.debounce.300ms="search" size="sm" icon="magnifying-glass" placeholder="Cari no. SO, SPK, produk, pelanggan..." />
                        </div>
                    </div>
                </div>
            </div>

            {{-- Modal Scrollable Body Full Width --}}
            <div class="p-3.5 sm:px-6 sm:py-5 overflow-y-auto flex-1 space-y-3 bg-zinc-50/40 dark:bg-zinc-950/30">
                {{-- SKELETON LOADER (Tampil 0ms saat modal dibuka atau berpindah tab) --}}
                <div x-show="modalLoading || ! $wire.modalLoaded" class="space-y-4 animate-pulse" aria-hidden="true">
                    <div x-show="pendingTab === 'finance'" class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                        @for($k = 0; $k < 3; $k++)
                            <div class="p-3.5 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 space-y-2">
                                <div class="h-3 w-24 rounded bg-zinc-200 dark:bg-zinc-800"></div>
                                <div class="h-6 w-36 rounded bg-zinc-200 dark:bg-zinc-800"></div>
                            </div>
                        @endfor
                    </div>

                    @for($i = 0; $i < 5; $i++)
                        <div class="p-3.5 sm:p-4 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="space-y-2 flex-1 min-w-0">
                                <div class="flex items-center gap-2">
                                    <div class="h-4 w-24 rounded bg-zinc-200 dark:bg-zinc-800"></div>
                                    <div class="h-4 w-16 rounded-full bg-zinc-200 dark:bg-zinc-800"></div>
                                    <div class="h-4 w-20 rounded-full bg-zinc-200 dark:bg-zinc-800"></div>
                                </div>
                                <div class="h-4 w-2/3 sm:w-1/2 rounded bg-zinc-200 dark:bg-zinc-800"></div>
                                <div class="h-3 w-1/2 sm:w-1/3 rounded bg-zinc-200 dark:bg-zinc-800"></div>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <div class="h-9 w-24 rounded-lg bg-zinc-200 dark:bg-zinc-800"></div>
                                <div class="h-9 w-20 rounded-lg bg-zinc-200 dark:bg-zinc-800"></div>
                            </div>
                        </div>
                    @endfor
                </div>

                <div x-show="! modalLoading && $wire.modalLoaded" wire:loading.class="opacity-60 transition-opacity" wire:target="statusFilter,search" class="space-y-3">
                @if($modalLoaded || $activeTab !== 'orders')
                {{-- TAB 1: ORDERS --}}
                @if($activeTab === 'orders')
                <div wire:key="cockpit-panel-orders" class="space-y-3">
                    @forelse($this->activeOrders as $order)
                        @php
                            $prods = $order->linked_productions ?? collect();
                            $pendingReqs = $order->linked_pending_requests ?? collect();
                            $pendingPayCount = $order->payments->where('status', 'pending')->count();
                            $paid = (float) ($order->verified_paid_amount ?? 0);
                            $total = (float) ($order->total_amount ?? 0);
                            $payPercent = $total > 0 ? min(100, round(($paid / $total) * 100)) : 0;
                        @endphp
                        <div class="p-3.5 sm:p-4 rounded-xl border border-zinc-200 dark:border-zinc-700/80 bg-zinc-50/50 dark:bg-zinc-800/40 flex flex-col lg:flex-row lg:items-center justify-between gap-3 sm:gap-4 hover:border-emerald-300 dark:hover:border-emerald-700 transition-colors">
                            <div class="space-y-1.5 flex-1 min-w-0">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="font-mono text-sm font-bold text-zinc-900 dark:text-white">{{ $order->so_number }}</span>
                                    <flux:badge size="sm" color="blue">{{ strtoupper(str_replace('_', ' ', $order->status)) }}</flux:badge>
                                    @if($order->payment_status === 'paid')
                                        <flux:badge size="sm" color="emerald">Lunas</flux:badge>
                                    @elseif($order->payment_status === 'partial')
                                        <flux:badge size="sm" color="amber">DP {{ $payPercent }}%</flux:badge>
                                    @else
                                        <flux:badge size="sm" color="rose">Belum Bayar</flux:badge>
                                    @endif
                                    @if($pendingPayCount > 0)
                                        <flux:badge size="sm" color="amber">{{ $pendingPayCount }} Pending Validasi</flux:badge>
                                    @endif
                                    @if($pendingReqs->isNotEmpty())
                                        <flux:badge size="sm" color="orange">{{ $pendingReqs->count() }} Item Defisit</flux:badge>
                                    @endif
                                    @if($prods->isNotEmpty())
                                        <flux:badge size="sm" color="purple">{{ $prods->count() }} SPK</flux:badge>
                                    @endif
                                </div>

                                <div class="text-sm font-semibold text-zinc-800 dark:text-zinc-200 truncate">
                                    {{ $order->customer->name ?? 'Pelanggan' }}
                                    @if($order->customer?->city)
                                        <span class="text-xs font-normal text-zinc-500">&bull; {{ $order->customer->city }}</span>
                                    @endif
                                </div>

                                <div class="text-xs text-zinc-500 flex flex-wrap items-center gap-x-3 gap-y-1">
                                    <span>{{ $order->items->count() }} item</span>
                                    <span>Total: <strong class="text-zinc-800 dark:text-zinc-200">Rp {{ number_format($total, 0, ',', '.') }}</strong></span>
                                    @if($order->deadline)
                                        <span class="{{ \Carbon\Carbon::parse($order->deadline)->isPast() ? 'text-rose-600 font-bold' : 'text-zinc-500' }}">
                                            Deadline: {{ \Carbon\Carbon::parse($order->deadline)->format('d M Y') }}
                                        </span>
                                    @endif
                                </div>

                                @if($total > 0)
                                    <div class="pt-1 max-w-md">
                                        <div class="flex justify-between text-[10px] text-zinc-500 mb-0.5">
                                            <span>Terbayar: Rp {{ number_format($paid, 0, ',', '.') }}</span>
                                            <span class="font-semibold">{{ $payPercent }}%</span>
                                        </div>
                                        <div class="w-full bg-zinc-200 dark:bg-zinc-700 rounded-full h-1.5 overflow-hidden">
                                            <div class="{{ $payPercent >= 100 ? 'bg-emerald-500' : 'bg-amber-500' }} h-1.5 rounded-full transition-all" style="width: {{ $payPercent }}%"></div>
                                        </div>
                                    </div>
                                @endif
                            </div>

                            <div class="grid grid-cols-2 sm:flex sm:flex-wrap items-center gap-2 shrink-0">
                                <flux:button size="sm" variant="primary" icon="eye" wire:click="$dispatch('open-detail-modal', { orderId: {{ $order->id }} })" class="min-h-[38px] justify-center {{ $order->payment_status === 'paid' && $pendingPayCount === 0 ? 'col-span-2' : '' }}">
                                    Lacak & Proses
                                </flux:button>
                                @if($pendingPayCount > 0)
                                    <flux:button size="sm" variant="outline" icon="check-circle" wire:click="$dispatch('open-payment-modal', { orderId: {{ $order->id }} })" class="min-h-[38px] justify-center border-amber-300 text-amber-700 dark:border-amber-700 dark:text-amber-300">
                                        Validasi Bayar
                                    </flux:button>
                                @elseif($order->payment_status !== 'paid')
                                    <flux:button size="sm" variant="outline" icon="banknotes" wire:click="$dispatch('open-payment-modal', { orderId: {{ $order->id }} })" class="min-h-[38px] justify-center">
                                        Bayar
                                    </flux:button>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="py-10 text-center text-sm text-zinc-500">
                            Belum ada pesanan aktif. Klik <strong>+ SO Baru</strong> untuk mulai mencatat pesanan.
                        </div>
                    @endforelse
                </div>

            {{-- TAB 2: PRODUCTION --}}
            @elseif($activeTab === 'production')
                <div wire:key="cockpit-panel-production" class="space-y-3">
                    @forelse($this->activeProductions as $prod)
                        <div class="p-3.5 sm:p-4 rounded-xl border border-zinc-200 dark:border-zinc-700/80 bg-zinc-50/50 dark:bg-zinc-800/40 flex flex-col lg:flex-row lg:items-center justify-between gap-3 sm:gap-4">
                            <div class="space-y-1.5 flex-1 min-w-0">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="font-mono text-sm font-bold text-zinc-900 dark:text-white">{{ $prod->order_number }}</span>
                                    <flux:badge size="sm" color="purple">{{ strtoupper(str_replace('_', ' ', $prod->status)) }}</flux:badge>
                                    @if($prod->phase_type)
                                        <flux:badge size="sm" color="blue">Fase: {{ ucfirst($prod->phase_type) }}</flux:badge>
                                    @endif
                                    @if($prod->reference_number)
                                        <span class="text-xs font-mono text-zinc-500">Ref: {{ $prod->reference_number }}</span>
                                    @endif
                                </div>
                                <div class="text-sm font-semibold text-zinc-800 dark:text-zinc-200">
                                    {{ $prod->item->name ?? 'Barang' }} ({{ $prod->requested_qty }} unit)
                                </div>
                                <div class="text-xs text-zinc-500 flex flex-wrap gap-2 sm:gap-3">
                                    <span>Vendor / Pengrajin: <strong class="text-zinc-700 dark:text-zinc-300">{{ $prod->purchaseOrder?->vendor?->name ?? 'Belum dipilih / Internal' }}</strong></span>
                                    @if(count($prod->completed_phases) > 0)
                                        <span class="text-emerald-600 dark:text-emerald-400">
                                            Fase selesai: {{ collect($prod->completed_phases)->pluck('phase')->implode(', ') }}
                                        </span>
                                    @endif
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-2 shrink-0 pt-2 border-t border-zinc-200/70 dark:border-zinc-700/50 lg:pt-0 lg:border-0">
                                <flux:button size="sm" variant="subtle" icon="document-text" wire:click="$dispatch('open-prod-detail-modal', { orderId: {{ $prod->id }} })" class="min-h-[36px]">
                                    Detail
                                </flux:button>
                                @if(in_array($prod->status, ['waiting_material', 'material_fulfillment']))
                                    <flux:button size="sm" variant="outline" icon="archive-box" wire:click="$dispatch('open-prod-fulfillment-modal', { orderId: {{ $prod->id }} })" class="min-h-[36px]">
                                        Penuhi Bahan
                                    </flux:button>
                                @endif
                                @if($prod->status === 'material_issued')
                                    <flux:button size="sm" variant="primary" icon="check-circle" wire:click="$dispatch('open-material-receipt-modal', { orderId: {{ $prod->id }} })" class="min-h-[36px]">
                                        Terima Bahan
                                    </flux:button>
                                @endif
                                @if($prod->status === 'in_production')
                                    <flux:button size="sm" variant="primary" icon="check" wire:click="$dispatch('open-finish-phase-modal', { orderId: {{ $prod->id }}, phase: '{{ $prod->purchase_order_id ? 'maklon' : 'internal' }}' })" class="min-h-[36px]">
                                        Selesaikan Fase
                                    </flux:button>
                                @endif
                                @if($prod->status === 'waiting_vendor')
                                    <flux:button size="sm" variant="primary" icon="wrench-screwdriver" wire:click="startMaklon({{ $prod->id }})" class="min-h-[36px]">
                                        Pilih Pengrajin
                                    </flux:button>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="py-10 text-center text-sm text-zinc-500">
                            Tidak ada pekerjaan produksi yang sedang berjalan.
                        </div>
                    @endforelse
                </div>

            {{-- TAB 3: PROCUREMENT --}}
            @elseif($activeTab === 'procurement')
                <div wire:key="cockpit-panel-procurement" class="space-y-6">
                    <div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-zinc-500 mb-3">Kebutuhan Stok / Bahan Menunggu Tindakan (Opsi A)</h3>
                        <div class="space-y-2.5">
                            @forelse($this->pendingRequests as $req)
                                <div class="p-3.5 rounded-xl border border-amber-200 dark:border-amber-800/50 bg-amber-50/40 dark:bg-amber-950/20 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span class="font-semibold text-sm text-zinc-900 dark:text-white">{{ $req->item->name ?? 'Barang' }}</span>
                                            <flux:badge size="sm" color="amber">Kurang {{ $req->requested_qty }} {{ $req->item->unit->name ?? 'pcs' }}</flux:badge>
                                            @if($req->reference_number)
                                                <span class="text-xs font-mono text-zinc-500">Ref: {{ $req->reference_number }}</span>
                                            @endif
                                        </div>
                                        @if($req->notes)
                                            <p class="text-xs text-zinc-500 mt-1 line-clamp-2 sm:line-clamp-1">{{ $req->notes }}</p>
                                        @endif
                                    </div>
                                    <div class="flex flex-wrap gap-2 shrink-0 pt-2 border-t border-amber-200/70 dark:border-amber-800/40 sm:pt-0 sm:border-0">
                                        @if(is_production_enabled())
                                            <flux:button size="sm" variant="primary" icon="wrench-screwdriver" wire:click="routeToProduction({{ $req->id }})" class="min-h-[36px] flex-1 sm:flex-none justify-center">
                                                Buat Produksi
                                            </flux:button>
                                        @endif
                                        <flux:button size="sm" variant="outline" icon="shopping-cart" wire:click="routeToPurchase({{ $req->id }})" class="min-h-[36px] flex-1 sm:flex-none justify-center">
                                            Buat PO Belanja
                                        </flux:button>
                                    </div>
                                </div>
                            @empty
                                <div class="py-6 text-center text-xs text-zinc-500 border border-dashed border-zinc-200 dark:border-zinc-700 rounded-xl">
                                    Semua kebutuhan stok sudah dialihkan.
                                </div>
                            @endforelse
                        </div>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-3 gap-2">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-zinc-500">Purchase Order (PO) Berjalan</h3>
                            <a href="{{ route('purchase.orders.kanban') }}" wire:navigate class="text-xs text-sky-600 hover:underline font-medium shrink-0">Buka Daftar PO &rarr;</a>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            @forelse($this->activePurchaseOrders as $po)
                                <div class="p-3.5 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50/50 dark:bg-zinc-800/40 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="flex items-center justify-between sm:justify-start gap-2 flex-wrap">
                                            <div class="flex items-center gap-2 flex-wrap">
                                                <span class="font-mono text-xs font-bold text-zinc-900 dark:text-white">{{ $po->po_number }}</span>
                                                <flux:badge size="sm" color="sky">{{ strtoupper(str_replace('_', ' ', $po->status)) }}</flux:badge>
                                            </div>
                                            <span class="text-xs font-bold text-zinc-900 dark:text-white sm:hidden">Rp {{ number_format($po->total_amount ?? 0, 0, ',', '.') }}</span>
                                        </div>
                                        <div class="text-xs text-zinc-600 dark:text-zinc-300 mt-1 truncate">{{ $po->vendor->name ?? 'Vendor' }}</div>
                                    </div>
                                    <div class="flex items-center justify-end gap-2 shrink-0 pt-2 border-t border-zinc-200/70 dark:border-zinc-700/50 sm:pt-0 sm:border-0">
                                        <div class="text-right mr-1 hidden sm:block">
                                            <div class="text-xs font-bold text-zinc-900 dark:text-white">Rp {{ number_format($po->total_amount ?? 0, 0, ',', '.') }}</div>
                                        </div>
                                        <flux:button size="sm" variant="subtle" icon="eye" wire:click="$dispatch('open-purchase-detail-modal', { orderId: {{ $po->id }} })" class="min-h-[36px]">
                                            Detail
                                        </flux:button>
                                        @if(in_array($po->status, ['processing', 'partially_received']))
                                            <flux:button size="sm" variant="primary" class="!bg-blue-600 hover:!bg-blue-700 !border-blue-600 !text-white min-h-[36px]" icon="cube" wire:click="$dispatch('open-receipt-modal', { orderId: {{ $po->id }} })">
                                                Terima
                                            </flux:button>
                                        @endif
                                    </div>
                                </div>
                            @empty
                                <div class="col-span-full py-6 text-center text-xs text-zinc-500 border border-dashed border-zinc-200 dark:border-zinc-700 rounded-xl">
                                    Tidak ada PO aktif saat ini.
                                </div>
                            @endforelse
                        </div>
                    </div>
                </div>
            @elseif($activeTab === 'finance')
                {{-- TAB 4: SALDO KAS & REKENING --}}
                <div wire:key="cockpit-panel-finance" class="space-y-5">
                    {{-- Ringkasan Arus Kas Bulan Ini + Quick Buttons --}}
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                        <div class="p-3 rounded-xl border border-indigo-200 dark:border-indigo-900/50 bg-indigo-50/50 dark:bg-indigo-950/20">
                            <div class="text-[11px] font-semibold uppercase tracking-wider text-indigo-600 dark:text-indigo-400">Total Saldo Aktif</div>
                            <div class="text-base sm:text-lg font-black text-zinc-900 dark:text-white mt-0.5">Rp {{ number_format($s['cash_balance'], 0, ',', '.') }}</div>
                        </div>
                        <div class="p-3 rounded-xl border border-emerald-200 dark:border-emerald-900/50 bg-emerald-50/50 dark:bg-emerald-950/20">
                            <div class="text-[11px] font-semibold uppercase tracking-wider text-emerald-600 dark:text-emerald-400">Pemasukan Bulan Ini</div>
                            <div class="text-base sm:text-lg font-black text-emerald-700 dark:text-emerald-300 mt-0.5">+Rp {{ number_format($s['month_income'], 0, ',', '.') }}</div>
                        </div>
                        <div class="p-3 rounded-xl border border-rose-200 dark:border-rose-900/50 bg-rose-50/50 dark:bg-rose-950/20">
                            <div class="text-[11px] font-semibold uppercase tracking-wider text-rose-600 dark:text-rose-400">Pengeluaran Bulan Ini</div>
                            <div class="text-base sm:text-lg font-black text-rose-700 dark:text-rose-300 mt-0.5">-Rp {{ number_format($s['month_expense'], 0, ',', '.') }}</div>
                        </div>
                    </div>

                    {{-- Pembayaran Pelanggan Menunggu Validasi --}}
                    @if($this->pendingSalesPayments->isNotEmpty() && (auth()->user()->can('sales.payment.validate') || auth()->user()->hasAnyRole(['Super Admin', 'Manager'])))
                        <div class="space-y-2.5">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-amber-700 dark:text-amber-400">
                                Pembayaran Pelanggan Menunggu Validasi ({{ $this->pendingSalesPayments->count() }})
                            </h3>
                            <div class="space-y-2">
                                @foreach($this->pendingSalesPayments as $pmt)
                                    <div class="p-3 rounded-xl border border-amber-200 dark:border-amber-800/60 bg-amber-50/50 dark:bg-amber-950/20 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                        <div class="flex items-start gap-3 min-w-0">
                                            @if($pmt->proof_path)
                                                <button type="button" @click="$dispatch('open-lightbox', { url: '{{ Storage::url($pmt->proof_path) }}' })" class="shrink-0 w-12 h-12 rounded-lg overflow-hidden border border-amber-200 dark:border-amber-800 hover:opacity-80 transition" title="Lihat Bukti Transfer">
                                                    <img src="{{ Storage::url($pmt->proof_path) }}" class="w-full h-full object-cover" />
                                                </button>
                                            @endif
                                            <div class="min-w-0 space-y-0.5">
                                                <div class="flex items-center gap-1.5 flex-wrap">
                                                    <span class="font-mono text-xs font-bold text-zinc-900 dark:text-white">{{ $pmt->salesOrder->so_number ?? '-' }}</span>
                                                    <flux:badge size="sm" color="amber">Pending</flux:badge>
                                                    <span class="text-xs font-extrabold text-emerald-700 dark:text-emerald-300">Rp {{ number_format($pmt->amount ?? 0, 0, ',', '.') }}</span>
                                                </div>
                                                <div class="text-xs text-zinc-700 dark:text-zinc-300 truncate">
                                                    {{ $pmt->salesOrder->customer->name ?? 'Pelanggan' }} &bull; {{ $pmt->financeAccount->name ?? '-' }} ({{ strtoupper($pmt->payment_method ?? 'transfer') }})
                                                </div>
                                                <div class="text-[11px] text-zinc-500">
                                                    Diinput: <strong>{{ $pmt->creator->name ?? 'Staf' }}</strong> &bull; {{ \Carbon\Carbon::parse($pmt->payment_date)->format('d M Y') }}
                                                </div>
                                            </div>
                                        </div>
                                        <div class="flex items-center gap-2 shrink-0 pt-2 border-t border-amber-200/70 dark:border-amber-800/40 sm:pt-0 sm:border-0">
                                            <flux:button size="sm" variant="primary" icon="check" wire:click="verifySalesPayment({{ $pmt->id }})" wire:confirm="Validasi pembayaran ini dan masukkan ke saldo kas?">
                                                Validasi
                                            </flux:button>
                                            <flux:button size="sm" variant="danger" icon="x-mark" wire:click="rejectSalesPayment({{ $pmt->id }})" wire:confirm="Tolak pembayaran ini?">
                                                Tolak
                                            </flux:button>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    {{-- Aksi Cepat Catat Kas --}}
                    <div class="grid grid-cols-2 gap-2">
                        <flux:button type="button" size="sm" variant="primary" class="!bg-emerald-600 hover:!bg-emerald-700 !border-emerald-600 !text-white min-h-[38px] justify-center" icon="plus" wire:click="$dispatch('open-quick-transaction-modal', { type: 'income' })">
                            Catat Kas Masuk
                        </flux:button>
                        <flux:button type="button" size="sm" variant="outline" class="min-h-[38px] justify-center" icon="minus" wire:click="$dispatch('open-quick-transaction-modal', { type: 'expense' })">
                            Catat Pengeluaran
                        </flux:button>
                    </div>

                    {{-- Rincian Rekening / Dompet --}}
                    <div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-zinc-500 mb-2.5">Rincian Rekening &amp; Dompet ({{ $this->financeAccounts->count() }})</h3>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            @forelse($this->financeAccounts as $acc)
                                <div class="p-3 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span class="text-xs sm:text-sm font-bold text-zinc-900 dark:text-white truncate">{{ $acc->name }}</span>
                                            <flux:badge size="sm" color="{{ $acc->type === 'cash' ? 'amber' : 'indigo' }}">{{ strtoupper($acc->type ?? 'CASH') }}</flux:badge>
                                        </div>
                                        @if($acc->account_number)
                                            <div class="text-[11px] font-mono text-zinc-500 mt-0.5 truncate">{{ $acc->account_number }}</div>
                                        @endif
                                    </div>
                                    <div class="text-xs sm:text-sm font-extrabold text-zinc-900 dark:text-white shrink-0">
                                        Rp {{ number_format($acc->current_balance ?? 0, 0, ',', '.') }}
                                    </div>
                                </div>
                            @empty
                                <div class="col-span-full py-6 text-center text-xs text-zinc-500 border border-dashed border-zinc-200 dark:border-zinc-700 rounded-xl">
                                    Belum ada akun kas atau bank aktif.
                                </div>
                            @endforelse
                        </div>
                    </div>

                    {{-- Mutasi Transaksi Terakhir --}}
                    <div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-zinc-500 mb-2.5">Mutasi Transaksi Terakhir</h3>
                        <div class="space-y-2">
                            @forelse($this->recentFinanceTransactions as $trx)
                                <div class="p-3 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <flux:badge size="sm" color="{{ $trx->type === 'income' ? 'emerald' : ($trx->type === 'expense' ? 'rose' : 'zinc') }}">
                                                {{ $trx->type === 'income' ? 'Masuk' : ($trx->type === 'expense' ? 'Keluar' : 'Transfer') }}
                                            </flux:badge>
                                            <span class="text-xs font-semibold text-zinc-800 dark:text-zinc-200 truncate">
                                                {{ $trx->category->name ?? ($trx->account->name ?? 'Transaksi Kas') }}
                                            </span>
                                            <span class="text-[11px] text-zinc-400">&bull; {{ \Carbon\Carbon::parse($trx->transaction_date)->format('d M Y') }}</span>
                                        </div>
                                        <div class="text-[11px] sm:text-xs text-zinc-500 mt-0.5 truncate">
                                            {{ $trx->account->name ?? '-' }}{{ $trx->description ? ' — '.$trx->description : '' }}
                                        </div>
                                    </div>
                                    <div class="text-xs sm:text-sm font-bold shrink-0 {{ $trx->type === 'income' ? 'text-emerald-600 dark:text-emerald-400' : ($trx->type === 'expense' ? 'text-rose-600 dark:text-rose-400' : 'text-zinc-700 dark:text-zinc-300') }}">
                                        {{ $trx->type === 'income' ? '+' : ($trx->type === 'expense' ? '-' : '') }}Rp {{ number_format($trx->amount ?? 0, 0, ',', '.') }}
                                    </div>
                                </div>
                            @empty
                                <div class="py-6 text-center text-xs text-zinc-500 border border-dashed border-zinc-200 dark:border-zinc-700 rounded-xl">
                                    Belum ada riwayat transaksi kas.
                                </div>
                            @endforelse
                        </div>
                    </div>
                </div>
            @else
                {{-- TAB 5: STOK MENIPIS --}}
                <div wire:key="cockpit-panel-low-stock" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
                    @forelse($this->lowStockItems as $item)
                        <div class="p-3 rounded-xl bg-rose-50/50 dark:bg-rose-950/20 border border-rose-200 dark:border-rose-900/40 flex items-center justify-between gap-2">
                            <div class="min-w-0">
                                <div class="text-xs sm:text-sm font-semibold text-zinc-900 dark:text-zinc-100 truncate">{{ $item->name }}</div>
                                <div class="text-[11px] text-zinc-500 truncate">Batas Min: {{ $item->min_stock }} {{ $item->unit->name ?? 'pcs' }}</div>
                            </div>
                            <flux:badge size="sm" color="rose" class="shrink-0">{{ $item->current_total_stock }}</flux:badge>
                        </div>
                    @empty
                        <div class="col-span-full py-8 text-center text-xs text-zinc-500">
                            Semua stok barang aman di atas batas minimum.
                        </div>
                    @endforelse
                </div>
                @endif
                @endif
                </div>
            </div>

            {{-- Modal Sticky Footer --}}
            <div class="px-3.5 sm:px-6 py-3 border-t border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 flex items-center justify-between gap-2 shrink-0">
                <div>
                    @if($activeTab === 'orders')
                        <a href="{{ route('sales.orders.index') }}" wire:navigate class="text-xs font-semibold text-emerald-600 hover:underline">Buka Halaman Penjualan (SO) &rarr;</a>
                    @elseif($activeTab === 'production')
                        <a href="{{ route('production.orders') }}" wire:navigate class="text-xs font-semibold text-purple-600 hover:underline">Buka Papan Produksi &rarr;</a>
                    @elseif($activeTab === 'procurement')
                        <a href="{{ route('inventory.requests') }}" wire:navigate class="text-xs font-semibold text-sky-600 hover:underline">Buka Pivot Permintaan Barang &rarr;</a>
                    @elseif($activeTab === 'finance')
                        <a href="{{ route('finance.dashboard') }}" wire:navigate class="text-xs font-semibold text-indigo-600 hover:underline">Buka Halaman Keuangan &rarr;</a>
                    @else
                        <a href="{{ route('inventory.items') }}" wire:navigate class="text-xs font-semibold text-rose-600 hover:underline">Kelola Data Barang &rarr;</a>
                    @endif
                </div>
                <flux:button type="button" size="sm" variant="subtle" @click="closeInstant()">Tutup</flux:button>
            </div>
        </div>
    </flux:modal>

    {{-- Embedded Modals for Direct Inline Execution from Cockpit --}}
    <livewire:sales-order.detail-modal />
    <livewire:sales-order.payment-modal />
    <livewire:sales-order.fulfillment-modal />
    <livewire:sales-order.shipping-modal />
    <livewire:sales-order.completed-modal />
    <livewire:work-order.prod-detail-modal />
    <livewire:work-order.fulfillment-modal />
    <livewire:work-order.material-receipt-modal />
    <livewire:work-order.po-detail-modal />
    <livewire:work-order.split-order-modal />
    <livewire:work-order.finish-phase-modal />
    <livewire:order.detail-modal />
    <livewire:order.receipt-modal />
    <livewire:request.custom-bom-modal />
    <livewire:finance.quick-transaction-modal />
    <livewire:global.item-form-modal />
    <livewire:print-label-modal />
</div>
