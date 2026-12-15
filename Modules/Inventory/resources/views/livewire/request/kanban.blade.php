<?php
use function Livewire\Volt\{state, layout, title, computed, on, usesPagination, mount};
use Modules\Inventory\Models\InventoryRequest;
use Modules\Purchase\Models\PurchaseQueue;
use Modules\Production\Models\ProductionOrder;
use Illuminate\Support\Str;

usesPagination(theme: 'tailwind');

layout('layouts.app');
title('Pivot Permintaan Barang');

state([
    'viewMode' => 'kanban',
    'columns' => [
        'draft' => ['title' => 'Permintaan Baru', 'color' => 'amber'],
        'review' => ['title' => 'Sedang Ditinjau', 'color' => 'blue'],
        'routed' => ['title' => 'Telah Dialihkan', 'color' => 'emerald'],
        'archived' => ['title' => 'Arsip', 'color' => 'zinc'],
        'rejected' => ['title' => 'Ditolak', 'color' => 'red'],
    ],
    'search' => '',
    'typeFilter' => 'all', // 'all', 'produk_jadi', 'bahan_baku', 'custom'
    'promptItemId' => null,
    'transparent_columns' => false,
    'woTargetRequestId' => null,
    'woTargetItemName' => '',
    'woTargetQty' => 1,
    'woNotes' => '',
    'rejectTargetId' => null,
    'rejectTargetName' => '',
    'columnLimits' => [],
]);

mount(function () {
    $this->viewMode = session()->get('inventory_request_view_mode', 'kanban');
    $limits = [];
    foreach ($this->columns as $key => $col) {
        $limits[$key] = 24;
    }
    $this->columnLimits = $limits;
});

$loadMoreColumn = function ($status) {
    $limits = $this->columnLimits;
    if (!isset($limits[$status])) {
        $limits[$status] = 24;
    }
    $limits[$status] += 24;
    $this->columnLimits = $limits;
};

$updatedViewMode = function ($value) {
    session()->put('inventory_request_view_mode', $value);
};

$setTypeFilter = function ($filter) {
    $this->typeFilter = $filter;
};

$getBaseQuery = function () {
    $query = InventoryRequest::query();

    if ($this->search) {
        $term = '%' . trim((string) $this->search) . '%';
        $query->where(function ($q) use ($term) {
            $q->where('reference_number', 'like', $term)
                ->orWhereHas('item', function ($q2) use ($term) {
                    $q2->where('name', 'like', $term)
                        ->orWhere('code', 'like', $term)
                        ->orWhere('alias', 'like', $term);
                });
        });
    }

    if ($this->typeFilter === 'produk_jadi') {
        $query->whereHas('item.type', fn ($q) => $q->where('name', 'like', '%produk jadi%'));
    } elseif ($this->typeFilter === 'bahan_baku') {
        $query->where(function ($q) {
            $q->whereHas('item.type', fn ($q2) => $q2->where('name', 'not like', '%produk jadi%'))
                ->orWhereHas('item', fn ($q2) => $q2->whereNull('type_id'));
        });
    } elseif ($this->typeFilter === 'custom') {
        $query->where('notes', 'like', '%[CUSTOM]%');
    }

    return $query;
};

$tableRequests = computed(function () {
    if ($this->viewMode !== 'table') {
        return null;
    }

    return $this->getBaseQuery()
        ->with(['item', 'item.type', 'item.unit', 'productionOrder', 'purchaseQueue'])
        ->latest()
        ->paginate(15);
});

$requests = computed(function () {
    if ($this->viewMode !== 'kanban') {
        return [];
    }

    $ids = [];
    foreach ($this->columns as $status => $col) {
        $limit = $this->columnLimits[$status] ?? 24;
        $q = clone $this->getBaseQuery();

        $ids = array_merge($ids, $q->where('status', $status)->latest('updated_at')->limit($limit)->pluck('id')->toArray());
    }

    if (empty($ids)) {
        return collect();
    }

    return InventoryRequest::with(['item', 'item.type', 'item.unit', 'item.warehouses', 'productionOrder', 'purchaseQueue'])
        ->whereIn('id', $ids)
        ->get()
        ->sortByDesc('updated_at')
        ->groupBy('status');
});

$cardMetadata = computed(function () {
    if ($this->viewMode !== 'kanban') {
        return ['sales_orders' => collect(), 'recipes' => collect()];
    }

    $allRequests = collect($this->requests)->flatten(1);
    if ($allRequests->isEmpty()) {
        return ['sales_orders' => collect(), 'recipes' => collect()];
    }

    $refNumbers = $allRequests->pluck('reference_number')->filter()->unique()->values()->all();
    $itemIds = $allRequests->pluck('item_id')->filter()->unique()->values()->all();

    $salesOrders = empty($refNumbers)
        ? collect()
        : \Modules\Sales\Models\SalesOrder::with('customer')
            ->whereIn('so_number', $refNumbers)
            ->get()
            ->keyBy('so_number');

    $recipes = empty($itemIds)
        ? collect()
        : \Modules\Production\Models\ProductionRecipe::withCount('items')
            ->whereIn('item_id', $itemIds)
            ->where('is_active', true)
            ->get()
            ->keyBy('item_id');

    return [
        'sales_orders' => $salesOrders,
        'recipes' => $recipes,
    ];
});

$routeToPurchase = function ($requestId) {
    abort_unless(auth()->user()->can('inventory.request.update'), 403);

    $queue = app(\App\Services\InventoryRequestRoutingService::class)->routeToPurchase((int) $requestId, auth()->id());
    if ($queue) {
        \Flux::toast('Berhasil dialihkan ke Antrean Pembelian.', variant: 'success');
    }
};

