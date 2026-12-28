<?php
use function Livewire\Volt\{state, on};
use Modules\Sales\Models\SalesOrder;

state([
    'show' => false,
    'orderId' => null,
    'order' => null,
    'showVoidModal' => false,
    'voidRefundType' => 'store_credit',
    'voidSpkAction' => 'continue',
    'showRestoreModal' => false,
    'restoreTargetStatus' => 'pending_approval',
    'restoreReverseCredit' => true,
    'restoreVoidedSpk' => true,
    'restoreNotes' => '',
    'showCustomAddressModal' => false,
    'recipient_name' => '',
    'recipient_phone' => '',
    'shipping_address' => '',
    'showMergeModal' => false,
    'mergeCandidateIds' => [],
    'showUnmergeCurrentConfirm' => false,
]);

$openCustomAddressModal = function () {
    if (!$this->order) return;
    $this->recipient_name = $this->order->recipient_name ?? '';
    $this->recipient_phone = $this->order->recipient_phone ?? '';
    $this->shipping_address = $this->order->shipping_address ?? '';
    $this->showCustomAddressModal = true;
};

$saveCustomAddress = function () {
    if (!$this->order) return;
    $this->order->recipient_name = $this->recipient_name ?: null;
    $this->order->recipient_phone = $this->recipient_phone ?: null;
    $this->order->shipping_address = $this->shipping_address ?: null;
    $this->order->save();
    $this->showCustomAddressModal = false;
    \Flux::toast('Alamat pengiriman custom berhasil diperbarui.', variant: 'success');
};

$getMergeCandidates = function () {
    if (!$this->order || !$this->order->customer_id) return collect();
    if (in_array($this->order->status, ['merged', 'void', 'completed', 'cancelled'])) return collect();

    return SalesOrder::with(['items', 'mergedOrders'])
        ->where('customer_id', $this->order->customer_id)
        ->where('id', '!=', $this->order->id)
        ->whereNotIn('status', ['merged', 'void', 'completed', 'cancelled'])
        ->orderBy('id', 'desc')
        ->get();
};

$openMergeModal = function () {
    abort_unless(auth()->user()->hasAnyRole(['Manager', 'Super Admin', 'Kepala Sales']), 403);
    $candidates = $this->getMergeCandidates();
    if ($candidates->isEmpty()) {
        \Flux::toast('Tidak ada pesanan aktif lain dari pelanggan ini yang bisa digabungkan.', variant: 'warning');
        return;
    }
    $this->mergeCandidateIds = $candidates->pluck('id')->toArray();
    $this->showMergeModal = true;
};

$toggleMergeCandidate = function ($id) {
    $id = (int) $id;
    if (in_array($id, $this->mergeCandidateIds)) {
        $this->mergeCandidateIds = array_values(array_filter($this->mergeCandidateIds, fn($item) => $item !== $id));
    } else {
        $this->mergeCandidateIds[] = $id;
    }
};

$executeMergeIntoCurrent = function () {
    abort_unless(auth()->user()->hasAnyRole(['Manager', 'Super Admin', 'Kepala Sales']), 403);
    if (empty($this->mergeCandidateIds)) {
        \Flux::toast('Pilih minimal satu pesanan untuk digabungkan.', variant: 'danger');
        return;
    }

    $parent = SalesOrder::with(['items', 'payments'])->findOrFail($this->order->id);

    \Illuminate\Support\Facades\DB::transaction(function () use ($parent) {
        foreach ($this->mergeCandidateIds as $childId) {
            $child = SalesOrder::with(['items', 'payments', 'mergedOrders'])->findOrFail($childId);

            // 1. Pindahkan items asli milik $child (original_so_id masih null)
            \Modules\Sales\Models\SalesOrderItem::where('sales_order_id', $child->id)
                ->whereNull('original_so_id')
                ->update([
                    'sales_order_id' => $parent->id,
                    'original_so_id' => $child->id,
                ]);

            // 2. Pindahkan items yang sebelumnya berasal dari anak-anaknya $child (pertahankan original_so_id aslinya)
            \Modules\Sales\Models\SalesOrderItem::where('sales_order_id', $child->id)
                ->whereNotNull('original_so_id')
                ->update([
                    'sales_order_id' => $parent->id,
                ]);

            // 3. Pindahkan payments asli milik $child (original_so_id masih null)
            \Modules\Sales\Models\SalesPayment::where('sales_order_id', $child->id)
                ->whereNull('original_so_id')
                ->update([
                    'sales_order_id' => $parent->id,
                    'original_so_id' => $child->id,
                ]);

            // 4. Pindahkan payments dari anak-anaknya $child (pertahankan original_so_id aslinya)
            \Modules\Sales\Models\SalesPayment::where('sales_order_id', $child->id)
                ->whereNotNull('original_so_id')
                ->update([
                    'sales_order_id' => $parent->id,
                ]);

            // 5. FLATTENING: Jika $child sebelumnya punya anak, alihkan semua anaknya langsung menginduk ke $parent
            \Modules\Sales\Models\SalesOrder::where('merged_into_so_id', $child->id)
                ->update([
                    'merged_into_so_id' => $parent->id,
                ]);

            // 6. Set status SO anak $child menjadi merged
            $child->status_before_merge = $child->status;
            $child->merged_into_so_id = $parent->id;
            $child->status = 'merged';
            $child->save();

            // Recalculate SO anak agar total dan pembayarannya menjadi 0
            $child->load('items', 'payments');
            $child->recalculateTotal();
            $child->recalculatePaymentStatus();
        }

        // Recalculate SO induk
        $parent->load('items', 'payments');
        $parent->recalculateTotal();
        $parent->recalculatePaymentStatus();
    });

    $this->showMergeModal = false;
    $this->mergeCandidateIds = [];
    $this->order = SalesOrder::with(['customer', 'items.item', 'creator', 'payments', 'fulfillments', 'mergedInto', 'mergedOrders.items', 'mergedOrders.payments'])->find($parent->id);
    $this->dispatch('status-updated');
    \Flux::toast("Pesanan berhasil digabungkan ke {$parent->so_number}!", variant: 'success');
    \App\Events\KanbanUpdated::safeDispatch('sales_order');
};

$executeUnmergeChild = function ($childId) {
    abort_unless(auth()->user()->hasAnyRole(['Manager', 'Super Admin', 'Kepala Sales']), 403);
    $child = SalesOrder::findOrFail($childId);
    abort_unless($child->status === 'merged' && $child->merged_into_so_id == $this->order->id, 422);

    $parent = SalesOrder::findOrFail($this->order->id);

    // Strict Lock (Alternatif 6): Proteksi keuangan jika ada pembayaran baru setelah penggabungan
    $postMergePayments = \Modules\Sales\Models\SalesPayment::where('sales_order_id', $parent->id)
        ->whereNull('original_so_id')
        ->where('created_at', '>=', $child->updated_at)
        ->where(function ($q) {
            $q->whereNull('status')->orWhere('status', '!=', 'rejected');
        })
        ->get();

    if ($postMergePayments->isNotEmpty()) {
        $totalPost = number_format($postMergePayments->sum('amount'), 0, ',', '.');
        \Flux::toast("Tidak dapat memisahkan pesanan: Terdapat pembayaran gabungan sebesar Rp {$totalPost} yang dicatat pada SO Induk setelah penggabungan. Harap sesuaikan/batalkan pembayaran tersebut di menu Pembayaran terlebih dahulu sebelum memisahkan pesanan.", variant: 'danger');
        return;
    }

    \Illuminate\Support\Facades\DB::transaction(function () use ($child, $parent) {
        \Modules\Sales\Models\SalesOrderItem::where('sales_order_id', $parent->id)
            ->where('original_so_id', $child->id)
            ->update(['sales_order_id' => $child->id, 'original_so_id' => null]);

        \Modules\Sales\Models\SalesPayment::where('sales_order_id', $parent->id)
            ->where('original_so_id', $child->id)
            ->update(['sales_order_id' => $child->id, 'original_so_id' => null]);

        $child->status = $child->status_before_merge ?? 'pending_approval';
        $child->status_before_merge = null;
        $child->merged_into_so_id = null;
        $child->save();

        $child->load('items', 'payments');
        $child->recalculateTotal();
        $child->recalculatePaymentStatus();

        $parent->load('items', 'payments');
        $parent->recalculateTotal();
        $parent->recalculatePaymentStatus();
    });

    $this->order = SalesOrder::with(['customer', 'items.item', 'creator', 'payments', 'fulfillments', 'mergedInto', 'mergedOrders.items', 'mergedOrders.payments'])->find($parent->id);
    $this->dispatch('status-updated');
    \Flux::toast("Pesanan {$child->so_number} berhasil dipisahkan!", variant: 'success');
    \App\Events\KanbanUpdated::safeDispatch('sales_order');
};

