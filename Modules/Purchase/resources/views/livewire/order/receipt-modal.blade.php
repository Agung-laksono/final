<?php

use function Livewire\Volt\{state, on};
use Modules\Purchase\Models\PurchaseOrder;
use Modules\Purchase\Models\PurchaseReceipt;
use Modules\Purchase\Models\PurchaseReceiptItem;
use Modules\Inventory\Models\StockMovement;
use Modules\Inventory\Models\ItemLabel;
use Modules\Inventory\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

state([
    'show' => false,
    'purchaseOrder' => null,
    'items' => [],
    'notes' => '',
    'receipt_date' => Carbon::now()->format('Y-m-d'),
    'warehouses_list' => [],
]);

on(['open-receipt-modal' => function ($orderId) {
    $this->purchaseOrder = PurchaseOrder::with(['items.item', 'vendor', 'items.queueFulfillments.purchaseQueue'])->findOrFail($orderId);
    
    $this->receipt_date = Carbon::now()->format('Y-m-d');
    $this->warehouses_list = Warehouse::all();
    
    // Tentukan gudang default jika hanya ada 1 gudang atau mode solo
    $singleWarehouseId = app(\App\Services\BusinessModeService::class)->getSingleWarehouseId();
    $defaultWarehouseId = $singleWarehouseId
        ? (string) $singleWarehouseId
        : (is_solo_mode() ? (string) (app(\App\Services\BusinessModeService::class)->getDefaultWarehouseId(true) ?? '') : '');

    // Siapkan daftar item yang belum diterima sepenuhnya
    $this->items = [];
    foreach ($this->purchaseOrder->items as $item) {
        $remaining = $item->quantity - $item->received_quantity;
        if ($remaining > 0) {
            $this->items[] = [
                'id' => $item->id,
                'item_id' => $item->item_id,
                'name' => ($item->item->alias ?? false) ? $item->item->alias . ' - ' . $item->item->name : $item->item->name,
                'code' => $item->item->code,
                'ordered' => $item->quantity,
                'received_past' => $item->received_quantity,
                'remaining' => $remaining,
                'requires_label' => $item->item->requires_label,
                'distributions' => [
                    ['warehouse_id' => $defaultWarehouseId, 'qty' => $defaultWarehouseId !== '' ? $remaining : '']
                ]
            ];
        }
    }
    
    $this->show = true;
}]);