$openCreateWoModal = function ($requestId) {
    abort_unless(auth()->user()->can('inventory.request.update'), 403);
    
    $req = InventoryRequest::with('item')->find($requestId);
    if ($req && $req->status !== 'routed') {
        // Intercept Custom BOM for Make-To-Order
        $isCustom = str_contains($req->notes ?? '', '[CUSTOM]');
        
        // Pengecekan BOM di awal (Front-loading)
        if (!$isCustom) {
            $recipeExists = \Modules\Production\Models\ProductionRecipe::where('item_id', $req->item_id)
                ->where('is_active', true)
                ->exists();
                
            if (!$recipeExists) {
                // Simpan state agar setelah resep dibuat, kita bisa otomatis membuka modal WO
                $this->woTargetRequestId = $req->id;
                $this->woTargetItemName = $req->item->name;
                $this->woTargetQty = $req->requested_qty;
                $this->promptItemId = $req->item_id;
                
                \Flux::modal('recipe-prompt')->show();
                return;
            }
        }

        $this->woTargetRequestId = $req->id;
        $this->woTargetItemName = $req->item->name;
        $this->woTargetQty = $req->requested_qty;
        $this->woNotes = '';
        \Flux::modal('create-wo-modal')->show();
    }
};

$confirmRouteToProduction = function () {
    abort_unless(auth()->user()->can('inventory.request.update'), 403);

    $routing = app(\App\Services\InventoryRequestRoutingService::class);
    $req = InventoryRequest::with('item')->find($this->woTargetRequestId);

    if ($req && $req->status !== 'routed') {
        if (str_contains($req->notes ?? '', '[CUSTOM]')) {
            \Flux::modal('create-wo-modal')->close();
            $this->dispatch('open-custom-bom-modal', requestId: $req->id, qty: $this->woTargetQty);
            return;
        }

        $result = $routing->routeToProduction(
            requestId: $req->id,
            targetQty: (int) $this->woTargetQty,
            notes: (string) $this->woNotes,
            autoConsumeNonLabeled: ! is_area_delegated('warehouse'),
            actorId: auth()->id()
        );

        \Flux::modal('create-wo-modal')->close();

        if ($result['has_deficit']) {
            \Flux::toast('Dialihkan ke Produksi. PERINGATAN: Bahan baku kurang, tiket permohonan bahan telah diterbitkan otomatis!', variant: 'warning');
        } elseif ($result['has_labeled_materials']) {
            \Flux::toast('Dialihkan ke Produksi. Wajib scan/input ID barcode bahan baku sebelum mulai.', variant: 'info');
        } else {
            \Flux::toast('Berhasil dialihkan ke Antrean Produksi. Bahan baku terpantau aman.', variant: 'success');
        }
    }
};

$review = function ($requestId) {
    abort_unless(auth()->user()->can('inventory.request.update'), 403);
    $req = InventoryRequest::find($requestId);
    if ($req) {
        $req->status = 'review';
        $req->save();
        \App\Events\KanbanUpdated::safeDispatch('inventory_request');
        \Flux::toast('Permintaan sedang ditinjau.', variant: 'success');
    }
};

$confirmReject = function ($requestId) {
    abort_unless(auth()->user()->can('inventory.request.update'), 403);
    $req = InventoryRequest::with('item')->find($requestId);
    if (! $req) {
        return;
    }
    $this->rejectTargetId = $req->id;
    $this->rejectTargetName = ($req->item?->name ?? 'Barang') . ($req->reference_number ? " ({$req->reference_number})" : '');
    \Flux::modal('confirm-reject-request')->show();
};

$executeReject = function () {
    abort_unless(auth()->user()->can('inventory.request.update'), 403);
    if ($this->rejectTargetId) {
        $req = InventoryRequest::find($this->rejectTargetId);
        if ($req) {
            $req->status = 'rejected';
            $req->save();
            \App\Events\KanbanUpdated::safeDispatch('inventory_request');
            \Flux::toast('Permintaan ditolak.', variant: 'warning');
        }
    }
    $this->rejectTargetId = null;
    $this->rejectTargetName = '';
    \Flux::modal('confirm-reject-request')->close();
};

$reject = function ($requestId) {
    abort_unless(auth()->user()->can('inventory.request.update'), 403);
    $req = InventoryRequest::find($requestId);
    if ($req) {
        $req->status = 'rejected';
        $req->save();
        \App\Events\KanbanUpdated::safeDispatch('inventory_request');
    }
};

$archive = function ($requestId) {
    abort_unless(auth()->user()->can('inventory.request.update'), 403);
    $req = InventoryRequest::find($requestId);
    if ($req) {
        $req->status = 'archived';
        $req->save();
        \App\Events\KanbanUpdated::safeDispatch('inventory_request');
        \Flux::toast('Tiket diarsipkan.', variant: 'success');
    }
};

on([
    'echo:kanban,KanbanUpdated' => function () {},
    'status-updated' => function () {},
    'recipe-saved' => function () {
        // Jika user baru saja membuat BOM karena ditolak saat akan membuat WO
        if ($this->promptItemId && $this->woTargetRequestId) {
            $this->promptItemId = null; // Reset flag
            // Buka kembali modal WO agar flow tidak terputus
            \Flux::modal('create-wo-modal')->show();
        }
    }
]);
?>