$executeUnmergeCurrent = function () {
    abort_unless(auth()->user()->hasAnyRole(['Manager', 'Super Admin', 'Kepala Sales']), 403);
    $child = SalesOrder::findOrFail($this->order->id);
    abort_unless($child->status === 'merged' && $child->merged_into_so_id, 422);

    $parent = SalesOrder::findOrFail($child->merged_into_so_id);

    // Strict Lock (Alternatif 6): Proteksi keuangan jika ada pembayaran baru setelah penggabungan
    $postMergePayments = \Modules\Sales\Models\SalesPayment::where('sales_order_id', $parent->id)
        ->whereNull('original_so_id')
        ->where('created_at', '>=', $child->updated_at)
        ->where(function ($q) {
            $q->whereNull('status')->orWhere('status', '!=', 'rejected');
        })
        ->get();

    if ($postMergePayments->isNotEmpty()) {
        $this->showUnmergeCurrentConfirm = false;
        $totalPost = number_format($postMergePayments->sum('amount'), 0, ',', '.');
        \Flux::toast("Tidak dapat memisahkan pesanan: Terdapat pembayaran gabungan sebesar Rp {$totalPost} yang dicatat pada SO Induk setelah penggabungan. Harap sesuaikan/batalkan pembayaran tersebut di menu Pembayaran terlebih dahulu sebelum memisahkan pesanan.", variant: 'danger');
        return;
    }

    \Illuminate\Support\Facades\DB::transaction(function () use ($child, $parent) {
        \Modules\Sales\Models\SalesOrderItem::where('sales_order_id', $parent->id)
            ->where('original_so_id', $child->id)
            ->update(['sales_order_id' => $child->id, 'original_so_id' => null]);

        \Modules\Sales\Models\SalesPayment::where('sales_order_id', $parent->id)
            ->where('original_so_id', $child->id)
            ->update(['sales_order_id' => $child->id, 'original_so_id' => null]);

        $child->status = $child->status_before_merge ?? 'pending_approval';
        $child->status_before_merge = null;
        $child->merged_into_so_id = null;
        $child->save();

        $child->load('items', 'payments');
        $child->recalculateTotal();
        $child->recalculatePaymentStatus();

        $parent->load('items', 'payments');
        $parent->recalculateTotal();
        $parent->recalculatePaymentStatus();
    });

    $this->showUnmergeCurrentConfirm = false;
    $this->order = SalesOrder::with(['customer', 'items.item', 'creator', 'payments', 'fulfillments', 'mergedInto', 'mergedOrders.items', 'mergedOrders.payments'])->find($child->id);
    $this->dispatch('status-updated');
    \Flux::toast("Pesanan {$child->so_number} berhasil dipulihkan!", variant: 'success');
    \App\Events\KanbanUpdated::safeDispatch('sales_order');
};

on([
    'open-detail-modal' => function ($orderId) {
    $order = SalesOrder::find($orderId);
    if (!$order) return;
    
    $isOwn = $order->created_by === auth()->id();
    $isManagerial = auth()->user()->hasAnyRole(['Super Admin', 'Kepala Sales', 'Manager', 'Kepala Gudang', 'Staf Gudang', 'Staf Gudang Fulfillment', 'Kepala Finance', 'Staf Finance']);
    if (!$isOwn && !$isManagerial) {
        \Flux::toast('Anda tidak memiliki akses untuk melihat detail pesanan ini.', 'danger');
        return;
    }

    $this->orderId = $orderId;
    $this->order = SalesOrder::with(['customer', 'items.item', 'creator', 'payments.financeAccount', 'payments.verifier', 'fulfillments', 'mergedInto', 'mergedOrders.items', 'mergedOrders.payments'])->find($orderId);
    $this->show = true;
    $this->showVoidModal = false;
    $this->showRestoreModal = false;
    $this->showCustomAddressModal = false;
    $this->showMergeModal = false;
    $this->showUnmergeCurrentConfirm = false;
    $this->mergeCandidateIds = [];
    $this->voidRefundType = 'store_credit';
    $this->voidSpkAction = 'continue';
    $this->restoreTargetStatus = requires_sales_approval() ? 'pending_approval' : 'processing';
    $this->restoreReverseCredit = true;
    $this->restoreVoidedSpk = true;
    $this->restoreNotes = '';
    },
    'status-updated' => function () {
        if ($this->show && $this->orderId) {
            $this->order = SalesOrder::with(['customer', 'items.item', 'creator', 'payments.financeAccount', 'payments.verifier', 'fulfillments', 'mergedInto', 'mergedOrders.items', 'mergedOrders.payments'])->find($this->orderId);
        }
    },
]);

$voidOrder = function (\App\Services\VoidService $voidService) {
    abort_unless(auth()->user()->hasAnyRole(['Manager', 'Super Admin', 'Kepala Sales']), 403);
    $voidService->voidSalesOrder($this->order, $this->voidRefundType, $this->voidSpkAction);
    $this->showVoidModal = false;
    $this->show = false;
    $this->dispatch('status-updated');
    $this->dispatch('refresh-sales-orders');
    \App\Events\KanbanUpdated::safeDispatch('sales_order');
    \Flux::toast('Pesanan Penjualan berhasil dibatalkan (Void).', variant: 'success');
};

$openRestoreModal = function () {
    abort_unless(auth()->user()->hasAnyRole(['Manager', 'Super Admin', 'Kepala Sales']), 403);
    if (! $this->order || ! in_array($this->order->status, ['void', 'rejected', 'cancelled'], true)) {
        return;
    }
    $this->restoreTargetStatus = requires_sales_approval() ? 'pending_approval' : 'processing';
    $this->restoreReverseCredit = true;
    $this->restoreVoidedSpk = true;
    $this->restoreNotes = '';
    $this->showRestoreModal = true;
};

$restoreOrder = function (\App\Services\VoidService $voidService) {
    abort_unless(auth()->user()->hasAnyRole(['Manager', 'Super Admin', 'Kepala Sales']), 403);
    if (! $this->order) {
        return;
    }

    $hasDeficit = $voidService->restoreSalesOrder(
        $this->order,
        $this->restoreTargetStatus,
        (bool) $this->restoreReverseCredit,
        (bool) $this->restoreVoidedSpk,
        $this->restoreNotes,
        auth()->user()?->name
    );

    $this->showRestoreModal = false;
    $this->show = false;
    $this->dispatch('status-updated');
    $this->dispatch('refresh-sales-orders');
    \App\Events\KanbanUpdated::safeDispatch('sales_order');
    if ($hasDeficit) {
        \App\Events\KanbanUpdated::safeDispatch('inventory_request');
    }
    \Flux::toast('Pesanan Penjualan berhasil dipulihkan.', variant: 'success');
};

$inlineRouteToPurchase = function ($requestId) {
    abort_unless(
        ! is_area_delegated('warehouse')
        && (auth()->user()->can('inventory.request.update') || auth()->user()->hasAnyRole(['Super Admin', 'Manager', 'Kepala Sales'])),
        403
    );

    $queue = app(\App\Services\InventoryRequestRoutingService::class)->routeToPurchase((int) $requestId, auth()->id());
    if ($queue) {
        $this->order = SalesOrder::with(['customer', 'items.item', 'creator', 'payments.financeAccount', 'payments.verifier', 'fulfillments', 'mergedInto', 'mergedOrders.items', 'mergedOrders.payments'])->find($this->order->id);
        \Flux::toast('Kebutuhan stok dialihkan ke Antrean Pembelian (PO)!', variant: 'success');
    }
};