$addDistribution = function ($index) {
    // Pola UX Kelas Dunia: 'Smart Reuse'
    // Cek apakah ada baris yang saat ini kosong/0
    foreach ($this->items[$index]['distributions'] as $distIndex => $dist) {
        if (empty($dist['warehouse_id']) || empty($dist['qty']) || (int)$dist['qty'] <= 0) {
            // Alih-alih membuat baris baru, arahkan fokus pengguna ke baris yang nganggur
            $this->js("
                let row = document.getElementById('dist-row-{$index}-{$distIndex}');
                if(row) {
                    row.classList.add('ring-2', 'ring-indigo-400', 'ring-offset-4', 'dark:ring-offset-zinc-900', 'rounded-lg', 'transition-all', 'duration-300');
                    setTimeout(() => {
                        row.classList.remove('ring-2', 'ring-indigo-400', 'ring-offset-4', 'dark:ring-offset-zinc-900', 'rounded-lg');
                    }, 1500);
                }
            ");
            return;
        }
    }

    $this->items[$index]['distributions'][] = ['warehouse_id' => '', 'qty' => ''];
};

$removeDistribution = function ($itemIndex, $distIndex) {
    unset($this->items[$itemIndex]['distributions'][$distIndex]);
    $this->items[$itemIndex]['distributions'] = array_values($this->items[$itemIndex]['distributions']);
};

$updated = function ($property, $value) {
    // Koreksi otomatis (auto-clamp) jika input qty melebihi batas sisa pesanan
    if (preg_match('/items\.(\d+)\.distributions\.(\d+)\.qty/', $property, $matches)) {
        $itemIndex = (int) $matches[1];
        $distIndex = (int) $matches[2];
        
        $item = $this->items[$itemIndex];
        $remaining = (int) $item['remaining'];
        
        // Hitung total dari baris distribusi lain selain yang sedang diedit
        $otherTotal = 0;
        foreach ($item['distributions'] as $i => $dist) {
            if ($i !== $distIndex) {
                $otherTotal += (int) ($dist['qty'] ?? 0);
            }
        }
        
        $maxAllowed = max(0, $remaining - $otherTotal);
        $inputValue = (int) ($value ?? 0);
        
        if ($inputValue > $maxAllowed) {
            // Batasi angka ke jumlah maksimal yang diperbolehkan
            $this->items[$itemIndex]['distributions'][$distIndex]['qty'] = $maxAllowed > 0 ? $maxAllowed : '';
        }
    }
};

$save = function () {
    // Pembersihan Otomatis (Auto-Cleanup): 
    // Buang baris distribusi yang tidak diisi (qty kosong/0 atau gudang tidak dipilih) 
    // agar tidak memicu error validasi yang membingungkan pengguna.
    // Pembersihan Otomatis (Auto-Cleanup) dikembalikan:
    // Hapus distribusi yang masih berupa draf kosong murni dari payload sebelum divalidasi
    // agar barang yang memang tidak ingin diterima saat ini tidak memicu error validasi server.
    foreach ($this->items as $index => $item) {
        $cleanDistributions = [];
        foreach ($item['distributions'] as $dist) {
            // Hanya simpan jika gudang dan qty keduanya valid terisi
            if (!empty($dist['warehouse_id']) && (int)($dist['qty'] ?? 0) > 0) {
                $cleanDistributions[] = $dist;
            }
        }
        $this->items[$index]['distributions'] = $cleanDistributions;
    }

    \Illuminate\Support\Facades\Log::info('Submitting 1 or more warehouses:', $this->items);

    try {
        $this->validate([
            'receipt_date' => 'required|date',
            'items.*.distributions.*.qty' => 'required|integer|min:1',
            'items.*.distributions.*.warehouse_id' => 'required|exists:warehouses,id',
        ]);
    } catch (\Illuminate\Validation\ValidationException $e) {
        \Illuminate\Support\Facades\Log::error('Validation Error: ' . json_encode($e->errors()));
        \Flux::toast(
            heading: 'Validasi Sistem',
            text: 'Data tidak valid: ' . json_encode($e->errors()),
            variant: 'danger'
        );
        return;
    }

    // Validasi Custom: Gudang tidak boleh duplikat, dan qty tidak boleh lebih dari sisa
    $totalReceiving = 0;
    foreach ($this->items as $index => $item) {
        $itemTotal = 0;
        $warehouseIds = [];
        
        foreach ($item['distributions'] as $dist) {
            if (in_array($dist['warehouse_id'], $warehouseIds)) {
                \Flux::toast(
                    heading: 'Validasi Gagal',
                    text: 'Gudang penyimpanan untuk barang ' . $item['name'] . ' tidak boleh ada yang sama.',
                    variant: 'danger'
                );
                return;
            }
            $warehouseIds[] = $dist['warehouse_id'];
            
            $itemTotal += (int) $dist['qty'];
        }
        
        if ($itemTotal > $item['remaining']) {
            \Flux::toast(
                heading: 'Validasi Gagal',
                text: 'Total kuantitas diterima untuk barang ' . $item['name'] . ' melebihi sisa pesanan (' . $item['remaining'] . ').',
                variant: 'danger'
            );
            return;
        }

        $totalReceiving += $itemTotal;
    }
    
    if ($totalReceiving <= 0) {
        \Flux::toast(
            heading: 'Error',
            text: 'Masukkan setidaknya satu kuantitas barang yang diterima.',
            variant: 'danger'
        );
        return;
    }

    DB::beginTransaction();
    try {
        // 1. Buat Header Receipt
        $receipt = PurchaseReceipt::create([
            'purchase_order_id' => $this->purchaseOrder->id,
            'receipt_number' => 'RCV-' . date('Ymd') . '-' . rand(1000, 9999),
            'receipt_date' => $this->receipt_date,
            'receiver_name' => auth()->user()->name ?? 'System',
            'notes' => $this->notes,
            'user_id' => auth()->id(),
        ]);

        $allFullyReceived = true;
        $generatedLabelsCount = 0;
        $generatedLabelIds = [];

        foreach ($this->items as $inputItem) {
            $totalReceivedForItem = collect($inputItem['distributions'])->sum('qty');
            
            if ($totalReceivedForItem > 0) {
                // Pastikan tidak menerima lebih dari sisa
                $receiveQty = min($totalReceivedForItem, $inputItem['remaining']);

                // 2. Buat Detail Receipt (satu row total untuk histori penerimaan)
                PurchaseReceiptItem::create([
                    'purchase_receipt_id' => $receipt->id,
                    'purchase_order_item_id' => $inputItem['id'],
                    'item_id' => $inputItem['item_id'],
                    'quantity' => $receiveQty,
                ]);

                // 3. Update PO Item received_quantity
                $poItem = \Modules\Purchase\Models\PurchaseOrderItem::find($inputItem['id']);
                $poItem->received_quantity += $receiveQty;
                $poItem->save();

                $itemModel = \Modules\Inventory\Models\Item::find($inputItem['item_id']);
                
                $remainingToDistribute = $receiveQty;

                foreach ($inputItem['distributions'] as $dist) {
                    $distQty = $dist['qty'];
                    if ($distQty <= 0) continue;
                    
                    // Batasi jika qty distribusi melebih sisa total (edge case keamanan)
                    if ($distQty > $remainingToDistribute) {
                        $distQty = $remainingToDistribute;
                    }
                    if ($distQty <= 0) break;
                    
                    $remainingToDistribute -= $distQty;

                    $targetWarehouseId = $dist['warehouse_id'];
                    $inventoryService = app(\App\Services\InventoryService::class);
                    $inventoryService->adjustStock(
                        $itemModel->id,
                        $targetWarehouseId,
                        $distQty,
                        'in', // Type
                        $receipt->receipt_number, // Ref
                        'Penerimaan dari PO: ' . $this->purchaseOrder->po_number // Notes
                    );

                    // 5. Generate Labels jika required
                    if ($inputItem['requires_label']) {
                        for ($i = 0; $i < $distQty; $i++) {
                            // Generate unique 6-char alphanumeric code
                            do {
                                $code = strtoupper(\Illuminate\Support\Str::random(6));
                            } while (\Modules\Inventory\Models\ItemLabel::where('label_code', $code)->exists());

                            $label = \Modules\Inventory\Models\ItemLabel::create([
                                'item_id' => $itemModel->id,
                                'label_code' => $code,
                                'status' => 'in_stock',
                                'warehouse_id' => $dist['warehouse_id'],
                                'notes' => 'Dari PO: ' . $this->purchaseOrder->po_number,
                            ]);
                            $generatedLabelIds[] = $label->id;
                            $generatedLabelsCount++;
                        }
                    }
                }
            }

            // Cek jika item ini masih ada sisa setelah diupdate
            if ($totalReceivedForItem < $inputItem['remaining']) {
                $allFullyReceived = false;
            }
        }

        // Cek item lain yang tidak ada di modal (sudah diterima penuh sebelumnya)
        // Jika ada item di PO yang total received_quantity < quantity, berarti belum sepenuhnya
        $totalPOItems = $this->purchaseOrder->items()->sum('quantity');
        $totalReceivedItems = $this->purchaseOrder->items()->sum('received_quantity');
        
        // 6. Sinkronisasi status tiket antrean per-Item
        // Jika sebuah PO Item sudah diterima 100%, pindahkan tiket antreannya ke kolom 'completed'
        foreach ($this->purchaseOrder->items as $poItemModel) {
            // Muat ulang data terbaru karena baru diupdate di atas
            $poItemModel->refresh();
            if ($poItemModel->received_quantity >= $poItemModel->quantity) {
                foreach ($poItemModel->queueFulfillments as $fulfillment) {
                    if ($fulfillment->purchaseQueue && in_array($fulfillment->purchaseQueue->status, ['approved', 'ordered'])) {
                        $fulfillment->purchaseQueue->status = 'completed';
                        $fulfillment->purchaseQueue->save();
                    }
                }
            }
        }

        // 7. Update Status PO secara keseluruhan
        if ($totalReceivedItems >= $totalPOItems) {
            $this->purchaseOrder->status = 'completed';
        } else {
            $this->purchaseOrder->status = 'partially_received';
        }
        $this->purchaseOrder->save();

        DB::commit();

        // 8. Auto-Sweeper for Production Orders (Trigger Pindah Kolom)
        // Scan semua WO yang masih Kekurangan Bahan untuk mengecek apakah stoknya sudah memenuhi sekarang
        $waitingOrders = \Modules\Production\Models\ProductionOrder::where('status', 'waiting_material')->get();
        $productionSweptCount = 0;
        
        foreach ($waitingOrders as $wOrder) {
            $hasDeficit = false;
            
            $recipeItems = collect();
            if (!empty($wOrder->custom_bom)) {
                $customItems = json_decode($wOrder->custom_bom, true) ?? [];
                foreach ($customItems as $c) {
                    $recipeItems->push((object)[
                        'item_id' => $c['item_id'],
                        'qty' => $c['qty'],
                    ]);
                }
            } else {
                $recipe = \Modules\Production\Models\ProductionRecipe::with('items')->where('item_id', $wOrder->item_id)->where('is_active', true)->first();
                if ($recipe) {
                    $recipeItems = collect($recipe->items);
                }
            }
            
            foreach ($recipeItems as $ri) {
                $needed = $ri->qty * $wOrder->requested_qty;
                $stock = \Illuminate\Support\Facades\DB::table('item_warehouse')->where('item_id', $ri->item_id)->sum('stock') ?? 0;
                
                $alreadyConsumed = abs(\Illuminate\Support\Facades\DB::table('stock_movements')
                    ->where('reference_number', $wOrder->order_number)
                    ->where('item_id', $ri->item_id)
                    ->where('type', 'out')
                    ->sum('quantity') ?? 0);
                    
                $remainingNeeded = max(0, $needed - $alreadyConsumed);
                
                if ($remainingNeeded > $stock) {
                    $hasDeficit = true;
                    break;
                }
            }
            
            if (!$hasDeficit && $recipeItems->isNotEmpty()) {
                $wOrder->status = 'material_fulfillment';
                $wOrder->notes = $wOrder->notes . "\n[Auto-Sweeper " . date('d/m H:i') . "]: Stok telah terpenuhi dari penerimaan barang.";
                $wOrder->save();
                $productionSweptCount++;
            }
        }

        $this->show = false;
        $this->dispatch('status-updated'); // Refresh Kanban
        \App\Events\KanbanUpdated::safeDispatch('purchase_order');
        
        if ($productionSweptCount > 0) {
            \App\Events\KanbanUpdated::safeDispatch('production_order');
        }
        
        // Buka modal cetak label otomatis jika ada label yang digenerate
        if (count($generatedLabelIds) > 0) {
            $this->dispatch('open-print-labels', labelIds: $generatedLabelIds);
        }
        
        $msg = "Penerimaan barang berhasil disimpan.";
        if ($generatedLabelsCount > 0) {
            $msg .= " $generatedLabelsCount Label Serial digenerate.";
        }
        if ($productionSweptCount > 0) {
            $msg .= " $productionSweptCount WO pindah ke Menunggu Penyerahan.";
        }
        
        \Flux::toast(
            heading: 'Berhasil',
            text: $msg,
            variant: 'success'
        );


    } catch (\Exception $e) {
        DB::rollBack();
        \Illuminate\Support\Facades\Log::error('Penerimaan Error: ' . $e->getMessage() . "\n" . $e->getTraceAsString());
        \Flux::toast(
            heading: 'Gagal',
            text: 'Terjadi kesalahan sistem: ' . $e->getMessage(),
            variant: 'danger'
        );
    }
};

?>

<div>
    <flux:modal wire:model="show" class="w-full md:w-[480px] space-y-3">
        @if($purchaseOrder)
        {{-- Header --}}
    <div class="pb-2 border-b border-zinc-200 dark:border-zinc-700 pr-6">
        <div class="flex items-center gap-2">
            <span class="text-sm font-bold text-zinc-800 dark:text-zinc-100">📦 Penerimaan Barang</span>
            <span class="font-mono text-xs font-bold text-blue-600 bg-blue-50 dark:bg-blue-900/30 px-1.5 py-0.5 rounded">{{ $purchaseOrder->po_number }}</span>
        </div>
        <div class="flex items-center justify-between mt-1">
            <div class="text-[11px] text-zinc-400">{{ $purchaseOrder->vendor?->name ?? '-' }}</div>
            <input wire:model="receipt_date" type="date" class="text-[11px] text-zinc-500 border border-zinc-200 dark:border-zinc-700 rounded px-1.5 py-0.5 bg-white dark:bg-zinc-800 focus:outline-none focus:ring-1 focus:ring-blue-400" />
        </div>
    </div>

    {{-- Items --}}
    <div class="space-y-2">
        @forelse($items as $index => $item)
            <div class="border border-zinc-200 dark:border-zinc-700 rounded-lg bg-white dark:bg-zinc-800/50 overflow-hidden">
                {{-- Item Header --}}
                <div class="flex justify-between items-center px-3 py-2 bg-zinc-50 dark:bg-zinc-800/80 border-b border-zinc-100 dark:border-zinc-700">
                    <div class="flex items-center gap-2 min-w-0">
                        <div class="min-w-0">
                            <div class="font-semibold text-xs text-zinc-900 dark:text-white leading-snug truncate">{{ $item['name'] }}</div>
                            <div class="font-mono text-[10px] text-zinc-400">{{ $item['code'] }}</div>
                        </div>
                        @if($item['requires_label'])
                            <flux:badge size="sm" color="indigo" class="shrink-0 !text-[9px] !px-1 !py-0">Label</flux:badge>
                        @endif
                    </div>
                    <div class="text-right shrink-0 ml-3">
                        <div class="text-[9px] text-zinc-400 uppercase tracking-wider">Sisa / Pesan</div>
                        <div class="font-black text-sm text-zinc-900 dark:text-white leading-none">
                            {{ $item['remaining'] }}<span class="text-xs font-normal text-zinc-400"> / {{ $item['ordered'] }}</span>
                        </div>
                        @if($item['received_past'] > 0)
                            <div class="text-[9px] text-emerald-500">Sdh: {{ $item['received_past'] }}</div>
                        @endif
                    </div>
                </div>

                {{-- Distribution --}}
                @php
                    $currentTotal = collect($item['distributions'])->sum(fn($d) => (int)($d['qty'] ?? 0));
                    $whIds = collect($item['distributions'])->pluck('warehouse_id')->filter()->toArray();
                    $hasDuplicates = count($whIds) !== count(array_unique($whIds));
                @endphp
                <div class="px-3 py-2 space-y-1.5">
                    <div class="flex justify-between items-center">
                        <span class="text-[10px] font-bold text-zinc-500 uppercase tracking-wider">Distribusi Gudang</span>
                        <div class="flex items-center gap-1">
                            @if($currentTotal > $item['remaining'])
                                <span class="text-[9px] text-red-500 font-semibold bg-red-50 dark:bg-red-500/10 px-1.5 py-0.5 rounded">Melebihi sisa! ({{ $currentTotal }}/{{ $item['remaining'] }})</span>
                            @endif
                            @if($hasDuplicates)
                                <span class="text-[9px] text-red-500 font-semibold bg-red-50 dark:bg-red-500/10 px-1.5 py-0.5 rounded">Gudang ganda!</span>
                            @endif
                        </div>
                    </div>

                    @foreach($item['distributions'] as $distIndex => $dist)
                        @php
                            $isRowEmpty = empty($dist['qty']);
                            $isQuotaFull = $currentTotal >= $item['remaining'];
                            $shouldDisable = $isQuotaFull && $isRowEmpty;
                        @endphp
                        <div id="dist-row-{{ $index }}-{{ $distIndex }}"
                             x-data="{ warehouseId: '{{ $dist['warehouse_id'] }}' }"
                             x-on:focusin="
                                 let dists = $wire.items[{{ $index }}].distributions;
                                 let cleaned = dists.filter((d, i) => {
                                     if (i === {{ $distIndex }}) return true;
                                     return d.warehouse_id && d.warehouse_id !== '' && parseInt(d.qty || 0) > 0;
                                 });
                                 if (cleaned.length !== dists.length) {
                                     $wire.items[{{ $index }}].distributions = cleaned;
                                 }
                             "
                             class="flex gap-2 items-start {{ $shouldDisable ? 'opacity-50 grayscale-[50%]' : '' }}">
                            <div class="flex-1">
                                <flux:select
                                    wire:model.live="items.{{ $index }}.distributions.{{ $distIndex }}.warehouse_id"
                                    x-model="warehouseId"
                                    @change="$nextTick(() => { setTimeout(() => { document.getElementById('qty-input-{{ $index }}-{{ $distIndex }}')?.focus(); }, 50) })"
                                    class="w-full text-xs h-8"
                                    :disabled="$shouldDisable"
                                >
                                    <option value="" disabled selected>Pilih Gudang...</option>
                                    @foreach($warehouses_list as $wh)
                                        <option value="{{ $wh->id }}" @disabled(in_array($wh->id, $whIds) && $wh->id != $dist['warehouse_id'])>
                                            {{ $wh->name }} {{ in_array($wh->id, $whIds) && $wh->id != $dist['warehouse_id'] ? '(Terpakai)' : '' }}
                                        </option>
                                    @endforeach
                                </flux:select>
                            </div>
                            <div class="w-28 shrink-0" x-show="warehouseId" style="display: none;" x-transition.opacity.duration.200ms>
                                <flux:input
                                    id="qty-input-{{ $index }}-{{ $distIndex }}"
                                    wire:model.live="items.{{ $index }}.distributions.{{ $distIndex }}.qty"
                                    type="number" inputmode="numeric" pattern="[0-9]*" min="0"
                                    max="{{ $item['remaining'] }}"
                                    x-on:input="
                                        let dists = $wire.items[{{ $index }}].distributions;
                                        let otherTotal = 0;
                                        for(let i=0; i<dists.length; i++) {
                                            if(i !== {{ $distIndex }}) otherTotal += Number(dists[i].qty || 0);
                                        }
                                        let maxVal = Math.max(0, {{ $item['remaining'] }} - otherTotal);
                                        if(Number($el.value) > maxVal) {
                                            $el.value = maxVal > 0 ? maxVal : '';
                                            $el.dispatchEvent(new Event('input'));
                                        }
                                    "
                                    class="w-28 text-center text-xs h-8"
                                    :disabled="$shouldDisable"
                                />
                            </div>
                            @if(count($item['distributions']) > 1)
                                <flux:button variant="danger" size="sm" icon="trash" wire:click="removeDistribution({{ $index }}, {{ $distIndex }})" class="!px-1.5 !h-8 shrink-0" />
                            @endif
                        </div>
                    @endforeach

                    @if($currentTotal < $item['remaining'] && count($item['distributions']) < count($warehouses_list))
                        <flux:button variant="subtle" size="sm" icon="plus" wire:click="addDistribution({{ $index }})" class="w-full text-[10px] h-7">
                            Tambah Gudang
                        </flux:button>
                    @endif
                </div>
            </div>
        @empty
            <div class="py-6 border-2 border-dashed border-zinc-200 dark:border-zinc-700 rounded-lg text-center text-xs text-zinc-500">
                Semua barang sudah diterima sepenuhnya.
            </div>
        @endforelse
    </div>

    {{-- Notes --}}
    <flux:textarea wire:model="notes" label="Catatan Penerimaan" placeholder="Tuliskan jika ada barang cacat atau kurang..." rows="2" class="text-xs" />

    @php
        $globalError = false;
        $globalTotal = 0;
        foreach($items as $item) {
            $ct = 0;
            $whIds = [];
            foreach ($item['distributions'] as $dist) {
                $qty = (int)($dist['qty'] ?? 0);
                $hasWh = !empty($dist['warehouse_id']);
                if (!$hasWh && $qty <= 0) continue;
                if ($hasWh && $qty <= 0) $globalError = true;
                if (!$hasWh && $qty > 0) $globalError = true;
                if ($hasWh && $qty > 0) { $whIds[] = $dist['warehouse_id']; $ct += $qty; }
            }
            $globalTotal += $ct;
            if ($ct > $item['remaining'] || count($whIds) !== count(array_unique($whIds))) $globalError = true;
        }
        $canSave = !$globalError && $globalTotal > 0;
    @endphp

    <div class="flex justify-end gap-2 pt-1">
        <flux:button size="sm" wire:click="$set('show', false)" variant="ghost">Batal</flux:button>
        <flux:button size="sm" icon="check" wire:click="save" wire:target="save" wire:loading.attr="disabled" variant="primary" :disabled="!$canSave">Proses</flux:button>
    </div>
    @endif
</flux:modal>