<div>
<x-kanban.board class="bg-pattern-inventory" componentId="inventory_request" :viewMode="$viewMode" title="Pivot Permintaan Barang" subtitle="Hub pusat penentuan alur defisit barang (Beli vs Produksi).">
    
    <x-slot:header_actions>
        @php
            $filterOptions = [
                'all' => 'Semua',
                'produk_jadi' => 'Produk Jadi',
                'bahan_baku' => 'Bahan Baku',
                'custom' => 'Custom',
            ];
            $isFilterActive = $typeFilter !== 'all';
            $activeFilterLabel = $filterOptions[$typeFilter] ?? 'Semua';
        @endphp

        {{-- Mode Floating/Dock layar super lebar: segmented inline | Mode Sidebar & Tablet Horizontal: Icon Filter Dropdown --}}
        <div class="hidden 2xl:flex in-data-[layout-mode=sidebar]:hidden! items-center bg-zinc-100 dark:bg-zinc-800/80 p-0.5 rounded-lg border border-zinc-200 dark:border-zinc-700 shrink-0">
            @foreach($filterOptions as $fKey => $fLabel)
                <button type="button"
                        wire:click="setTypeFilter('{{ $fKey }}')"
                        class="px-2.5 py-1 rounded-md text-[11px] font-semibold transition-colors {{ $typeFilter === $fKey ? 'bg-white dark:bg-zinc-900 text-zinc-900 dark:text-white shadow-xs' : 'text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200' }}">
                    {{ $fLabel }}
                </button>
            @endforeach
        </div>

        <flux:dropdown position="bottom" align="end" class="2xl:hidden in-data-[layout-mode=sidebar]:inline-flex! shrink-0">
            <button type="button"
                    title="Filter: {{ $activeFilterLabel }}"
                    aria-label="Filter: {{ $activeFilterLabel }}"
                    class="relative inline-flex items-center justify-center w-8 h-8 rounded-lg border transition-colors {{ $isFilterActive ? 'border-sky-300 dark:border-sky-700 bg-sky-50 dark:bg-sky-950/40 text-sky-600 dark:text-sky-400' : 'border-zinc-200/80 dark:border-zinc-700/80 bg-zinc-50/80 dark:bg-zinc-800/80 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-700/80 hover:text-zinc-900 dark:hover:text-white' }}">
                <flux:icon.funnel class="w-4 h-4 shrink-0" />
                @if($isFilterActive)
                    <span class="absolute -top-1 -right-1 w-2.5 h-2.5 rounded-full bg-sky-500 border-2 border-white dark:border-zinc-900"></span>
                @endif
            </button>

            <flux:menu class="w-48">
                <div class="px-2.5 py-1.5 text-[10px] font-bold uppercase tracking-wider text-zinc-400 dark:text-zinc-500">
                    Filter Tipe Barang
                </div>
                @foreach($filterOptions as $fKey => $fLabel)
                    <flux:menu.item wire:click="setTypeFilter('{{ $fKey }}')"
                                    class="{{ $typeFilter === $fKey ? 'bg-sky-50! dark:bg-sky-950/40! text-sky-700! dark:text-sky-300! font-semibold' : '' }}">
                        <div class="flex items-center justify-between w-full gap-2">
                            <span>{{ $fLabel }}</span>
                            @if($typeFilter === $fKey)
                                <flux:icon.check class="w-3.5 h-3.5 text-sky-600 dark:text-sky-400 shrink-0" />
                            @endif
                        </div>
                    </flux:menu.item>
                @endforeach
            </flux:menu>
        </flux:dropdown>

        <div class="flex border border-zinc-200 dark:border-zinc-700 rounded-lg overflow-hidden shrink-0">
            <button type="button" wire:click="$set('viewMode', 'kanban')" class="p-1 sm:p-1.5 px-2 transition-colors {{ $viewMode === 'kanban' ? 'bg-zinc-100 dark:bg-zinc-800 text-zinc-900 dark:text-white' : 'text-zinc-500 hover:bg-zinc-50 dark:hover:bg-zinc-800/50' }}" title="Tampilan Kanban">
                <flux:icon.view-columns class="w-4 h-4" />
            </button>
            <button type="button" wire:click="$set('viewMode', 'table')" class="p-1 sm:p-1.5 px-2 transition-colors {{ $viewMode === 'table' ? 'bg-zinc-100 dark:bg-zinc-800 text-zinc-900 dark:text-white' : 'text-zinc-500 hover:bg-zinc-50 dark:hover:bg-zinc-800/50' }}" title="Tampilan Tabel">
                <flux:icon.table-cells class="w-4 h-4" />
            </button>
        </div>

        @can('inventory.request.create')
            <flux:button variant="primary" size="sm" icon="plus" wire:click="$dispatch('open-create-request-modal')" class="px-2 sm:px-4 shrink-0">
                <span class="hidden sm:inline">Buat Permintaan</span>
                <span class="sm:hidden text-xs">Buat</span>
            </flux:button>
        @endcan
    </x-slot:header_actions>

    @php
        $metaBundle = $this->cardMetadata;
        $soMap = $metaBundle['sales_orders'] ?? collect();
        $recipeMap = $metaBundle['recipes'] ?? collect();
    @endphp

    @foreach($columns as $statusKey => $column)
        @php
            $defaultCollapsed = in_array($statusKey, ['archived', 'rejected']);
            $colItems = $this->requests[$statusKey] ?? [];
        @endphp
        <x-kanban.column
            :statusKey="$statusKey"
            :column="$column"
            :componentId="'inv'"
            :count="count($colItems)"
            :defaultCollapsed="$defaultCollapsed"
        >
            @forelse($colItems as $req)
                @php
                    $isCustom = str_contains($req->notes ?? '', '[CUSTOM]');
                    $cleanNotes = trim(str_replace([' [CUSTOM]', '[CUSTOM]'], '', (string) ($req->notes ?? '')));
                    $isBoilerplate = str_starts_with($cleanNotes, 'Auto-Generated:')
                        || str_starts_with($cleanNotes, 'Defisit stok untuk pesanan pelanggan');

                    $typeName = trim($req->item?->type?->name ?? '');
                    $isProdukJadi = strtolower($typeName) === 'produk jadi';
                    $unitName = $req->item?->unit?->name ?? 'pcs';
                    $soMeta = $req->reference_number ? $soMap->get($req->reference_number) : null;
                    $recipeMeta = $isProdukJadi ? $recipeMap->get($req->item_id) : null;

                    $deadlineBadge = null;
                    if ($soMeta?->deadline) {
                        $dlDate = \Carbon\Carbon::parse($soMeta->deadline)->startOfDay();
                        $diffDays = (int) \Carbon\Carbon::now()->startOfDay()->diffInDays($dlDate, false);
                        if ($diffDays < 0) {
                            $deadlineBadge = ['text' => 'Terlewat ' . abs($diffDays) . 'h', 'class' => 'bg-red-50 text-red-700 border-red-200 dark:bg-red-950/40 dark:text-red-300 dark:border-red-800'];
                        } elseif ($diffDays === 0) {
                            $deadlineBadge = ['text' => 'Hari ini', 'class' => 'bg-red-50 text-red-700 border-red-200 dark:bg-red-950/40 dark:text-red-300 dark:border-red-800'];
                        } elseif ($diffDays <= 3) {
                            $deadlineBadge = ['text' => 'Sisa ' . $diffDays . 'h', 'class' => 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800'];
                        } else {
                            $deadlineBadge = ['text' => 'Sisa ' . $diffDays . 'h', 'class' => 'bg-zinc-100 text-zinc-600 border-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:border-zinc-700'];
                        }
                    }
                @endphp

                <div wire:key="req-{{ $req->id }}"
                     @click="activeId = '{{ $req->id }}'"
                     :class="{ 'opacity-50 pointer-events-none animate-pulse grayscale': processingId == '{{ $req->id }}' }"
                     class="bg-white dark:bg-zinc-900 p-3.5 rounded-xl shadow-sm border transition-all duration-300 {{ $isCustom ? 'border-amber-400 dark:border-amber-500 shadow-amber-500/15 hover:border-amber-500' : 'border-zinc-200 dark:border-zinc-700 hover:border-blue-400 dark:hover:border-blue-500' }} relative overflow-hidden space-y-2.5">
                    @if($isCustom)
                        <div class="absolute top-0 right-0 w-24 h-24 pointer-events-none opacity-35 dark:opacity-20">
                            <div class="absolute inset-0 bg-gradient-to-bl from-amber-400 to-transparent"></div>
                        </div>
                    @endif

                    {{-- Baris 1: Referensi + Tipe + Custom --}}
                    <div class="flex items-start justify-between gap-2 relative z-10">
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <span wire:click="$dispatch('open-request-detail-modal', { requestId: {{ $req->id }} })"
                                  class="cursor-pointer text-[11px] font-mono font-bold bg-zinc-100 dark:bg-zinc-800 px-1.5 py-0.5 rounded border border-zinc-200 dark:border-zinc-700 hover:bg-blue-100 hover:text-blue-700 transition-colors"
                                  title="Lihat Detail Permintaan">
                                {{ $req->reference_number }}
                            </span>
                            @if($isCustom)
                                <span class="text-[9px] font-black uppercase tracking-wider text-white bg-gradient-to-r from-amber-500 to-orange-500 px-1.5 py-0.5 rounded shadow-xs flex items-center gap-0.5">
                                    <flux:icon.sparkles class="w-2.5 h-2.5" /> Custom
                                </span>
                            @endif
                        </div>
                        <flux:badge size="sm" color="{{ $isProdukJadi ? 'purple' : 'blue' }}" class="shrink-0">
                            {{ $typeName !== '' ? $typeName : 'Belum Bertipe' }}
                        </flux:badge>
                    </div>

                    {{-- Info Pelanggan & Deadline SO (jika berasal dari SO) --}}
                    @if($soMeta)
                        <div class="flex items-center justify-between gap-2 text-[10px] px-2 py-1 rounded-lg bg-zinc-50 dark:bg-zinc-800/70 border border-zinc-200/70 dark:border-zinc-700/70 relative z-10">
                            <span class="font-semibold text-zinc-700 dark:text-zinc-200 truncate">
                                {{ $soMeta->customer?->name ?? 'Pelanggan' }}
                            </span>
                            @if($deadlineBadge)
                                <span class="px-1.5 py-0.5 rounded border font-bold shrink-0 {{ $deadlineBadge['class'] }}">
                                    {{ $deadlineBadge['text'] }}
                                </span>
                            @endif
                        </div>
                    @endif

                    {{-- Baris Visual Utama: Foto + Nama Lengkap + Butuh + Kesiapan BOM --}}
                    <div class="flex items-start gap-3 relative z-10">
                        @if($req->item?->image)
                            <button type="button"
                                    @click.stop="$dispatch('open-lightbox', { url: '{{ Storage::url($req->item->image) }}' })"
                                    class="shrink-0 w-12 h-12 rounded-xl overflow-hidden border border-zinc-200 dark:border-zinc-700 bg-zinc-100 hover:opacity-85 transition cursor-zoom-in shadow-xs"
                                    title="Perbesar Foto Barang">
                                <img src="{{ Storage::url($req->item->image) }}" loading="lazy" class="w-full h-full object-cover" />
                            </button>
                        @else
                            <div class="shrink-0 w-12 h-12 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 flex items-center justify-center text-zinc-400">
                                <flux:icon.photo class="w-5 h-5" />
                            </div>
                        @endif

                        <div class="min-w-0 flex-1 space-y-1">
                            <div class="font-bold text-sm text-zinc-900 dark:text-white leading-snug break-words cursor-pointer hover:text-blue-600 dark:hover:text-blue-400"
                                 wire:click="$dispatch('open-request-detail-modal', { requestId: {{ $req->id }} })">
                                {{ $req->item?->alias ? "{$req->item->alias} - {$req->item->name}" : ($req->item?->name ?? 'Barang Terhapus') }}
                            </div>

                            <div class="flex items-center gap-1.5 flex-wrap text-[10px]">
                                @if($req->item?->code)
                                    <span class="font-mono text-zinc-500">{{ $req->item->code }}</span>
                                    <span class="text-zinc-300 dark:text-zinc-600">&bull;</span>
                                @endif
                                <span class="px-1.5 py-0.5 rounded bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800 font-bold">
                                    Butuh: {{ $req->requested_qty }} {{ $unitName }}
                                </span>

                                @if($isProdukJadi && in_array($statusKey, ['draft', 'review']))
                                    @if($recipeMeta)
                                        <button type="button"
                                                wire:click.stop="$dispatch('open-recipe-modal', { recipeId: {{ $recipeMeta->id }}, lockTarget: true })"
                                                class="px-1.5 py-0.5 rounded bg-emerald-50 hover:bg-emerald-100 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 font-semibold transition"
                                                title="Lihat / Edit Resep BOM">
                                            BOM: {{ $recipeMeta->items_count }} bahan
                                        </button>
                                    @elseif($isCustom)
                                        <span class="px-1.5 py-0.5 rounded bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300 border border-amber-200 dark:border-amber-800 font-semibold">
                                            BOM Kustom
                                        </span>
                                    @else
                                        <button type="button"
                                                wire:click.stop="$dispatch('open-recipe-modal', { itemId: {{ $req->item_id }}, lockTarget: true })"
                                                class="px-1.5 py-0.5 rounded bg-amber-50 hover:bg-amber-100 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300 border border-amber-200 dark:border-amber-800 font-semibold transition"
                                                title="Klik untuk membuat resep sekarang">
                                            BOM Kosong +
                                        </button>
                                    @endif
                                @endif
                            </div>
                        </div>
                    </div>

                    {{-- Catatan Manual (hanya tampil penuh jika bukan boilerplate sistem) --}}
                    @if($cleanNotes !== '' && ! $isBoilerplate)
                        <div class="text-[11px] text-zinc-600 dark:text-zinc-300 bg-amber-50/70 dark:bg-amber-950/20 px-2.5 py-1.5 rounded-lg border border-amber-200/70 dark:border-amber-800/50 relative z-10 leading-snug">
                            {{ Str::limit($cleanNotes, 140) }}
                        </div>
                    @elseif($req->source_type === 'production' && preg_match('/Produksi ([^)]+)\)/', $cleanNotes, $prodMatch))
                        <div class="text-[10px] text-zinc-500 dark:text-zinc-400 relative z-10">
                            Untuk produksi: <strong class="text-zinc-700 dark:text-zinc-200">{{ $prodMatch[1] }}</strong>
                        </div>
                    @endif

                    @if(in_array($statusKey, ['draft', 'review']) && $req->item)
                        {{-- Supply Coverage Bar + Active Non-Zero Pills --}}
                        @php
                            $stats = $req->item->getInventoryStats();
                            $supplyTotal = (float) $stats['physical'] + (float) $stats['production'] + (float) $stats['purchase_queue'] + (float) $stats['purchase_order'];
                            $demandTarget = max((float) $req->requested_qty, (float) $stats['sales_committed'], 1.0);
                            $coveragePct = (int) min(100, round(($supplyTotal / $demandTarget) * 100));
                            $hasAnyPipeline = $supplyTotal > 0 || (float) $stats['sales_committed'] > 0;
                        @endphp
                        <div class="bg-zinc-50 dark:bg-zinc-800/50 p-2.5 rounded-xl border border-zinc-200/70 dark:border-zinc-700/60 space-y-2 relative z-10">
                            <div class="space-y-1">
                                <div class="flex items-center justify-between text-[10px]">
                                    <span class="font-semibold text-zinc-500">Kesiapan Stok & Jalur Masuk</span>
                                    <span class="font-bold {{ $coveragePct >= 100 ? 'text-emerald-600 dark:text-emerald-400' : ($coveragePct > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-rose-600 dark:text-rose-400') }}">
                                        {{ number_format($supplyTotal, 0, ',', '.') }}/{{ number_format($demandTarget, 0, ',', '.') }} {{ $unitName }} ({{ $coveragePct }}%)
                                    </span>
                                </div>
                                <div class="w-full h-1.5 rounded-full bg-zinc-200 dark:bg-zinc-700 overflow-hidden">
                                    <div class="h-full rounded-full transition-all duration-300 {{ $coveragePct >= 100 ? 'bg-emerald-500' : ($coveragePct > 0 ? 'bg-amber-500' : 'bg-rose-400') }}"
                                         style="width: {{ max(4, $coveragePct) }}%"></div>
                                </div>
                            </div>

                            @if($hasAnyPipeline)
                                <div class="flex flex-wrap gap-1.5 text-[10px]">
                                    @if($stats['physical'] > 0)
                                        <span class="px-1.5 py-0.5 rounded bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 text-zinc-700 dark:text-zinc-200">
                                            Fisik: <strong>{{ $stats['physical'] }}</strong>
                                        </span>
                                    @endif
                                    @if($stats['production'] > 0)
                                        <span class="px-1.5 py-0.5 rounded bg-purple-50 dark:bg-purple-950/40 border border-purple-200 dark:border-purple-800 text-purple-700 dark:text-purple-300">
                                            WIP: <strong>{{ $stats['production'] }}</strong>
                                        </span>
                                    @endif
                                    @if($stats['purchase_queue'] > 0)
                                        <span class="px-1.5 py-0.5 rounded bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 text-amber-700 dark:text-amber-300">
                                            Antre PO: <strong>{{ $stats['purchase_queue'] }}</strong>
                                        </span>
                                    @endif
                                    @if($stats['purchase_order'] > 0)
                                        <span class="px-1.5 py-0.5 rounded bg-sky-50 dark:bg-sky-950/40 border border-sky-200 dark:border-sky-800 text-sky-700 dark:text-sky-300">
                                            PO Jalan: <strong>{{ $stats['purchase_order'] }}</strong>
                                        </span>
                                    @endif
                                    @if($stats['sales_committed'] > 0)
                                        <span class="px-1.5 py-0.5 rounded bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300">
                                            Total Order SO: <strong>{{ $stats['sales_committed'] }}</strong>
                                        </span>
                                    @endif
                                </div>

                                @if($stats['physical'] > 0 && !empty($stats['warehouse_details']))
                                    <div class="flex flex-wrap gap-x-2 gap-y-0.5 text-[9px] text-zinc-500">
                                        @foreach($stats['warehouse_details'] as $wh)
                                            @if($wh['stock'] > 0)
                                                <span>&bull; {{ $wh['name'] }}: <strong>{{ $wh['stock'] }}</strong></span>
                                            @endif
                                        @endforeach
                                    </div>
                                @endif
                            @else
                                <div class="text-[10px] text-zinc-400 italic">
                                    Belum ada stok fisik, WIP produksi, maupun PO berjalan.
                                </div>
                            @endif
                        </div>
                    @endif

                    @if($statusKey !== 'routed' && $statusKey !== 'rejected' && $statusKey !== 'archived')
                        <div class="flex flex-col gap-2 pt-2 border-t border-zinc-100 dark:border-zinc-800 relative z-10">
                            @if($statusKey === 'draft')
                                <div class="flex gap-2 w-full">
                                    <flux:button size="sm" variant="subtle" wire:click="review({{ $req->id }})" class="flex-1">Mulai Tinjau</flux:button>
                                    <flux:button size="sm" variant="danger" wire:click="confirmReject({{ $req->id }})" class="flex-1">Tolak</flux:button>
                                </div>
                            @elseif($statusKey === 'review')
                                <div class="flex gap-2 w-full">
                                    @if($isProdukJadi)
                                        <flux:button size="sm" variant="filled" icon="cog-8-tooth" wire:click="openCreateWoModal({{ $req->id }})" class="flex-1 !bg-purple-600 hover:!bg-purple-700 !text-white text-[11px]" title="Rekomendasi Utama">Produksi</flux:button>
                                        <flux:dropdown>
                                            <flux:button size="sm" variant="subtle" class="shrink-0 px-2" title="Opsi Lainnya"><flux:icon.ellipsis-vertical class="w-4 h-4" /></flux:button>
                                            <flux:menu>
                                                <flux:menu.item icon="shopping-cart" wire:click="routeToPurchase({{ $req->id }})">Beli (Pengecualian)</flux:menu.item>
                                                <flux:menu.item icon="x-mark" variant="danger" wire:click="confirmReject({{ $req->id }})">Tolak Permintaan</flux:menu.item>
                                            </flux:menu>
                                        </flux:dropdown>
                                    @else
                                        <flux:button size="sm" variant="primary" icon="shopping-cart" wire:click="routeToPurchase({{ $req->id }})" class="flex-1 text-[11px]" title="Rekomendasi Utama">Beli</flux:button>
                                        <flux:dropdown>
                                            <flux:button size="sm" variant="subtle" class="shrink-0 px-2" title="Opsi Lainnya"><flux:icon.ellipsis-vertical class="w-4 h-4" /></flux:button>
                                            <flux:menu>
                                                <flux:menu.item icon="cog-8-tooth" wire:click="openCreateWoModal({{ $req->id }})">Produksi (Pengecualian)</flux:menu.item>
                                                <flux:menu.item icon="x-mark" variant="danger" wire:click="confirmReject({{ $req->id }})">Tolak Permintaan</flux:menu.item>
                                            </flux:menu>
                                        </flux:dropdown>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @elseif($statusKey === 'routed')
                        <div class="text-xs font-medium text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-900/30 p-2 rounded-lg text-center flex flex-col gap-1 border border-emerald-200/70 dark:border-emerald-800/50 relative z-10">
                            <span>Dialihkan ke: <strong>{{ strtoupper($req->routed_to) }}</strong></span>
                            @if($req->routed_to === 'production' && $req->productionOrder)
                                @php
                                    $prodStatusMap = [
                                        'waiting_material' => 'Antre Bahan',
                                        'material_fulfillment' => 'Pemenuhan Bahan',
                                        'waiting_vendor' => 'Antre Maklon',
                                        'in_production' => 'Sedang Diproduksi',
                                        'receiving' => 'Penerimaan Gudang',
                                        'completed' => 'Selesai',
                                        'archived' => 'Arsip',
                                    ];
                                    $liveStatus = $prodStatusMap[$req->productionOrder->status] ?? $req->productionOrder->status;
                                @endphp
                                <span class="text-[10px] text-emerald-700/80 dark:text-emerald-400/80 border-t border-emerald-200/50 dark:border-emerald-800/50 pt-1">
                                    {{ $req->productionOrder->order_number }} &bull; {{ $liveStatus }}
                                </span>
                            @elseif($req->routed_to === 'purchase' && $req->purchaseQueue)
                                @php
                                    $purchStatusMap = [
                                        'pending_approval' => 'Menunggu Persetujuan',
                                        'approved' => 'Antre PO',
                                        'ordered' => 'Dipesan (PO)',
                                        'rejected' => 'Ditolak',
                                    ];
                                    $liveStatus = $purchStatusMap[$req->purchaseQueue->status] ?? $req->purchaseQueue->status;
                                @endphp
                                <span class="text-[10px] text-emerald-700/80 dark:text-emerald-400/80 border-t border-emerald-200/50 dark:border-emerald-800/50 pt-1">
                                    Status Beli: {{ $liveStatus }}
                                </span>
                            @endif
                        </div>
                        <div class="pt-1 border-t border-zinc-100 dark:border-zinc-800 w-full relative z-10">
                            <flux:button size="xs" variant="subtle" wire:click="archive({{ $req->id }})" class="w-full !text-[10px]">Pindahkan ke Arsip</flux:button>
                        </div>
                    @endif
                </div>
            @empty
                <div class="h-24 flex items-center justify-center border-2 border-dashed border-zinc-200 dark:border-zinc-800 rounded-xl text-sm text-zinc-400 dark:text-zinc-500">
                    Kosong
                </div>
            @endforelse
        </x-kanban.column>
    @endforeach


    <x-slot:table_layout>
        <div class="p-6">
            <flux:table class="table-mobile-cards">
                <flux:table.columns>
                    <flux:table.column>Referensi & Barang</flux:table.column>
                    <flux:table.column>Kebutuhan</flux:table.column>
                    <flux:table.column>Status</flux:table.column>
                    <flux:table.column>Tindakan</flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @if($this->tableRequests)
                        @forelse($this->tableRequests as $req)
                            <flux:table.row wire:key="row-{{ $req->id }}" class="hover:bg-zinc-50 dark:hover:bg-zinc-800/50 transition-colors">
                                <flux:table.cell>
                                    <div class="flex items-start gap-3 mt-1 sm:mt-0">
                                        <div class="w-10 h-10 rounded-md bg-zinc-100 overflow-hidden border border-zinc-200 shrink-0">
                                            @if ($req->item?->image)
                                                <img src="{{ asset('storage/' . $req->item->image) }}" loading="lazy" class="w-full h-full object-cover">
                                            @else
                                                <div class="w-full h-full flex items-center justify-center text-zinc-400">
                                                    <flux:icon.photo class="w-5 h-5" />
                                                </div>
                                            @endif
                                        </div>
                                        <div>
                                            <div class="font-medium text-sm text-zinc-900 dark:text-white line-clamp-1">
                                                {{ $req->item->name }}
                                            </div>
                                            <div class="text-[11px] text-zinc-500 flex items-center gap-1.5 mt-0.5">
                                                <span wire:click="$dispatch('open-request-detail-modal', { requestId: {{ $req->id }} })" class="cursor-pointer font-mono bg-zinc-100 dark:bg-zinc-800 px-1 rounded hover:bg-blue-100 hover:text-blue-700 transition-colors" title="Lihat Detail">{{ $req->reference_number }}</span>
                                                <flux:badge size="sm" color="{{ strtolower(trim($req->item?->type?->name ?? '')) === 'produk jadi' ? 'purple' : 'blue' }}">{{ $req->item?->type?->name ?? 'Belum Bertipe' }}</flux:badge>
                                            </div>
                                        </div>
                                    </div>
                                </flux:table.cell>
                                <flux:table.cell>
                                    <div class="flex items-center gap-1.5 mt-1 sm:mt-0">
                                        <span class="text-[11px] text-zinc-500 sm:hidden">Kebutuhan:</span>
                                        <span class="font-bold text-red-600">{{ $req->requested_qty }}</span> <span class="text-[11px] text-zinc-500">{{ $req->item->unit->name ?? 'pcs' }}</span>
                                    </div>
                                </flux:table.cell>
                                <flux:table.cell class="card-status-overlay">
                                    @php
                                        $col = $columns[$req->status] ?? null;
                                        $color = $col ? $col['color'] : 'zinc';
                                    @endphp
                                    <flux:badge size="sm" color="{{ $color }}">{{ $col['title'] ?? ucfirst($req->status) }}</flux:badge>
                                    
                                    @if($req->status === 'routed')
                                        <div class="text-[10px] text-emerald-600 mt-1 hidden sm:block">Dialihkan: {{ strtoupper($req->routed_to) }}</div>
                                    @endif
                                </flux:table.cell>
                                <flux:table.cell>
                                    <div class="flex items-center justify-end gap-2 pr-2 sm:pr-4">
                                        @if($req->status === 'draft')
                                            <flux:button size="sm" variant="subtle" wire:click="review({{ $req->id }})">Tinjau</flux:button>
                                        @elseif($req->status === 'review')
                                            @php
                                                $isProdukJadi = strtolower(trim($req->item?->type?->name ?? '')) === 'produk jadi';
                                            @endphp
                                            @if($isProdukJadi)
                                                <flux:button size="sm" variant="filled" class="!bg-purple-600 hover:!bg-purple-700 !text-white text-[11px]" wire:click="openCreateWoModal({{ $req->id }})">Produksi</flux:button>
                                            @else
                                                <flux:button size="sm" variant="primary" class="text-[11px]" wire:click="routeToPurchase({{ $req->id }})">Beli</flux:button>
                                            @endif
                                            
                                            <flux:dropdown>
                                                <flux:button size="sm" variant="subtle" class="px-2"><flux:icon.ellipsis-vertical class="w-4 h-4" /></flux:button>
                                                <flux:menu>
                                                    @if($isProdukJadi)
                                                        <flux:menu.item icon="shopping-cart" wire:click="routeToPurchase({{ $req->id }})">Beli (Pengecualian)</flux:menu.item>
                                                    @else
                                                        <flux:menu.item icon="cog-8-tooth" wire:click="openCreateWoModal({{ $req->id }})">Produksi (Pengecualian)</flux:menu.item>
                                                    @endif
                                                    <flux:menu.item icon="x-mark" variant="danger" wire:click="confirmReject({{ $req->id }})">Tolak</flux:menu.item>
                                                </flux:menu>
                                            </flux:dropdown>
                                        @elseif($req->status === 'routed')
                                            <flux:button size="sm" variant="subtle" wire:click="archive({{ $req->id }})">Arsipkan</flux:button>
                                        @endif
                                    </div>
                                </flux:table.cell>
                            </flux:table.row>
                        @empty
                            <flux:table.row>
                                <flux:table.cell colspan="5" class="text-center text-zinc-500 py-8">Tidak ada data permintaan barang.</flux:table.cell>
                            </flux:table.row>
                        @endforelse
                    @endif
                </flux:table.rows>
            </flux:table>
            
            @if($this->tableRequests && $this->tableRequests->hasPages())
                <div class="mt-4">
                    {{ $this->tableRequests->links() }}
                </div>
            @endif
        </div>
    </x-slot:table_layout>
</x-kanban.board>

    <flux:modal name="recipe-prompt" class="md:w-[28rem]">
        <div class="p-6">
            <div class="w-16 h-16 bg-red-100 dark:bg-red-900/50 text-red-600 dark:text-red-400 rounded-full flex items-center justify-center mb-4 mx-auto">
                <flux:icon.exclamation-triangle class="w-8 h-8" />
            </div>
            <flux:heading size="xl" class="text-red-600 dark:text-red-400 mb-2 text-center">Resep (BOM) Belum Dibuat!</flux:heading>
            <p class="text-sm text-zinc-600 dark:text-zinc-400 mb-8 text-center">Barang ini belum memiliki resep (BOM) aktif di sistem. Sistem tidak bisa memecah dan menghitung bahan baku yang dibutuhkan tanpa adanya resep.</p>
            <div class="flex gap-3">
                <flux:button variant="ghost" x-on:click="$flux.modal('recipe-prompt').close()" class="flex-1"> Batal </flux:button>
                <flux:button variant="primary" icon="document-plus" x-on:click="$wire.dispatch('open-recipe-modal', { itemId: $wire.promptItemId, lockTarget: true }); $flux.modal('recipe-prompt').close()" class="flex-[2]"> Buat Resep Sekarang </flux:button>
            </div>
        </div>
    </flux:modal>

    <flux:modal name="create-wo-modal" class="md:w-[32rem]">
        <div class="p-6">
            <flux:heading size="xl" class="mb-4">Buat Perintah Kerja (WO)</flux:heading>
            <p class="text-sm text-zinc-500 mb-6">Tentukan target produksi dan rute untuk <span class="font-bold text-zinc-900 dark:text-white">{{ $woTargetItemName }}</span>.</p>

            <div class="space-y-5">
                <flux:input wire:model="woTargetQty" type="number" inputmode="numeric" pattern="[0-9]*" min="1" label="Target Kuantitas" />
                <flux:textarea wire:model="woNotes" label="Catatan Tambahan (Opsional)" placeholder="Catatan untuk tim produksi/gudang..." />
            </div>

            <div class="flex justify-end gap-3 mt-8">
                <flux:button variant="ghost" x-on:click="$flux.modal('create-wo-modal').close()"> Batal </flux:button>
                <flux:button variant="primary" wire:click="confirmRouteToProduction">Terbitkan WO</flux:button>
            </div>
        </div>
    </flux:modal>

    <flux:modal name="confirm-reject-request" class="md:w-[26rem]">
        <div class="p-6">
            <div class="flex items-start gap-3">
                <div class="shrink-0 w-10 h-10 bg-red-100 dark:bg-red-900/40 text-red-600 dark:text-red-400 rounded-full flex items-center justify-center">
                    <flux:icon.exclamation-triangle class="w-5 h-5" />
                </div>
                <div>
                    <flux:heading size="lg">Tolak Permintaan Barang?</flux:heading>
                    <p class="text-sm text-zinc-600 dark:text-zinc-300 mt-1">
                        Permintaan untuk <strong>{{ $rejectTargetName }}</strong> akan dipindahkan ke kolom Ditolak.
                    </p>
                </div>
            </div>
            <div class="flex justify-end gap-2 mt-6">
                <flux:button variant="ghost" x-on:click="$flux.modal('confirm-reject-request').close()">Batal</flux:button>
                <flux:button variant="danger" icon="x-mark" wire:click="executeReject" wire:loading.attr="disabled">Ya, Tolak</flux:button>
            </div>
        </div>
    </flux:modal>

    <div x-data="{ items: [] }" @update-request-items.window="items = $event.detail.items">
        <livewire:recipe.form-modal />
        <livewire:request.create-modal />
        <livewire:request.request-detail-modal />
        <livewire:request.custom-bom-modal />
        <livewire:global.item-gallery-modal context="inventory" />
        <livewire:global.item-form-modal wire:key="kanban-item-form-modal" />
    </div>

<style>
    .custom-scrollbar::-webkit-scrollbar {
        width: 4px;
    }
    .custom-scrollbar::-webkit-scrollbar-track {
        background: transparent;
    }
    .custom-scrollbar::-webkit-scrollbar-thumb {
        background-color: #cbd5e1;
        border-radius: 10px;
    }
    .dark .custom-scrollbar::-webkit-scrollbar-thumb {
        background-color: #334155;
    }
    .vertical-text {
        writing-mode: vertical-rl;
        transform: rotate(180deg);
    }
</style>
</div>