$inlineRouteToProduction = function ($requestId) {
    abort_unless(
        ! is_area_delegated('warehouse')
        && (auth()->user()->can('inventory.request.update') || auth()->user()->hasAnyRole(['Super Admin', 'Manager', 'Kepala Sales'])),
        403
    );

    $routing = app(\App\Services\InventoryRequestRoutingService::class);
    $readiness = $routing->checkProductionReadiness((int) $requestId);

    if (! $readiness['ready']) {
        if ($readiness['reason'] === 'custom_bom' && $readiness['request']) {
            $this->dispatch('open-custom-bom-modal', requestId: $readiness['request']->id, qty: $readiness['request']->requested_qty);
            return;
        }
        if ($readiness['reason'] === 'missing_recipe') {
            \Flux::toast('Produk ini belum memiliki Resep Produksi (BOM) aktif. Buat resep terlebih dahulu atau pilih Beli/PO.', variant: 'warning');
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
        $this->order = SalesOrder::with(['customer', 'items.item', 'creator', 'payments.financeAccount', 'payments.verifier', 'fulfillments', 'mergedInto', 'mergedOrders.items', 'mergedOrders.payments'])->find($this->order->id);
        if ($result['has_deficit']) {
            \Flux::toast("SPK {$result['order']->order_number} dibuat. Bahan baku kurang — tiket kebutuhan bahan diterbitkan!", variant: 'warning');
        } elseif ($result['has_labeled_materials']) {
            \Flux::toast("SPK {$result['order']->order_number} dibuat. Wajib scan/input ID barcode bahan baku.", variant: 'info');
            $this->dispatch('open-prod-fulfillment-modal', orderId: $result['order']->id);
        } else {
            \Flux::toast("SPK {$result['order']->order_number} berhasil dibuat!", variant: 'success');
        }
    }
};

$inlineMarkCompleted = function () {
    if (! $this->order) {
        return;
    }
    abort_unless(auth()->user()->can('sales.order.complete') || auth()->user()->can('sales.order.update') || auth()->user()->hasAnyRole(['Super Admin', 'Manager']), 403);
    $this->dispatch('open-completed-modal', orderId: $this->order->id);
};

$getStatusBadge = function ($status) {
    $map = [
        'draft' => ['label' => 'Draft', 'color' => 'zinc'],
        'pending_approval' => ['label' => 'Menunggu ACC', 'color' => 'amber'],
        'processing' => ['label' => 'Diproses', 'color' => 'blue'],
        'packing' => ['label' => 'Packing', 'color' => 'purple'],
        'shipping' => ['label' => 'Dikirim', 'color' => 'orange'],
        'completed' => ['label' => 'Selesai', 'color' => 'emerald'],
        'cancelled' => ['label' => 'Dibatalkan', 'color' => 'red'],
        'rejected' => ['label' => 'Ditolak', 'color' => 'red'],
        'void' => ['label' => 'Void', 'color' => 'red'],
        'merged' => ['label' => 'Digabung', 'color' => 'zinc'],
    ];
    
    $mapped = $map[$status] ?? ['label' => strtoupper($status), 'color' => 'zinc'];
    
    return "<span class=\"inline-flex items-center rounded-md bg-{$mapped['color']}-50 px-2 py-1 text-xs font-medium text-{$mapped['color']}-700 ring-1 ring-inset ring-{$mapped['color']}-600/20\">{$mapped['label']}</span>";
};

?>

<div>
    <x-modal wire:model="show" scroll="body">
        @if($order)
            @php
                // Tim gudang biasa (tanpa role manajerial) tidak boleh melihat harga
                $canViewPrices = !(auth()->user()->hasAnyRole(['Kepala Gudang', 'Staf Gudang', 'Staf Gudang PPIC', 'Staf Gudang Fulfillment']) && !auth()->user()->hasAnyRole(['Super Admin', 'Manager', 'Kepala Sales', 'Staf Sales']));
            @endphp
            
            {{-- Header: SO Number + Status + Date --}}
            <div class="pb-2 border-b border-zinc-200 dark:border-zinc-700 pr-6 relative">
                {{-- Baris 1: Nomor SO + Status + Creator --}}
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="font-mono text-base font-black text-zinc-800 dark:text-zinc-100">{{ $order->so_number }}</span>
                    {!! $this->getStatusBadge($order->status) !!}
                    @if($order->mergedOrders && $order->mergedOrders->count() > 0)
                        <span class="inline-flex items-center gap-1 rounded-md bg-indigo-50 dark:bg-indigo-950/60 px-2 py-0.5 text-xs font-bold text-indigo-700 dark:text-indigo-300 ring-1 ring-inset ring-indigo-600/30 shadow-sm" title="SO Induk: Menggabungkan {{ $order->mergedOrders->count() }} pesanan">
                            <flux:icon.arrow-path-rounded-square class="w-3.5 h-3.5 text-indigo-600 dark:text-indigo-400" />
                            SO INDUK (+{{ $order->mergedOrders->count() }} Gabungan)
                        </span>
                    @endif
                    @if($order->pajak)
                        <span class="inline-flex items-center rounded-md bg-amber-50 px-1.5 py-0.5 text-[10px] font-medium text-amber-700 ring-1 ring-inset ring-amber-600/20">PPN</span>
                    @endif
                    <div class="ml-auto flex items-center gap-1.5 text-[11px] text-zinc-500 bg-zinc-100 dark:bg-zinc-800 px-2 py-0.5 rounded border border-zinc-200 dark:border-zinc-700" title="Petugas Checkout">
                        <flux:icon.user class="w-3 h-3" />
                        <span class="font-medium">{{ explode(' ', $order->creator?->name ?? 'Sistem')[0] }}</span>
                    </div>
                </div>

                {{-- Baris 2: Tanggal & Deadline --}}
                <div class="flex items-center gap-3 mt-1 text-[11px] text-zinc-400 flex-wrap">
                    <span class="flex items-center gap-1">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                        Order: {{ \Carbon\Carbon::parse($order->order_date)->translatedFormat('d F Y') }}
                    </span>
                    @if($order->deadline)
                        @php
                            $deadline = \Carbon\Carbon::parse($order->deadline);
                            $now = \Carbon\Carbon::now();
                            $isCompleted = in_array($order->status, ['completed', 'cancelled']);
                            if ($isCompleted) {
                                $dlColor = 'text-emerald-600'; $dlIcon = '✅';
                            } elseif ($deadline->isPast()) {
                                $dlColor = 'text-red-600 font-semibold'; $dlIcon = '🔴';
                            } elseif ($deadline->diffInDays($now) <= 3) {
                                $dlColor = 'text-amber-600 font-semibold'; $dlIcon = '⚠️';
                            } else {
                                $dlColor = 'text-zinc-500'; $dlIcon = '📅';
                            }
                        @endphp
                        <span class="flex items-center gap-1 {{ $dlColor }}">
                            {{ $dlIcon }} Deadline: {{ $deadline->translatedFormat('d F Y') }}
                        </span>
                    @else
                        <span class="flex items-center gap-1 text-zinc-400 italic">
                            📅 Deadline: Tdk ditentukan
                        </span>
                    @endif
                </div>

                {{-- Baris 3: Tombol Print (full width di mobile) --}}
                @if(!in_array($order->status, ['pending_approval', 'rejected']))
                    <div x-data="{
                        printing: false,
                        printInvoice(url, filename) {
                            if (this.printing) return;
                            const isMobile = /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent);
                            if (isMobile) {
                                window.open(url, '_blank');
                                return;
                            }
                            this.printing = true;
                            const originalTitle = document.title;
                            document.title = filename;
                            const iframe = document.createElement('iframe');
                            iframe.style.display = 'none';
                            iframe.src = url;
                            document.body.appendChild(iframe);
                            iframe.onload = () => {
                                iframe.contentWindow.focus();
                                iframe.contentWindow.print();
                                this.printing = false;
                                setTimeout(() => {
                                    document.title = originalTitle;
                                    document.body.removeChild(iframe);
                                }, 5000);
                            };
                        }
                    }" class="flex items-center gap-2 mt-2">
                        <flux:button size="sm" variant="subtle" class="!px-2 !py-1 h-auto text-[10px] flex-1 sm:flex-none justify-center" icon="document-text" x-on:click="printInvoice('{{ route('sales.orders.invoice', $order->id) }}', '{{ $order->so_number }} {{ addslashes($order->customer?->name ?? '') }}')" x-bind:disabled="printing">
                            <span x-show="!printing">Cetak Nota</span>
                            <span x-show="printing" style="display: none;">Mencetak...</span>
                        </flux:button>
                        <flux:button size="sm" variant="subtle" class="!px-2 !py-1 h-auto text-[10px] flex-1 sm:flex-none justify-center" icon="tag" x-on:click="printInvoice('{{ route('sales.orders.shipping-label', $order->id) }}', 'Label-{{ $order->so_number }}')" x-bind:disabled="printing">
                            <span x-show="!printing">Cetak Label Alamat</span>
                            <span x-show="printing" style="display: none;">Mencetak...</span>
                        </flux:button>
                    </div>
                @endif
            </div>

            {{-- Merge / Digabungkan Alert & Status --}}
            @if($order->status === 'merged')
                @php
                    $parentSo = $order->mergedInto;
                    $childPostPayments = $parentSo ? \Modules\Sales\Models\SalesPayment::where('sales_order_id', $parentSo->id)
                        ->whereNull('original_so_id')
                        ->where('created_at', '>=', $order->updated_at)
                        ->where(function ($q) {
                            $q->whereNull('status')->orWhere('status', '!=', 'rejected');
                        })->get() : collect();
                    $isLocked = $childPostPayments->isNotEmpty();
                    $lockTotal = $isLocked ? number_format($childPostPayments->sum('amount'), 0, ',', '.') : 0;
                @endphp
                <div class="mt-3 p-3 bg-zinc-100 dark:bg-zinc-800/80 border border-zinc-300 dark:border-zinc-700 rounded-lg flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2 text-xs text-zinc-700 dark:text-zinc-300">
                        <flux:icon.arrow-path-rounded-square class="w-4 h-4 text-indigo-500 shrink-0" />
                        <div>
                            <span>Pesanan ini berstatus <strong>Digabungkan</strong> ke SO Induk: </span>
                            <strong class="font-mono text-indigo-600 dark:text-indigo-400 font-bold">{{ $order->mergedInto?->so_number }}</strong>
                            @if($isLocked)
                                <div class="text-[11px] text-red-600 dark:text-red-400 font-medium flex items-center gap-1 mt-0.5">
                                    <flux:icon.lock-closed class="w-3 h-3 shrink-0 text-red-500" />
                                    Pemisahan terkunci: terdapat pembayaran baru Rp {{ $lockTotal }} di SO Induk.
                                </div>
                            @endif
                        </div>
                    </div>
                    @if(auth()->user()->hasAnyRole(['Manager', 'Super Admin', 'Kepala Sales']))
                        <flux:button size="xs" variant="subtle" icon="{{ $isLocked ? 'lock-closed' : 'scissors' }}" wire:click="$set('showUnmergeCurrentConfirm', true)" class="{{ $isLocked ? 'text-red-600 hover:text-red-700' : 'text-amber-600 hover:text-amber-700' }} shrink-0">
                            {{ $isLocked ? 'Pemisahan Terkunci' : 'Pisahkan SO Ini' }}
                        </flux:button>
                    @endif
                </div>
            @endif

            @if($order->mergedOrders && $order->mergedOrders->count() > 0)
                <div class="mt-3 p-3 bg-indigo-50/70 dark:bg-indigo-950/20 border border-indigo-200 dark:border-indigo-800 rounded-lg">
                    <div class="text-xs font-bold text-indigo-900 dark:text-indigo-300 flex items-center gap-1.5 mb-2">
                        <flux:icon.arrow-path-rounded-square class="w-4 h-4 text-indigo-600 shrink-0" />
                        Pesanan Lain Yang Digabung ke Sini ({{ $order->mergedOrders->count() }}):
                    </div>
                    <div class="space-y-1.5">
                        @foreach($order->mergedOrders as $childOrder)
                            @php
                                $childPostPayments = ($order->payments ?? collect())->filter(function ($payment) use ($childOrder) {
                                    return is_null($payment->original_so_id)
                                        && $payment->created_at >= $childOrder->updated_at
                                        && $payment->status !== 'rejected';
                                });
                                $isChildLocked = $childPostPayments->isNotEmpty();
                                $childPostTotal = $isChildLocked ? number_format($childPostPayments->sum('amount'), 0, ',', '.') : 0;
                            @endphp
                            <div class="flex items-center justify-between bg-white dark:bg-zinc-800 px-3 py-1.5 rounded border border-indigo-100 dark:border-zinc-700 text-xs">
                                <div class="flex items-center gap-2">
                                    <span class="font-mono font-bold text-zinc-800 dark:text-zinc-200">{{ $childOrder->so_number }}</span>
                                    <span class="text-zinc-300 dark:text-zinc-600">&bull;</span>
                                    <span class="text-zinc-500">{{ \Carbon\Carbon::parse($childOrder->order_date)->format('d M Y') }}</span>
                                    <span class="text-zinc-300 dark:text-zinc-600">&bull;</span>
                                    <span class="text-zinc-500">{{ $childOrder->items->count() }} item</span>
                                    @if($isChildLocked)
                                        <span class="text-[10px] font-semibold text-red-600 dark:text-red-400 bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800 px-1.5 py-0.5 rounded flex items-center gap-1" title="Terkunci: Ada pembayaran Rp {{ $childPostTotal }} setelah merger">
                                            <flux:icon.lock-closed class="w-3 h-3 text-red-500" />
                                            Terkunci (Ada Bayar Rp {{ $childPostTotal }})
                                        </span>
                                    @endif
                                </div>
                                @if(auth()->user()->hasAnyRole(['Manager', 'Super Admin', 'Kepala Sales']))
                                    @if($isChildLocked)
                                        <flux:button size="xs" variant="ghost" icon="lock-closed" wire:click="executeUnmergeChild({{ $childOrder->id }})" class="text-zinc-400 hover:text-red-600" title="Klik untuk info proteksi">
                                            Terkunci
                                        </flux:button>
                                    @else
                                        <flux:button size="xs" variant="ghost" icon="scissors" wire:click="executeUnmergeChild({{ $childOrder->id }})" wire:confirm="Pisahkan pesanan {{ $childOrder->so_number }} dari SO ini?" class="text-amber-600 hover:text-amber-700">
                                            Pisahkan
                                        </flux:button>
                                    @endif
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                {{-- Customer & Shipping Address Info --}}
                <div class="flex flex-col gap-2 bg-zinc-50 dark:bg-zinc-800/40 rounded-lg p-2.5 border border-zinc-200 dark:border-zinc-700">
                    <div class="flex items-start gap-3">
                        <flux:avatar src="{{ $order->customer?->image ? Storage::url($order->customer->image) : '' }}" fallback="{{ substr($order->customer?->name ?? '?', 0, 2) }}" size="sm" class="shrink-0" />
                        <div class="min-w-0 flex-1">
                            <div class="flex justify-between items-start">
                                <div class="font-semibold text-sm text-zinc-900 dark:text-zinc-100">{{ $order->customer?->name ?? 'Pelanggan Terhapus' }}</div>
                                <button type="button" wire:click="openCustomAddressModal" class="text-[10px] text-indigo-600 hover:text-indigo-800 dark:text-indigo-400 font-bold underline shrink-0">
                                    Edit Alamat Tujuan
                                </button>
                            </div>
                            <div class="flex flex-col gap-0.5 text-[10px] text-zinc-500 mt-0.5">
                                @if($order->customer?->phone)
                                    <span>📞 {{ $order->customer->phone }}</span>
                                @endif
                                @if($order->customer?->address)
                                    <span class="truncate" title="{{ $order->customer->address }}">📍 Pemesan: {{ $order->customer->address }}</span>
                                @endif
                            </div>
                        </div>
                    </div>

                    @if(!empty($order->shipping_address) || !empty($order->recipient_name))
                        <div class="mt-1 pt-1.5 border-t border-zinc-200 dark:border-zinc-700/60 text-[10px]">
                            <div class="flex items-center justify-between">
                                <span class="font-bold text-amber-700 dark:text-amber-400 uppercase text-[9px] flex items-center gap-1">
                                    <flux:icon.map-pin class="w-3 h-3" /> Alamat Tujuan Khusus:
                                </span>
                            </div>
                            <div class="font-bold text-zinc-800 dark:text-zinc-200 mt-0.5">
                                {{ $order->shipping_recipient_name }} ({{ $order->shipping_recipient_phone }})
                            </div>
                            <div class="text-zinc-600 dark:text-zinc-400 truncate" title="{{ $order->full_shipping_address }}">
                                {{ $order->full_shipping_address }}
                            </div>
                        </div>
                    @endif
                </div>
                
                {{-- Payment Status --}}
                @if($canViewPrices)
                    @php
                        $paymentSummary = $order->getPaymentSummary();
                        $verifiedPay = (float) $paymentSummary['verified'];
                        $pendingPay = (float) $paymentSummary['pending'];
                        $rejectedPay = (float) $paymentSummary['rejected'];
                        $sisaPay = (float) $paymentSummary['remaining_verified'];
                        $effectivePayStatus = $paymentSummary['effective_status'];

                        $detailPayTheme = match ($effectivePayStatus) {
                            'paid' => [
                                'box' => 'bg-emerald-50 dark:bg-emerald-900/10 border-emerald-200 dark:border-emerald-900/50',
                                'label' => 'text-emerald-800 dark:text-emerald-400',
                                'amount' => 'text-emerald-700 dark:text-emerald-400',
                                'badgeColor' => 'green',
                                'badgeText' => 'LUNAS',
                            ],
                            'partial' => [
                                'box' => 'bg-amber-50 dark:bg-amber-900/10 border-amber-200 dark:border-amber-900/50',
                                'label' => 'text-amber-800 dark:text-amber-400',
                                'amount' => 'text-amber-700 dark:text-amber-400',
                                'badgeColor' => 'amber',
                                'badgeText' => 'DP / SEBAGIAN',
                            ],
                            default => [
                                'box' => $pendingPay > 0
                                    ? 'bg-amber-50/70 dark:bg-amber-950/20 border-amber-200 dark:border-amber-900/50'
                                    : 'bg-red-50 dark:bg-red-900/10 border-red-200 dark:border-red-900/50',
                                'label' => $pendingPay > 0
                                    ? 'text-amber-800 dark:text-amber-400'
                                    : 'text-red-800 dark:text-red-400',
                                'amount' => $pendingPay > 0
                                    ? 'text-amber-700 dark:text-amber-400'
                                    : 'text-red-700 dark:text-red-400',
                                'badgeColor' => 'red',
                                'badgeText' => 'BELUM BAYAR',
                            ],
                        };
                    @endphp
                    <div class="{{ $detailPayTheme['box'] }} rounded-lg p-2.5 border flex flex-col justify-center gap-1">
                        <div class="flex justify-between items-start gap-1">
                            <span class="text-[10px] font-bold {{ $detailPayTheme['label'] }} uppercase tracking-wider">Total Tagihan</span>
                            <div class="flex flex-wrap justify-end gap-1">
                                <flux:badge size="sm" class="!text-[9px] !py-0 !px-1.5 h-4" color="{{ $detailPayTheme['badgeColor'] }}">
                                    {{ $detailPayTheme['badgeText'] }}
                                </flux:badge>
                                @if($pendingPay > 0)
                                    <flux:badge size="sm" class="!text-[9px] !py-0 !px-1.5 h-4" color="amber">
                                        PENDING VERIFIKASI
                                    </flux:badge>
                                @endif
                            </div>
                        </div>
                        <div class="text-base font-black {{ $detailPayTheme['amount'] }}">
                            Rp {{ number_format($order->total_amount, 0, ',', '.') }}
                        </div>
                        <div class="pt-1 border-t border-black/10 dark:border-white/10 space-y-0.5 text-[10px]">
                            <div class="flex justify-between font-medium {{ $verifiedPay > 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-zinc-500 dark:text-zinc-400' }}">
                                <span>Tervalidasi:</span>
                                <span>Rp {{ number_format($verifiedPay, 0, ',', '.') }}</span>
                            </div>
                            @if($pendingPay > 0)
                                <div class="flex justify-between font-semibold text-amber-700 dark:text-amber-400">
                                    <span>Menunggu Verifikasi:</span>
                                    <span>Rp {{ number_format($pendingPay, 0, ',', '.') }}</span>
                                </div>
                            @endif
                            @if($rejectedPay > 0)
                                <div class="flex justify-between font-medium text-red-600 dark:text-red-400">
                                    <span>Ditolak:</span>
                                    <span>Rp {{ number_format($rejectedPay, 0, ',', '.') }}</span>
                                </div>
                            @endif
                            <div class="flex justify-between font-bold {{ $sisaPay <= 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-600 dark:text-red-400' }}">
                                <span>Sisa Tagihan:</span>
                                <span>Rp {{ number_format($sisaPay, 0, ',', '.') }}</span>
                            </div>
                        </div>
                    </div>
                @else
                    <div class="bg-zinc-50 dark:bg-zinc-800/40 rounded-lg p-2.5 border border-zinc-200 dark:border-zinc-700 flex items-center justify-center">
                        <span class="text-xs text-zinc-400 italic">Info Harga Disembunyikan</span>
                    </div>
                @endif
            </div>

            {{-- Rincian Status Pembayaran per Transaksi --}}
            @if($canViewPrices && $order->payments->isNotEmpty())
                <div x-data="{ openPayments: {{ $pendingPay > 0 ? 'true' : 'false' }} }" class="border border-zinc-200 dark:border-zinc-700 rounded-lg overflow-hidden">
                    <button type="button"
                            @click="openPayments = !openPayments"
                            class="w-full flex items-center justify-between px-3 py-1.5 bg-zinc-50 dark:bg-zinc-800/60 hover:bg-zinc-100 dark:hover:bg-zinc-800 transition-colors text-left">
                        <span class="text-[11px] font-bold text-zinc-700 dark:text-zinc-200 flex items-center gap-1.5">
                            <flux:icon.banknotes class="w-3.5 h-3.5 text-emerald-600" />
                            Rincian Pembayaran ({{ $order->payments->count() }})
                            @if($pendingPay > 0)
                                <span class="px-1.5 py-0.5 rounded bg-amber-100 dark:bg-amber-900/40 text-amber-700 dark:text-amber-300 text-[9px] font-bold">
                                    {{ $order->payments->where('status', 'pending')->count() }} Pending Verifikasi
                                </span>
                            @endif
                        </span>
                        <svg class="w-3.5 h-3.5 text-zinc-500 transition-transform duration-200 shrink-0" :class="openPayments ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>
                    <div x-show="openPayments" x-cloak class="p-2.5 bg-white dark:bg-zinc-900 space-y-1.5 border-t border-zinc-200 dark:border-zinc-700">
                        @foreach($order->payments->sortByDesc('id') as $pmt)
                            @php $pmtStatus = $pmt->status ?? 'pending'; @endphp
                            <div class="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded border text-[11px] {{ $pmtStatus === 'pending' ? 'border-amber-200 bg-amber-50/50 dark:border-amber-800/60 dark:bg-amber-950/20' : ($pmtStatus === 'rejected' ? 'border-red-200 bg-red-50/40 dark:border-red-900/50 dark:bg-red-950/20' : 'border-emerald-200 bg-emerald-50/40 dark:border-emerald-900/50 dark:bg-emerald-950/20') }}">
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <span class="font-bold text-zinc-900 dark:text-zinc-100">Rp {{ number_format($pmt->amount, 0, ',', '.') }}</span>
                                        <span class="uppercase text-[9px] font-semibold text-zinc-500">{{ $pmt->payment_method }}</span>
                                        @if($pmt->financeAccount)
                                            <span class="text-[10px] text-zinc-500">&bull; {{ $pmt->financeAccount->name }}</span>
                                        @endif
                                        @if($pmtStatus === 'verified')
                                            <flux:badge size="sm" color="green" class="!text-[9px] !py-0 !px-1.5">Tervalidasi</flux:badge>
                                        @elseif($pmtStatus === 'pending')
                                            <flux:badge size="sm" color="amber" class="!text-[9px] !py-0 !px-1.5">Pending Verifikasi</flux:badge>
                                        @else
                                            <flux:badge size="sm" color="red" class="!text-[9px] !py-0 !px-1.5">Ditolak</flux:badge>
                                        @endif
                                    </div>
                                    <div class="text-[10px] text-zinc-500 dark:text-zinc-400">
                                        {{ \Carbon\Carbon::parse($pmt->payment_date)->translatedFormat('d M Y') }}
                                        @if($pmtStatus === 'verified' && $pmt->verifier)
                                            &bull; Oleh {{ $pmt->verifier->name }}
                                        @elseif($pmtStatus === 'rejected' && $pmt->rejection_reason)
                                            &bull; <span class="text-red-600 dark:text-red-400">{{ $pmt->rejection_reason }}</span>
                                        @endif
                                    </div>
                                </div>
                                @if($pmtStatus === 'pending' && (auth()->user()->can('sales.payment.validate') || auth()->user()->hasAnyRole(['Super Admin', 'Manager'])))
                                    <flux:button size="xs" variant="outline" icon="check-circle" wire:click="$dispatch('open-payment-modal', { orderId: {{ $order->id }} })" class="shrink-0">
                                        Validasi
                                    </flux:button>
                                @endif
                                @if($pmt->proof_path)
                                    <button type="button"
                                            @click.stop="$dispatch('open-lightbox', { url: '{{ Storage::url($pmt->proof_path) }}' })"
                                            class="shrink-0 w-8 h-8 rounded overflow-hidden border border-zinc-200 dark:border-zinc-700 hover:opacity-80 transition"
                                            title="Lihat Bukti Pembayaran">
                                        <img src="{{ Storage::url($pmt->proof_path) }}" class="w-full h-full object-cover" />
                                    </button>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Visual Progress Tracker & Lacak Produksi/Pengadaan --}}
            @php
                $tracking = $order->getTrackingSummary();
                $linkedRequests = \Modules\Inventory\Models\InventoryRequest::with(['item.unit'])
                    ->where('reference_number', $order->so_number)
                    ->whereIn('status', ['draft', 'review'])
                    ->get();
                $linkedProductions = \Modules\Production\Models\ProductionOrder::with(['item', 'purchaseOrder.vendor'])
                    ->where('reference_number', $order->so_number)
                    ->where('status', '!=', 'archived')
                    ->get();
            @endphp

            <div class="rounded-lg border border-zinc-200 dark:border-zinc-700 bg-zinc-50/70 dark:bg-zinc-800/40 p-2.5 space-y-2.5">
                <div class="grid grid-cols-4 gap-1 text-[10px] font-semibold text-center">
                    @foreach([1 => '1. Order', 2 => '2. Stok / Produksi', 3 => '3. Packing & Kirim', 4 => '4. Selesai'] as $stepNum => $stepLabel)
                        <div class="py-1 px-1.5 rounded {{ $tracking['step'] >= $stepNum ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-zinc-100 text-zinc-400 dark:bg-zinc-800 dark:text-zinc-500' }}">
                            {{ $stepLabel }}
                        </div>
                    @endforeach
                </div>

                @if($linkedRequests->isNotEmpty())
                    @php
                        $warehouseDelegated = is_area_delegated('warehouse');
                        $allowInlineProcurement = ! $warehouseDelegated
                            && (auth()->user()->can('inventory.request.update') || auth()->user()->hasAnyRole(['Super Admin', 'Manager', 'Kepala Sales']));
                    @endphp
                    <div class="rounded-lg border border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/20 p-2.5 space-y-2">
                        <div class="flex items-center justify-between gap-2 flex-wrap">
                            <div class="text-[11px] font-bold text-amber-800 dark:text-amber-300 flex items-center gap-1.5">
                                <flux:icon.exclamation-triangle class="w-3.5 h-3.5 text-amber-600" />
                                @if($allowInlineProcurement)
                                    Kekurangan Stok — Pilih Tindak Lanjut (Opsi A):
                                @elseif(! $warehouseDelegated)
                                    Kekurangan Stok — Menunggu Tindak Lanjut Owner / Pengadaan:
                                @else
                                    Kekurangan Stok — Menunggu Tindak Lanjut Tim Gudang / PPIC:
                                @endif
                            </div>
                            @if($warehouseDelegated && auth()->user()->can('inventory.request.view'))
                                <a href="{{ route('inventory.requests') }}" wire:navigate class="text-[10px] font-semibold text-amber-700 dark:text-amber-300 hover:underline">
                                    Buka Antrean Gudang &rarr;
                                </a>
                            @endif
                        </div>
                        @foreach($linkedRequests as $req)
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 bg-white/80 dark:bg-zinc-900/60 p-2 rounded border border-amber-100 dark:border-amber-900/40 text-xs">
                                <div>
                                    <span class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $req->item->name ?? 'Barang' }}</span>
                                    <span class="text-amber-700 dark:text-amber-400 font-bold ml-1">(Kurang {{ $req->requested_qty }} {{ $req->item->unit->name ?? 'pcs' }})</span>
                                </div>
                                @if($allowInlineProcurement)
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        @if(is_production_enabled())
                                            <flux:button size="xs" variant="primary" icon="wrench-screwdriver" wire:click="inlineRouteToProduction({{ $req->id }})">
                                                Buat Produksi
                                            </flux:button>
                                        @endif
                                        <flux:button size="xs" variant="outline" icon="shopping-cart" wire:click="inlineRouteToPurchase({{ $req->id }})">
                                            Buat PO Belanja
                                        </flux:button>
                                    </div>
                                @else
                                    <span class="px-2 py-0.5 rounded bg-amber-100 dark:bg-amber-900/40 text-amber-800 dark:text-amber-300 text-[10px] font-semibold shrink-0">
                                        {{ $warehouseDelegated ? 'Antrean PPIC ('.strtoupper($req->status).')' : 'Menunggu Pengadaan' }}
                                    </span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif

                @if($linkedProductions->isNotEmpty())
                    <div class="rounded-lg border border-purple-200 dark:border-purple-800/60 bg-purple-50/50 dark:bg-purple-950/20 p-2.5 space-y-1.5">
                        <div class="text-[11px] font-bold text-purple-800 dark:text-purple-300 flex items-center gap-1.5">
                            <flux:icon.wrench-screwdriver class="w-3.5 h-3.5 text-purple-600" />
                            Progres Produksi & Pengrajin ({{ $linkedProductions->count() }} SPK):
                        </div>
                        @foreach($linkedProductions as $prod)
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 bg-white/80 dark:bg-zinc-900/60 px-2.5 py-1.5 rounded border border-purple-100 dark:border-purple-900/40 text-[11px]">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="font-mono font-bold text-zinc-900 dark:text-zinc-100">{{ $prod->order_number }}</span>
                                    <span class="text-zinc-600 dark:text-zinc-300">{{ $prod->item->name ?? '-' }} ({{ $prod->requested_qty }})</span>
                                    <flux:badge size="sm" color="purple">{{ strtoupper(str_replace('_', ' ', $prod->status)) }}</flux:badge>
                                    @if($prod->phase_type)
                                        <span class="text-purple-700 dark:text-purple-300 font-semibold">Fase: {{ ucfirst($prod->phase_type) }}</span>
                                    @endif
                                    @if($prod->purchaseOrder?->vendor)
                                        <span class="text-zinc-500">• {{ $prod->purchaseOrder->vendor->name }}</span>
                                    @endif
                                </div>
                                <flux:button size="xs" variant="ghost" wire:click="$dispatch('open-prod-detail-modal', { orderId: {{ $prod->id }} })">
                                    Detail SPK
                                </flux:button>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Notes (collapsible) --}}
            @if($order->notes)
                <div x-data="{ open: false }" class="border border-zinc-200 dark:border-zinc-700 rounded-lg overflow-hidden">
                    <button @click="open = !open"
                            class="w-full flex items-center justify-between px-3 py-1.5 bg-amber-50 dark:bg-amber-900/20 hover:bg-amber-100 dark:hover:bg-amber-900/40 transition-colors text-left border-b border-transparent"
                            :class="open ? '!border-amber-200 dark:!border-amber-800/50' : ''">
                        <span class="text-[11px] font-bold text-amber-700 dark:text-amber-400 flex items-center gap-1.5">
                            💬 Catatan Khusus
                            <span class="font-normal text-amber-600/70 dark:text-amber-500/70 italic" x-show="!open">— {{ Str::limit(strip_tags($order->notes), 60) }}</span>
                        </span>
                        <svg class="w-3.5 h-3.5 text-amber-600/70 transition-transform duration-200 shrink-0" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>
                    <div x-show="open"
                         x-transition:enter="transition ease-out duration-200"
                         x-transition:enter-start="opacity-0 -translate-y-1"
                         x-transition:enter-end="opacity-100 translate-y-0"
                         x-cloak
                         class="px-3 py-2 bg-white dark:bg-zinc-900 text-[11px] text-zinc-700 dark:text-zinc-300 prose prose-xs max-w-none prose-p:my-0.5">
                        {!! nl2br(e($order->notes)) !!}
                    </div>
                </div>
            @endif

            {{-- Items Table - Ultra Compact --}}
            <div class="border border-zinc-200 dark:border-zinc-700 rounded-lg overflow-hidden">
                <table class="w-full text-xs table-mobile-items">
                    <thead class="bg-zinc-50 dark:bg-zinc-800 text-zinc-500 border-b border-zinc-200 dark:border-zinc-700">
                        <tr>
                            <th class="px-3 py-1.5 font-semibold text-left">Barang</th>
                            <th class="px-2 py-1.5 font-semibold text-right w-12">Qty</th>
                            @if($canViewPrices)
                            <th class="px-2 py-1.5 font-semibold text-right w-24">Harga</th>
                            <th class="px-3 py-1.5 font-semibold text-right w-28">Subtotal</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach($order->items as $item)
                            <tr class="hover:bg-zinc-50/50 dark:hover:bg-zinc-800/30">
                                <td class="px-3 py-2">
                                    <div class="flex items-start gap-3">
                                        @php
                                            $itemImage = null;
                                            if (!empty($item->custom_attachments) && is_array($item->custom_attachments) && count($item->custom_attachments) > 0) {
                                                $itemImage = $item->custom_attachments[0]['path'] ?? ($item->custom_attachments[0] ?? null);
                                            }
                                            if (!$itemImage && $item->item) {
                                                $itemImage = $item->item->image;
                                            }
                                        @endphp
                                        @if($itemImage && is_string($itemImage))
                                            <div class="shrink-0 w-10 h-10 rounded overflow-hidden border border-zinc-200 dark:border-zinc-700 bg-zinc-100 cursor-zoom-in hover:opacity-80 transition-opacity mt-0.5"
                                                 @click.stop="$dispatch('open-lightbox', { url: '{{ Storage::url($itemImage) }}' })"
                                                 title="Lihat Gambar">
                                                <img src="{{ Storage::url($itemImage) }}" class="w-full h-full object-cover">
                                            </div>
                                        @else
                                            <div class="shrink-0 w-10 h-10 rounded border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 flex items-center justify-center text-zinc-400 mt-0.5">
                                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                            </div>
                                        @endif
                                        <div>
                                            <div class="font-medium text-zinc-900 dark:text-zinc-100 leading-snug flex items-center gap-1.5 flex-wrap">
                                                @if($item->item->alias)
                                                    <span class="font-bold">{{ $item->item->alias }}</span> <span class="text-xs text-zinc-500 normal-case font-normal">- {{ $item->item->name }}</span>
                                                @else
                                                    {{ $item->item->name }}
                                                @endif
                                                @if(!empty($item->custom_attributes) || !empty($item->custom_attachments) || str_contains(strtoupper($item->notes ?? ''), '[CUSTOM]'))
                                                    <span class="px-1.5 py-0.5 rounded text-[8px] font-bold bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-500 border border-amber-200 dark:border-amber-800">CUSTOM</span>
                                                @endif
                                            </div>
                                            <div class="font-mono text-[10px] text-zinc-400">{{ $item->item->code }}</div>
                                            @if(!empty($item->custom_attributes))
                                                <div class="mt-1">
                                                    @foreach($item->custom_attributes as $attr)
                                                        <div class="text-[10px] text-amber-600 dark:text-amber-500 leading-tight">
                                                            <span class="font-medium">{{ $attr['key'] ?? '-' }}:</span> {{ $attr['value'] ?? '-' }}
                                                        </div>
                                                    @endforeach
                                                </div>
                                            @endif
                                            @if($item->notes)
                                                <div class="text-[10px] text-zinc-500 mt-0.5 italic flex items-start gap-1">
                                                    <span class="text-blue-500 mt-1">↳</span> 
                                                    <div class="prose prose-xs prose-p:my-0 leading-tight flex-1">{!! $item->notes !!}</div>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td class="px-2 py-2 text-right text-zinc-700 dark:text-zinc-300" data-label="Qty">
                                    <span>{{ number_format($item->qty, 0, ',', '.') }} <span class="text-[10px] text-zinc-500 font-normal">{{ $item->item->unit->name ?? 'pcs' }}</span></span>
                                </td>
                                @if($canViewPrices)
                                <td class="px-2 py-2 text-right text-zinc-600 dark:text-zinc-400" data-label="Harga">{{ number_format($item->unit_price, 0, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right font-semibold text-zinc-800 dark:text-zinc-200" data-label="Subtotal">{{ number_format($item->subtotal, 0, ',', '.') }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                    @if($canViewPrices)
                    <tfoot class="bg-zinc-50 dark:bg-zinc-800/50 border-t border-zinc-200 dark:border-zinc-700">
                        @if($order->packing_fee > 0 || $order->shipping_fee > 0 || $order->discount > 0)
                            @if($order->packing_fee > 0)
                            <tr>
                                <td colspan="3" class="px-3 py-1 text-right text-[10px] text-zinc-500">Biaya Packing</td>
                                <td class="px-3 py-1 text-right text-[10px] font-medium text-zinc-600 dark:text-zinc-300">Rp {{ number_format($order->packing_fee, 0, ',', '.') }}</td>
                            </tr>
                            @endif
                            @if($order->shipping_fee > 0)
                            <tr>
                                <td colspan="3" class="px-3 py-1 text-right text-[10px] text-zinc-500">Ongkir ({{ $order->courier_vendor ?? '-' }})</td>
                                <td class="px-3 py-1 text-right text-[10px] font-medium text-zinc-600 dark:text-zinc-300">Rp {{ number_format($order->shipping_fee, 0, ',', '.') }}</td>
                            </tr>
                            @endif
                            @if($order->discount > 0)
                            <tr>
                                <td colspan="3" class="px-3 py-1 text-right text-[10px] text-zinc-500">Diskon</td>
                                <td class="px-3 py-1 text-right text-[10px] font-medium text-red-500">-Rp {{ number_format($order->discount, 0, ',', '.') }}</td>
                            </tr>
                            @endif
                        @endif
                        <tr>
                            <td colspan="{{ $canViewPrices ? '3' : '1' }}" class="px-3 py-2 text-right text-xs font-bold text-zinc-600 dark:text-zinc-400 border-t border-zinc-200 dark:border-zinc-700">TOTAL</td>
                            <td class="px-3 py-2 text-right font-black text-emerald-600 dark:text-emerald-400 border-t border-zinc-200 dark:border-zinc-700">Rp {{ number_format($order->total_amount, 0, ',', '.') }}</td>
                        </tr>
                    </tfoot>
                    @endif
                </table>
            </div>

            {{-- Footer actions --}}
            <div x-data="{
                clicks: 0,
                timer: null,
                showAdvanced: false,
                registerClick() {
                    this.clicks++;
                    clearTimeout(this.timer);
                    if (this.clicks >= 3) {
                        this.showAdvanced = !this.showAdvanced;
                        this.clicks = 0;
                    } else {
                        this.timer = setTimeout(() => { this.clicks = 0; }, 700);
                    }
                }
            }" class="flex justify-between items-center gap-2 pt-2 border-t border-zinc-100 dark:border-zinc-800">
                {{-- Sisi Kiri: Trigger Titik Tiga & Tombol Batalkan (Void) --}}
                <div class="flex items-center gap-2">
                    @if(auth()->user()->hasAnyRole(['Super Admin', 'Kepala Sales', 'Manager']))
                        <button type="button" 
                                @click="registerClick()" 
                                class="p-1.5 text-zinc-400 hover:text-zinc-600 dark:text-zinc-500 dark:hover:text-zinc-300 rounded-md transition select-none opacity-40 hover:opacity-100" 
                                title="Menu Lanjutan">
                            <flux:icon.ellipsis-horizontal class="w-4 h-4" />
                        </button>

                        @if(in_array($order->status, ['draft', 'pending_approval', 'processing', 'packing']))
                            <div x-show="showAdvanced" x-cloak x-transition.opacity.duration.200ms>
                                <flux:button size="sm" variant="danger" icon="x-mark" wire:click="$set('showVoidModal', true)">
                                    Batalkan (Void)
                                </flux:button>
                            </div>
                        @elseif(in_array($order->status, ['void', 'rejected', 'cancelled']))
                            <div x-show="showAdvanced" x-cloak x-transition.opacity.duration.200ms>
                                <flux:button size="sm" variant="primary" class="!bg-emerald-600 hover:!bg-emerald-700 !text-white" icon="arrow-uturn-left" wire:click="openRestoreModal">
                                    Pulihkan (Restore)
                                </flux:button>
                            </div>
                        @endif
                    @endif
                </div>

                {{-- Sisi Kanan: Tombol Gabungkan (Muncul saat 3x klik) & Tutup Modal --}}
                <div class="flex items-center gap-2 flex-wrap justify-end">
                    @if(auth()->user()->hasAnyRole(['Manager', 'Super Admin', 'Kepala Sales']) && $order->status !== 'merged')
                        @php $mergeCandidates = $this->getMergeCandidates(); @endphp
                        @if($mergeCandidates->isNotEmpty())
                            <div x-show="showAdvanced" x-cloak x-transition.opacity.duration.200ms>
                                <flux:button size="sm" variant="subtle" icon="arrow-path-rounded-square" wire:click="openMergeModal" class="border-indigo-200 text-indigo-700 hover:bg-indigo-50 dark:border-indigo-800 dark:text-indigo-300 dark:hover:bg-indigo-950/40">
                                    Gabungkan Pesanan ({{ $mergeCandidates->count() }} lainnya)
                                </flux:button>
                            </div>
                        @endif
                    @endif
                    @if($canViewPrices && $order->payment_status !== 'paid' && !in_array($order->status, ['void', 'rejected', 'cancelled', 'merged']))
                        <flux:button size="sm" variant="outline" icon="banknotes" wire:click="$dispatch('open-payment-modal', { orderId: {{ $order->id }} })">
                            Bayar
                        </flux:button>
                    @endif
                    @if(!is_area_delegated('warehouse') || auth()->user()->hasAnyRole(['Kepala Gudang', 'Staf Gudang', 'Staf Gudang Fulfillment']))
                        @if($order->status === 'processing')
                            <flux:button size="sm" variant="primary" icon="cube" wire:click="$dispatch('open-fulfillment-modal', { orderId: {{ $order->id }} })">
                                Siapkan Barang / Scan ID
                            </flux:button>
                        @endif
                    @endif
                    @if(!is_area_delegated('warehouse') || auth()->user()->hasAnyRole(['Super Admin', 'Manager', 'Kepala Sales', 'Staf Sales']))
                        @if($order->status === 'packing')
                            <flux:button size="sm" variant="primary" icon="truck" wire:click="$dispatch('open-shipping-modal', { orderId: {{ $order->id }} })">
                                Kirim & Input Resi
                            </flux:button>
                        @elseif(in_array($order->status, ['shipping', 'arrived']))
                            <flux:button size="sm" variant="primary" icon="check-badge" wire:click="inlineMarkCompleted">
                                Tandai Selesai
                            </flux:button>
                        @endif
                    @endif
                    @if(auth()->user()->hasRole('Super Admin') && in_array($order->status, ['draft', 'pending_approval', 'processing', 'packing', 'pending_outbound', 'ready_to_ship']))
                        <flux:button size="sm" variant="outline" icon="bolt" wire:click="$dispatch('open-completed-modal', { orderId: {{ $order->id }} })" class="border-amber-300 text-amber-700 hover:bg-amber-50 dark:border-amber-700 dark:text-amber-300 dark:hover:bg-amber-950/30">
                            Paksa Selesai
                        </flux:button>
                    @endif
                    <flux:button size="sm" variant="ghost" wire:click="$set('show', false)">Tutup Modal</flux:button>
                </div>
            </div>
        @else
            <div class="p-8 text-center text-zinc-500">Memuat data...</div>
        @endif
    </x-modal>

    <!-- Modal Konfirmasi Void -->
    <x-modal wire:model="showVoidModal" maxWidth="md">
        @if($order)
            <div class="p-6">
                <div class="flex items-center gap-3 mb-4 text-red-600">
                    <div class="p-2 bg-red-100 dark:bg-red-900/30 rounded-full">
                        <flux:icon.exclamation-triangle class="w-6 h-6" />
                    </div>
                    <h3 class="text-lg font-bold">Batalkan Pesanan (Void)</h3>
                </div>
                
                <p class="text-sm text-zinc-600 dark:text-zinc-400 mb-4">
                    Anda yakin ingin membatalkan pesanan <strong>{{ $order->so_number }}</strong>?
                </p>

                @php
                    $totalPaid = $order->payments()->where('status', 'verified')->sum('amount');
                    // Deteksi SPK sederhana
                    $hasSpk = \Modules\Production\Models\ProductionOrder::where('notes', 'like', "%{$order->so_number}%")
                                   ->orWhere('id', $order->production_order_id ?? 0)
                                   ->exists();
                @endphp

                @if($hasSpk)
                    <div class="p-4 bg-indigo-50 dark:bg-indigo-900/20 border border-indigo-200 dark:border-indigo-800 rounded-lg mb-4">
                        <p class="text-sm font-medium text-indigo-800 dark:text-indigo-400 mb-2">
                            ⚙️ Pesanan ini memiliki <strong>SPK Produksi</strong> yang sedang berjalan.
                        </p>
                        <flux:radio.group wire:model="voidSpkAction" label="Tindakan untuk SPK:" class="mt-2">
                            <flux:radio value="continue" label="Lanjutkan Produksi untuk Stok (MTS)" description="SPK dilepas dari pesanan ini dan hasil produksi akan masuk ke gudang sebagai stok internal." />
                            <flux:radio value="void" label="Batalkan SPK" description="Hentikan produksi jika belum terlanjur jalan jauh." />
                        </flux:radio.group>
                    </div>
                @endif

                @if($totalPaid > 0)
                    <div class="p-4 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 rounded-lg mb-4">
                        <p class="text-sm font-medium text-amber-800 dark:text-amber-500 mb-2">
                            ⚠️ Pelanggan sudah melakukan pembayaran/DP sebesar <strong>Rp {{ number_format($totalPaid, 0, ',', '.') }}</strong>.
                        </p>
                        <flux:radio.group wire:model="voidRefundType" label="Penanganan Dana Masuk:" class="mt-2">
                            <flux:radio value="store_credit" label="Simpan sebagai Deposit (Store Credit)" description="Saldo ini dapat digunakan pelanggan untuk memotong tagihan belanja berikutnya." />
                            <flux:radio value="refund_cash" label="Refund Tunai (Kas)" description="Uang ditransfer balik (dikembalikan) ke pelanggan." />
                        </flux:radio.group>
                    </div>
                @endif

                <div class="flex justify-end gap-2 mt-6">
                    <flux:button variant="ghost" wire:click="$set('showVoidModal', false)">Batal</flux:button>
                    <flux:button variant="danger" wire:click="voidOrder">Ya, Void Pesanan</flux:button>
                </div>
            </div>
        @endif
    </x-modal>

    <!-- Modal Konfirmasi Restore -->
    <x-modal wire:model="showRestoreModal" maxWidth="md">
        @if($order)
            @php
                $voidDepositTx = \Modules\Finance\Models\FinanceTransaction::where('reference_type', \Modules\Sales\Models\SalesOrder::class)
                    ->where('reference_id', $order->id)
                    ->where('type', 'income')
                    ->where('description', 'like', "Titipan dari SO Void: {$order->so_number}%")
                    ->latest('id')
                    ->first();
                $voidCashRefundTx = \Modules\Finance\Models\FinanceTransaction::where('reference_type', \Modules\Sales\Models\SalesOrder::class)
                    ->where('reference_id', $order->id)
                    ->where('type', 'expense')
                    ->where('description', 'like', "Refund Tunai pembatalan SO: {$order->so_number}%")
                    ->latest('id')
                    ->first();
                $hasVoidedSpk = \Modules\Production\Models\ProductionOrder::where('status', 'void')
                    ->where(function ($q) use ($order) {
                        $q->where('notes', 'like', "%{$order->so_number}%")
                            ->orWhere('id', $order->production_order_id ?? 0);
                    })
                    ->exists();
                $canReverseDeposit = $voidDepositTx && $order->customer && (float) $order->customer->deposit_balance >= (float) $voidDepositTx->amount;
            @endphp
            <div class="p-6">
                <div class="flex items-center gap-3 mb-4 text-emerald-600 dark:text-emerald-400">
                    <div class="p-2 bg-emerald-100 dark:bg-emerald-900/30 rounded-full">
                        <flux:icon.arrow-uturn-left class="w-6 h-6" />
                    </div>
                    <div>
                        <h3 class="text-lg font-bold text-zinc-900 dark:text-zinc-100">Pulihkan Pesanan (Restore)</h3>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">SO {{ $order->so_number }} &bull; {{ $order->customer?->name ?? '-' }}</p>
                    </div>
                </div>

                <p class="text-sm text-zinc-600 dark:text-zinc-300 mb-4">
                    Anda yakin ingin mengembalikan pesanan <strong>{{ $order->so_number }}</strong> dari kolom Dibatalkan ke alur aktif?
                </p>

                <div class="space-y-4">
                    <flux:radio.group wire:model="restoreTargetStatus" label="Kembalikan ke Tahap:">
                        @if(requires_sales_approval())
                            <flux:radio value="pending_approval" label="Menunggu Persetujuan Kepala Sales" description="Pesanan akan ditinjau ulang sebelum diproses gudang." />
                        @endif
                        <flux:radio value="processing" label="Diproses Gudang" description="Langsung aktif di antrean pemenuhan gudang dan cek ulang kebutuhan stok (ATP)." />
                    </flux:radio.group>

                    @if($voidDepositTx)
                        <div class="p-3 bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800 rounded-lg text-xs space-y-2">
                            <div class="font-semibold text-amber-800 dark:text-amber-300">
                                Pesanan ini sebelumnya mencatat Deposit Pelanggan Rp {{ number_format($voidDepositTx->amount, 0, ',', '.') }} saat di-void.
                            </div>
                            @if($canReverseDeposit)
                                <flux:checkbox wire:model="restoreReverseCredit" label="Tarik kembali saldo deposit pelanggan sebesar Rp {{ number_format($voidDepositTx->amount, 0, ',', '.') }}" />
                            @else
                                <div class="text-red-600 dark:text-red-400">
                                    Saldo deposit pelanggan saat ini tidak mencukupi untuk ditarik otomatis. Harap sesuaikan pembayaran secara manual setelah restore.
                                </div>
                            @endif
                        </div>
                    @endif

                    @if($voidCashRefundTx)
                        <div class="p-3 bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800 rounded-lg text-xs text-amber-800 dark:text-amber-300">
                            Pesanan ini tercatat pernah melakukan <strong>Refund Tunai</strong> Rp {{ number_format($voidCashRefundTx->amount, 0, ',', '.') }} saat di-void. Harap periksa kembali riwayat pembayaran setelah dipulihkan.
                        </div>
                    @endif

                    @if($hasVoidedSpk)
                        <div class="p-3 bg-indigo-50 dark:bg-indigo-950/30 border border-indigo-200 dark:border-indigo-800 rounded-lg text-xs">
                            <flux:checkbox wire:model="restoreVoidedSpk" label="Aktifkan kembali SPK Produksi yang ikut dibatalkan bersama SO ini" />
                        </div>
                    @endif

                    <flux:textarea wire:model="restoreNotes" rows="2" label="Catatan Pemulihan (Opsional)" placeholder="Alasan pesanan dipulihkan..." />
                </div>

                <div class="flex justify-end gap-2 mt-6">
                    <flux:button variant="ghost" wire:click="$set('showRestoreModal', false)">Batal</flux:button>
                    <flux:button variant="primary" class="!bg-emerald-600 hover:!bg-emerald-700 !text-white" icon="arrow-uturn-left" wire:click="restoreOrder" wire:loading.attr="disabled">
                        Ya, Pulihkan Pesanan
                    </flux:button>
                </div>
            </div>
        @endif
    </x-modal>

    <!-- Modal Edit Alamat Pengiriman Custom (Flux UI) -->
    <x-modal wire:model="showCustomAddressModal" maxWidth="lg">
        <div class="p-6 space-y-6">
            <div class="flex items-center gap-3 pb-3 border-b border-zinc-200 dark:border-zinc-700">
                <div class="p-2.5 bg-indigo-50 dark:bg-indigo-900/30 text-indigo-600 dark:text-indigo-400 rounded-xl">
                    <flux:icon.map-pin class="w-6 h-6" />
                </div>
                <div>
                    <h3 class="text-base font-bold text-zinc-900 dark:text-zinc-100">Edit Alamat Tujuan Pengiriman</h3>
                    <p class="text-xs text-zinc-500 dark:text-zinc-400">Ubah penerima atau alamat tujuan khusus untuk Sales Order ini</p>
                </div>
            </div>

            <div class="space-y-4">
                <flux:input 
                    wire:model="recipient_name" 
                    label="Nama Penerima (Opsional)" 
                    placeholder="Kosongkan jika sama dengan Pemesan" 
                    description="Default Pemesan: {{ $order?->customer?->name ?? '-' }}" 
                    icon="user"
                />

                <flux:input 
                    wire:model="recipient_phone" 
                    label="No. HP / WA Penerima (Opsional)" 
                    placeholder="Kosongkan jika sama dengan HP Pemesan" 
                    description="Default HP Pemesan: {{ $order?->customer?->phone ?? '-' }}" 
                    icon="phone"
                />

                <flux:textarea 
                    wire:model="shipping_address" 
                    label="Alamat Tujuan Lengkap (Opsional)" 
                    rows="4" 
                    placeholder="Isi jika lokasi/alamat pengiriman berbeda dari alamat utama Pemesan..." 
                    description="Biarkan kosong jika memakai alamat utama pemesan." 
                />
            </div>

            <div class="flex justify-end gap-2 pt-2 border-t border-zinc-200 dark:border-zinc-700">
                <flux:button variant="ghost" wire:click="$set('showCustomAddressModal', false)">Batal</flux:button>
                <flux:button variant="primary" icon="check" wire:click="saveCustomAddress">Simpan Alamat</flux:button>
            </div>
        </div>
    </x-modal>

    <!-- Modal Pilih Pesanan untuk Digabungkan -->
    <x-modal wire:model="showMergeModal" maxWidth="md">
        @if($order)
            <div class="p-6">
                <div class="flex items-center gap-3 mb-4">
                    <div class="p-2.5 bg-indigo-50 dark:bg-indigo-900/30 text-indigo-600 dark:text-indigo-400 rounded-xl">
                        <flux:icon.arrow-path-rounded-square class="w-6 h-6" />
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-zinc-900 dark:text-zinc-100">Gabungkan ke {{ $order->so_number }}</h3>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">Pilih pesanan pelanggan {{ $order->customer?->name }} untuk digabungkan ke SO ini.</p>
                    </div>
                </div>

                @php $candidates = $this->getMergeCandidates(); @endphp
                <div class="space-y-2 mb-4 max-h-64 overflow-y-auto pr-1">
                    @forelse($candidates as $cand)
                        <label class="flex items-center justify-between p-3 rounded-lg border cursor-pointer transition {{ in_array($cand->id, $mergeCandidateIds) ? 'border-indigo-500 bg-indigo-50/50 dark:bg-indigo-950/30 dark:border-indigo-600' : 'border-zinc-200 dark:border-zinc-700 hover:bg-zinc-50 dark:hover:bg-zinc-800/50' }}">
                            <div class="flex items-center gap-3">
                                <input type="checkbox"
                                       wire:click="toggleMergeCandidate({{ $cand->id }})"
                                       @checked(in_array($cand->id, $mergeCandidateIds))
                                       class="w-4 h-4 rounded text-indigo-600 accent-indigo-600 border-zinc-300 dark:border-zinc-600 focus:ring-indigo-500 cursor-pointer" />
                                <div>
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <span class="font-mono text-sm font-bold text-zinc-800 dark:text-zinc-200">{{ $cand->so_number }}</span>
                                        @if($cand->mergedOrders->count() > 0)
                                            <span class="text-[9px] font-black text-indigo-700 dark:text-indigo-300 bg-indigo-100 dark:bg-indigo-950/60 border border-indigo-300 dark:border-indigo-800 px-1.5 py-0.5 rounded">
                                                INDUK (+{{ $cand->mergedOrders->count() }} SO)
                                            </span>
                                        @endif
                                    </div>
                                    <div class="text-[11px] text-zinc-500">
                                        {{ \Carbon\Carbon::parse($cand->order_date)->format('d M Y') }} &bull; {{ $cand->items->count() }} item
                                        @if($cand->mergedOrders->count() > 0)
                                            <span class="text-indigo-600 dark:text-indigo-400 font-medium">(membawa {{ $cand->mergedOrders->pluck('so_number')->join(', ') }})</span>
                                        @endif
                                    </div>
                                </div>
                            </div>
                            <div class="text-right">
                                <div class="text-xs font-bold text-zinc-800 dark:text-zinc-200">Rp {{ number_format($cand->total_amount, 0, ',', '.') }}</div>
                                <span class="text-[10px] uppercase font-semibold text-zinc-400">{{ $cand->status }}</span>
                            </div>
                        </label>
                    @empty
                        <div class="p-4 text-center text-xs text-zinc-500">Tidak ada pesanan lain yang tersedia.</div>
                    @endforelse
                </div>

                <div class="bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800 rounded-lg p-3 mb-5 text-xs text-amber-800 dark:text-amber-300 leading-relaxed">
                    <strong>Perhatian:</strong> Semua item dan pembayaran dari pesanan yang dipilih akan dipindahkan ke <strong>{{ $order->so_number }}</strong>. Jika pesanan yang dipilih sudah memiliki pesanan gabungan, seluruhnya akan <strong>otomatis diratakan (flat)</strong> menjadi anak langsung di bawah <strong>{{ $order->so_number }}</strong>.
                </div>

                <div class="flex justify-end gap-2">
                    <flux:button variant="ghost" wire:click="$set('showMergeModal', false)">Batal</flux:button>
                    <flux:button variant="primary" icon="arrow-path-rounded-square" wire:click="executeMergeIntoCurrent" :disabled="empty($mergeCandidateIds)">
                        Gabungkan Sekarang
                    </flux:button>
                </div>
            </div>
        @endif
    </x-modal>

    <!-- Modal Konfirmasi Pisahkan Current Order -->
    <x-modal wire:model="showUnmergeCurrentConfirm" maxWidth="sm">
        @if($order)
            @php
                $parentSo = $order->mergedInto;
                $childPostPayments = $parentSo ? \Modules\Sales\Models\SalesPayment::where('sales_order_id', $parentSo->id)
                    ->whereNull('original_so_id')
                    ->where('created_at', '>=', $order->updated_at)
                    ->where(function ($q) {
                        $q->whereNull('status')->orWhere('status', '!=', 'rejected');
                    })->get() : collect();
                $isLocked = $childPostPayments->isNotEmpty();
                $lockTotal = $isLocked ? number_format($childPostPayments->sum('amount'), 0, ',', '.') : 0;
            @endphp
            <div class="p-6">
                <h3 class="font-bold text-zinc-900 dark:text-white mb-2">Pisahkan SO Ini?</h3>
                @if($isLocked)
                    <div class="p-3 mb-4 bg-red-50 dark:bg-red-950/30 border border-red-200 dark:border-red-800 rounded-lg text-xs text-red-700 dark:text-red-400 leading-relaxed">
                        <div class="font-bold flex items-center gap-1.5 mb-1 text-red-800 dark:text-red-300">
                            <flux:icon.exclamation-triangle class="w-4 h-4 text-red-600 shrink-0" />
                            Pemisahan Terkunci (Proteksi Keuangan)
                        </div>
                        Pesanan ini memiliki pembayaran gabungan sebesar <strong>Rp {{ $lockTotal }}</strong> yang dicatat pada SO Induk setelah penggabungan. Harap sesuaikan atau batalkan pembayaran tersebut di menu Pembayaran terlebih dahulu sebelum memisahkan pesanan.
                    </div>
                @else
                    <p class="text-sm text-zinc-600 dark:text-zinc-400 mb-5">
                        Pesanan ini akan dipulihkan dari SO Induk ({{ $order->mergedInto?->so_number }}). Item dan pembayaran aslinya akan dikembalikan ke pesanan ini.
                    </p>
                @endif
                <div class="flex justify-end gap-2">
                    <flux:button variant="ghost" wire:click="$set('showUnmergeCurrentConfirm', false)">{{ $isLocked ? 'Tutup' : 'Batal' }}</flux:button>
                    @if(!$isLocked)
                        <flux:button variant="danger" icon="scissors" wire:click="executeUnmergeCurrent">
                            Pisahkan
                        </flux:button>
                    @endif
                </div>
            </div>
        @endif
    </x-modal>
</div>
