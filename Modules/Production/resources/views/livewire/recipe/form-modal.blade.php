<?php
use App\Services\InventoryRequestRoutingService;
use Illuminate\Support\Facades\Storage;
use function Livewire\Volt\{state, on, computed};
use Modules\Inventory\Models\Item;
use Modules\Production\Models\ProductionRecipe;

state([
    'show' => false,
    'recipeId' => null,
    'item_id' => '',
    'product_name' => '',
    'materials' => [],
    'pickingMode' => null,
    'search_query' => '',
    'cloneRecipeId' => '',
    'lockTarget' => false,
]);

on([
    'open-recipe-modal' => function ($recipeId = null, $itemId = null, $lockTarget = null, $params = null) {
        $this->recipeId = null;
        $this->item_id = '';
        $this->product_name = '';
        $this->materials = [];
        $this->pickingMode = null;
        $this->search_query = '';
        $this->cloneRecipeId = '';
        $this->lockTarget = false;
        $this->resetValidation();

        if (is_array($recipeId)) {
            $params = $recipeId;
            $recipeId = $params['recipeId'] ?? null;
            $itemId = $params['itemId'] ?? null;
            $lockTarget = $params['lockTarget'] ?? null;
        } elseif (is_array($params)) {
            $recipeId = $recipeId ?? ($params['recipeId'] ?? null);
            $itemId = $itemId ?? ($params['itemId'] ?? null);
            $lockTarget = $lockTarget ?? ($params['lockTarget'] ?? null);
        }

        $currentPath = (string) (request()->header('x-current-path') ?: request()->header('Referer', ''));
        $this->lockTarget = (bool) $lockTarget || str_contains($currentPath, '/inventory/requests');

        if ($recipeId) {
            $recipe = ProductionRecipe::with(['items.item.unit', 'item'])->find($recipeId);
            if ($recipe) {
                $this->recipeId = $recipe->id;
                $this->item_id = $recipe->item_id;
                $this->product_name = ($recipe->item?->code ?? '-') . ' - ' . ($recipe->item?->name ?? '-');

                foreach ($recipe->items as $bom) {
                    $this->materials[] = [
                        'item_id' => $bom->item_id,
                        'code' => $bom->item?->code ?? '-',
                        'name' => $bom->item?->name ?? 'Item Terhapus',
                        'qty' => (int) $bom->qty,
                        'unit' => $bom->item?->unit?->name ?? 'pcs',
                        'image' => $bom->item?->image ?? null,
                    ];
                }
            }
        } elseif ($itemId) {
            $item = Item::find($itemId);
            if ($item) {
                $this->item_id = $item->id;
                $this->product_name = $item->code . ' - ' . ($item->alias ? $item->alias . ' - ' . $item->name : $item->name);
            }
        }

        $this->show = true;
        $this->dispatch('update-request-items', items: $this->materials);
    },
    'item-saved' => function () {
        // Refresh computed results after creating a new material item inline
    },
    'gallery-unselect-item' => function ($item_id = null) {
        if (! $this->show || ! $item_id) {
            return;
        }
        $this->materials = array_values(array_filter(
            $this->materials,
            fn ($mat) => (int) ($mat['item_id'] ?? 0) !== (int) $item_id
        ));
        $this->dispatch('update-request-items', items: $this->materials);
    },
]);

$productItem = computed(function () {
    if (! $this->item_id) {
        return null;
    }

    return Item::with(['unit', 'category', 'type', 'warehouses'])->find($this->item_id);
});

$bomSummary = computed(function () {
    return app(InventoryRequestRoutingService::class)->summarizeBomMetrics(
        $this->materials,
        $this->productItem,
        1
    );
});

$availableTemplates = computed(function () {
    return ProductionRecipe::with(['item'])
        ->withCount('items')
        ->where('is_active', true)
        ->whereHas('items')
        ->when($this->recipeId, fn ($q) => $q->where('id', '!=', $this->recipeId))
        ->latest('id')
        ->take(25)
        ->get();
});

$searchResults = computed(function () {
    if (strlen(trim((string) $this->search_query)) < 2) {
        return collect();
    }

    $term = '%' . trim((string) $this->search_query) . '%';

    return Item::with(['unit', 'category', 'warehouses'])
        ->where(function ($q) use ($term) {
            $q->where('name', 'like', $term)
                ->orWhere('code', 'like', $term)
                ->orWhere('alias', 'like', $term);
        })
        ->when($this->item_id, fn ($q) => $q->where('id', '!=', $this->item_id))
        ->take(6)
        ->get();
});

$removeMaterial = function ($index) {
    unset($this->materials[$index]);
    $this->materials = array_values($this->materials);
    $this->dispatch('update-request-items', items: $this->materials);
};

$incrementQty = function ($index) {
    if (! isset($this->materials[$index])) {
        return;
    }
    $this->materials[$index]['qty'] = max(1, (int) ($this->materials[$index]['qty'] ?? 1)) + 1;
    $this->dispatch('update-request-items', items: $this->materials);
};

$decrementQty = function ($index) {
    if (! isset($this->materials[$index])) {
        return;
    }
    $this->materials[$index]['qty'] = max(1, (int) ($this->materials[$index]['qty'] ?? 1) - 1);
    $this->dispatch('update-request-items', items: $this->materials);
};

$addMaterialToRecipe = function ($itemId, $itemCode, $itemName, $unit = 'pcs', $image = null) {
    if ($this->item_id && (int) $itemId === (int) $this->item_id) {
        \Flux::toast('Produk jadi tidak dapat dijadikan bahan baku dirinya sendiri.', variant: 'warning');
        $this->search_query = '';

        return;
    }

    foreach ($this->materials as $mat) {
        if ((int) $mat['item_id'] === (int) $itemId) {
            \Flux::toast('Bahan sudah ada di resep.', variant: 'warning');
            $this->search_query = '';

            return;
        }
    }

    $this->materials[] = [
        'item_id' => (int) $itemId,
        'code' => $itemCode,
        'name' => $itemName,
        'qty' => 1,
        'unit' => $unit,
        'image' => $image,
    ];

    $this->search_query = '';
    $this->dispatch('update-request-items', items: $this->materials);
};

$applyTemplateRecipe = function () {
    if (! $this->cloneRecipeId) {
        return;
    }

    $template = ProductionRecipe::with(['items.item.unit'])->find($this->cloneRecipeId);
    if (! $template) {
        return;
    }

    $existingIds = collect($this->materials)->pluck('item_id')->map(fn ($id) => (int) $id)->all();
    $addedCount = 0;

    foreach ($template->items as $bom) {
        if ($this->item_id && (int) $bom->item_id === (int) $this->item_id) {
            continue;
        }
        if (in_array((int) $bom->item_id, $existingIds, true)) {
            continue;
        }

        $this->materials[] = [
            'item_id' => (int) $bom->item_id,
            'code' => $bom->item?->code ?? '-',
            'name' => $bom->item?->name ?? 'Item',
            'qty' => max(1, (int) $bom->qty),
            'unit' => $bom->item?->unit?->name ?? 'pcs',
            'image' => $bom->item?->image ?? null,
        ];
        $existingIds[] = (int) $bom->item_id;
        $addedCount++;
    }

    $this->cloneRecipeId = '';
    $this->dispatch('update-request-items', items: $this->materials);
    if ($addedCount > 0) {
        \Flux::toast("{$addedCount} bahan baku disalin dari resep referensi.", variant: 'success');
    } else {
        \Flux::toast('Semua bahan dari resep tersebut sudah ada atau sama dengan produk target.', variant: 'warning');
    }
};

$save = function () {
    abort_unless(
        auth()->user()->can('production.order.update')
        || auth()->user()->can('production.recipe.create')
        || auth()->user()->can('production.recipe.update')
        || auth()->user()->can('inventory.request.update'),
        403
    );

    $this->validate([
        'item_id' => 'required',
        'materials' => 'required|array|min:1',
        'materials.*.item_id' => [
            'required',
            function ($attribute, $value, $fail) {
                if ($this->item_id && (int) $value === (int) $this->item_id) {
                    $fail('Bahan baku tidak boleh sama dengan produk jadi.');
                }
            },
        ],
        'materials.*.qty' => 'required|integer|min:1',
    ], [
        'item_id.required' => 'Pilih produk jadi terlebih dahulu.',
        'materials.required' => 'Minimal harus ada 1 bahan baku.',
        'materials.*.item_id.required' => 'Bahan baku tidak boleh kosong.',
        'materials.*.qty.min' => 'Kuantitas minimal 1.',
        'materials.*.qty.integer' => 'Kuantitas harus bilangan bulat.',
    ]);

    if (! $this->recipeId) {
        $exists = ProductionRecipe::where('item_id', $this->item_id)->exists();
        if ($exists) {
            $this->addError('item_id', 'Resep untuk produk ini sudah ada.');

            return;
        }
    }

    $recipe = ProductionRecipe::updateOrCreate(
        ['id' => $this->recipeId],
        [
            'item_id' => $this->item_id,
            'is_active' => true,
        ]
    );

    $recipe->items()->delete();
    foreach ($this->materials as $mat) {
        $recipe->items()->create([
            'item_id' => $mat['item_id'],
            'qty' => (int) $mat['qty'],
        ]);
    }

    \Flux::toast('Resep berhasil disimpan!', variant: 'success');
    $this->dispatch('recipe-saved');
    $this->dispatch('update-request-items', items: []);
    $this->show = false;
};

$closeModal = function () {
    $this->dispatch('update-request-items', items: []);
    $this->show = false;
};

$handleItemSelected = function ($itemData) {
    if ($this->pickingMode === 'product') {
        $this->item_id = $itemData['item_id'];
        $this->product_name = $itemData['code'] . ' - ' . $itemData['name'];
        $this->dispatch('update-request-items', items: [['item_id' => (int) $this->item_id, 'qty' => 1]]);
    } elseif ($this->pickingMode === 'material') {
        $this->addMaterialToRecipe($itemData['item_id'], $itemData['code'], $itemData['name'], $itemData['unit'] ?? 'pcs', $itemData['image'] ?? null);
    }
};
?>

<div x-data="{ isRecipeOpen: @entangle('show') }"
     x-init="$watch('isRecipeOpen', val => { if (!val) $dispatch('update-request-items', { items: [] }); })"
     @item-selected.window="if(isRecipeOpen) { $wire.handleItemSelected($event.detail.item); setTimeout(() => { $flux.modal('gallery-modal').close() }, 50); }">
    <flux:modal wire:model="show" class="w-full md:w-[60rem] md:max-w-4xl">
        @php
            $product = $this->productItem;
            $summary = $this->bomSummary;
            $enriched = $summary['items'] ?? [];
            $totalComponents = (int) ($summary['total_components'] ?? 0);
            $totalCostUnit = (float) ($summary['total_cost_unit'] ?? 0);
            $sellingPrice = (float) ($summary['selling_price'] ?? 0);
            $estimatedMargin = (float) ($summary['estimated_margin'] ?? 0);
            $costRatioPct = (float) ($summary['cost_ratio_pct'] ?? 0);
            $maxBuildable = (int) ($summary['max_buildable_units'] ?? 0);
            $bottleneckName = $summary['bottleneck_name'] ?? null;
        @endphp

        <div class="p-4 sm:p-6 space-y-5">
            {{-- Header --}}
            <div class="flex items-start justify-between gap-3 pb-4 border-b border-zinc-200 dark:border-zinc-700">
                <div class="flex items-start gap-3">
                    <div class="shrink-0 w-10 h-10 rounded-xl bg-purple-100 dark:bg-purple-900/40 text-purple-600 dark:text-purple-400 border border-purple-200 dark:border-purple-800 flex items-center justify-center">
                        <flux:icon.beaker class="w-5 h-5" />
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <flux:heading size="lg">{{ $recipeId ? 'Edit Resep Produksi (BOM)' : 'Buat Resep Produksi Baru (BOM)' }}</flux:heading>
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-purple-50 dark:bg-purple-950/50 text-purple-700 dark:text-purple-300 border border-purple-200 dark:border-purple-800">
                                1 Unit Hasil Rakitan
                            </span>
                        </div>
                        <flux:subheading class="mt-0.5 text-xs sm:text-sm">
                            Visualisasi komposisi bahan baku, ketersediaan stok ATP, dan estimasi HPP bahan per 1 unit produk jadi.
                        </flux:subheading>
                    </div>
                </div>
            </div>

            {{-- Visual Assembly Pipeline Strip --}}
            <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50/80 dark:bg-zinc-900/50 p-3">
                <div class="flex flex-col sm:flex-row items-center justify-between gap-2.5 text-xs">
                    <div class="flex items-center gap-2 w-full sm:w-auto justify-center sm:justify-start px-3 py-2 rounded-lg bg-white dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700">
                        <flux:icon.squares-2x2 class="w-4 h-4 text-purple-600 dark:text-purple-400 shrink-0" />
                        <div>
                            <div class="font-bold text-zinc-900 dark:text-zinc-100">{{ $totalComponents }} Komponen Bahan</div>
                            <div class="text-[10px] text-zinc-500">
                                Total HPP Bahan: Rp {{ number_format($totalCostUnit, 0, ',', '.') }}
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center gap-1.5 text-zinc-400 shrink-0">
                        <span class="hidden sm:inline-block w-6 h-px bg-zinc-300 dark:bg-zinc-600"></span>
                        <span class="px-2 py-0.5 rounded-full bg-purple-100 dark:bg-purple-900/40 text-purple-700 dark:text-purple-300 text-[10px] font-bold">
                            Dirakit Menjadi
                        </span>
                        <flux:icon.arrow-right class="w-4 h-4 text-purple-500 hidden sm:block" />
                    </div>

                    <div class="flex items-center gap-2.5 w-full sm:w-auto justify-center sm:justify-end px-3 py-2 rounded-lg bg-white dark:bg-zinc-800 border {{ $product ? 'border-emerald-300 dark:border-emerald-800' : 'border-dashed border-zinc-300 dark:border-zinc-700' }}">
                        @if($product && $product->image)
                            <img src="{{ Storage::url($product->image) }}" class="w-7 h-7 rounded object-cover border border-zinc-200 dark:border-zinc-700 shrink-0" />
                        @else
                            <div class="w-7 h-7 rounded bg-emerald-50 dark:bg-emerald-950/40 text-emerald-600 flex items-center justify-center shrink-0">
                                <flux:icon.cube class="w-4 h-4" />
                            </div>
                        @endif
                        <div class="min-w-0">
                            <div class="font-bold text-zinc-900 dark:text-zinc-100 leading-snug">
                                @if($product)
                                    {{ $product->alias ? "{$product->alias} - {$product->name}" : $product->name }}
                                @else
                                    Belum pilih produk jadi
                                @endif
                            </div>
                            <div class="text-[10px] text-zinc-500">
                                1 {{ $product?->unit?->name ?? 'Unit' }}
                                @if($totalComponents > 0)
                                    &bull;
                                    <span class="{{ $maxBuildable > 0 ? 'text-emerald-600 dark:text-emerald-400 font-semibold' : 'text-amber-600 dark:text-amber-400 font-semibold' }}">
                                        {{ $maxBuildable > 0 ? "Siap rakit {$maxBuildable} unit" : 'Bahan perlu pengadaan' }}
                                    </span>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- 2-Column Visual Workspace --}}
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                {{-- Kolom Kiri: Kartu Produk Jadi + Metrik Kalkulasi --}}
                <div class="lg:col-span-5 space-y-3.5">
                    <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50/70 dark:bg-zinc-800/40 p-3.5 space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-bold text-zinc-500 uppercase tracking-wider">Produk Jadi (Target)</span>
                            @if(! $lockTarget)
                                <flux:button size="xs" variant="primary" x-data="{ loading: false }" x-on:click="loading = true; $wire.set('pickingMode', 'product'); $dispatch('update-request-items', { items: $wire.item_id ? [{ item_id: $wire.item_id, qty: 1 }] : [] }); Livewire.dispatch('open-gallery', { context: 'production_product' }); setTimeout(() => { $flux.modal('gallery-modal').show(); loading = false; }, 300)" x-bind:disabled="loading || {{ $recipeId !== null ? 'true' : 'false' }}">
                                    <div class="flex items-center gap-1.5">
                                        <flux:icon.squares-plus class="w-3.5 h-3.5" x-show="!loading" />
                                        <svg x-show="loading" class="animate-spin w-3.5 h-3.5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                        <span>{{ $product ? 'Ganti' : 'Pilih dari Galeri' }}</span>
                                    </div>
                                </flux:button>
                            @endif
                        </div>

                        @if($product)
                            <div class="bg-white dark:bg-zinc-900/70 rounded-xl overflow-hidden border border-zinc-200 dark:border-zinc-700 shadow-xs">
                                @if($product->image)
                                    <button type="button"
                                            @click.stop="$dispatch('open-lightbox', { url: '{{ Storage::url($product->image) }}' })"
                                            class="relative block w-full h-44 sm:h-48 bg-zinc-100 dark:bg-zinc-800 overflow-hidden group cursor-zoom-in border-b border-zinc-200 dark:border-zinc-700"
                                            title="Klik untuk memperbesar foto produk">
                                        <img src="{{ Storage::url($product->image) }}" class="w-full h-full object-cover transition-transform duration-300 group-hover:scale-105" />
                                        <span class="absolute bottom-2 right-2 px-2 py-1 rounded-md bg-black/60 text-white text-[10px] font-semibold backdrop-blur-xs flex items-center gap-1 opacity-90 group-hover:opacity-100">
                                            <flux:icon.magnifying-glass-plus class="w-3.5 h-3.5" /> Perbesar
                                        </span>
                                    </button>
                                @else
                                    <div class="w-full h-36 bg-zinc-50 dark:bg-zinc-800 border-b border-zinc-200 dark:border-zinc-700 flex flex-col items-center justify-center text-zinc-400">
                                        <flux:icon.photo class="w-10 h-10 mb-1 opacity-50" />
                                        <span class="text-[11px]">Belum ada foto produk</span>
                                    </div>
                                @endif

                                <div class="p-3 space-y-1.5">
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <span class="font-mono text-[10px] font-bold px-1.5 py-0.5 rounded bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-300 border border-zinc-200 dark:border-zinc-700">
                                            {{ $product->code }}
                                        </span>
                                        @if($product->category)
                                            <span class="text-[10px] font-medium px-1.5 py-0.5 rounded bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800">
                                                {{ $product->category->name }}
                                            </span>
                                        @endif
                                    </div>
                                    <div class="font-bold text-sm text-zinc-900 dark:text-zinc-100 leading-snug break-words">
                                        @if($product->alias)
                                            {{ $product->alias }}
                                            <span class="block text-xs font-normal text-zinc-500">{{ $product->name }}</span>
                                        @else
                                            {{ $product->name }}
                                        @endif
                                    </div>
                                    <div class="flex items-center gap-2 flex-wrap text-[11px] text-zinc-500 dark:text-zinc-400 pt-0.5">
                                        <span>Satuan: <strong class="text-zinc-700 dark:text-zinc-200">{{ $product->unit?->name ?? 'pcs' }}</strong></span>
                                        <span>&bull;</span>
                                        <span>Stok Jadi: <strong class="text-zinc-700 dark:text-zinc-200">{{ number_format((float) $product->warehouses->sum('pivot.stock'), 0, ',', '.') }}</strong></span>
                                    </div>
                                </div>
                            </div>
                        @else
                            <div class="p-4 rounded-xl border-2 border-dashed border-zinc-300 dark:border-zinc-700 text-center text-xs text-zinc-500">
                                Pilih produk jadi yang akan dibuatkan resep rakitannya lewat tombol <strong>Pilih dari Galeri</strong>.
                            </div>
                        @endif

                        @error('item_id')
                            <div class="text-xs text-red-500 font-medium">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- Live BOM Metrics: HPP Bahan vs Harga Jual + Kapasitas Rakit --}}
                    <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900/60 p-3.5 space-y-3">
                        <div class="text-[11px] font-bold text-zinc-500 uppercase tracking-wider">Kalkulasi Biaya & Stok</div>

                        <div class="grid grid-cols-2 gap-2.5 text-xs">
                            <div class="p-2.5 rounded-lg bg-zinc-50 dark:bg-zinc-800/70 border border-zinc-200 dark:border-zinc-700">
                                <div class="text-[10px] text-zinc-500 font-medium">Estimasi HPP Bahan</div>
                                <div class="font-black text-sm text-zinc-900 dark:text-zinc-100 mt-0.5">
                                    Rp {{ number_format($totalCostUnit, 0, ',', '.') }}
                                </div>
                            </div>
                            <div class="p-2.5 rounded-lg bg-zinc-50 dark:bg-zinc-800/70 border border-zinc-200 dark:border-zinc-700">
                                <div class="text-[10px] text-zinc-500 font-medium">Harga Jual Produk</div>
                                <div class="font-black text-sm text-emerald-700 dark:text-emerald-400 mt-0.5">
                                    {{ $sellingPrice > 0 ? 'Rp ' . number_format($sellingPrice, 0, ',', '.') : 'Belum diset' }}
                                </div>
                            </div>
                        </div>

                        @if($sellingPrice > 0 && $totalComponents > 0)
                            <div class="space-y-1">
                                <div class="flex justify-between text-[11px]">
                                    <span class="text-zinc-500">Rasio Biaya Bahan</span>
                                    <span class="font-bold {{ $estimatedMargin >= 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-600 dark:text-red-400' }}">
                                        {{ $costRatioPct }}% (Margin Kotor: Rp {{ number_format($estimatedMargin, 0, ',', '.') }})
                                    </span>
                                </div>
                                <div class="w-full h-2 rounded-full bg-zinc-100 dark:bg-zinc-800 overflow-hidden">
                                    <div class="h-full rounded-full transition-all duration-300 {{ $estimatedMargin >= 0 ? 'bg-emerald-500' : 'bg-red-500' }}" style="width: {{ min(100, $costRatioPct) }}%"></div>
                                </div>
                            </div>
                        @endif

                        @if($totalComponents > 0)
                            <div class="p-2.5 rounded-lg border text-xs flex items-start gap-2 {{ $maxBuildable > 0 ? 'bg-emerald-50/70 dark:bg-emerald-950/20 border-emerald-200 dark:border-emerald-800/60 text-emerald-800 dark:text-emerald-300' : 'bg-amber-50/70 dark:bg-amber-950/20 border-amber-200 dark:border-amber-800/60 text-amber-800 dark:text-amber-300' }}">
                                <flux:icon.cube-transparent class="w-4 h-4 shrink-0 mt-0.5" />
                                <div>
                                    @if($maxBuildable > 0)
                                        <span class="font-bold">Siap Rakit {{ $maxBuildable }} {{ $product?->unit?->name ?? 'Unit' }}</span> dari stok ATP bahan baku saat ini
                                        @if($bottleneckName)
                                            <span class="block text-[10px] opacity-80">Pembatas stok terendah: {{ $bottleneckName }}</span>
                                        @endif
                                    @else
                                        <span class="font-bold">Stok bahan belum mencukupi 1 unit rakitan</span>
                                        @if($bottleneckName)
                                            <span class="block text-[10px] opacity-85">Bahan kosong/kurang: {{ $bottleneckName }}</span>
                                        @endif
                                    @endif
                                </div>
                            </div>
                        @endif
                    </div>
                </div>

                {{-- Kolom Kanan: Builder Komposisi Bahan Baku --}}
                <div class="lg:col-span-7 flex flex-col gap-3">
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <flux:heading size="md">Komposisi Bahan Baku ({{ $totalComponents }})</flux:heading>

                        @if($this->availableTemplates->isNotEmpty())
                            <div class="flex items-center gap-1.5">
                                <select wire:model="cloneRecipeId" wire:change="applyTemplateRecipe" class="text-xs rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 text-zinc-700 dark:text-zinc-200 px-2.5 py-1.5 max-w-[14rem]">
                                    <option value="">Salin dari resep lain...</option>
                                    @foreach($this->availableTemplates as $tpl)
                                        <option value="{{ $tpl->id }}">
                                            {{ $tpl->item?->alias ?: ($tpl->item?->name ?? '-') }} ({{ $tpl->items_count }} bahan)
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                    </div>

                    {{-- Search Bar + Galeri + Tambah Bahan Baru --}}
                    <div class="flex items-center gap-2">
                        <div class="relative flex-1" x-data="{ focused: false }" @click.outside="focused = false">
                            <flux:input
                                wire:model.live.debounce.300ms="search_query"
                                @focus="focused = true"
                                icon="magnifying-glass"
                                placeholder="Cari nama, alias, atau kode bahan baku..." />

                            <div x-show="focused && $wire.search_query.length >= 2"
                                 x-cloak
                                 class="absolute z-50 w-full mt-1 bg-white dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 rounded-xl shadow-xl overflow-hidden">
                                @if(count($this->searchResults) > 0)
                                    <ul class="divide-y divide-zinc-100 dark:divide-zinc-700 max-h-64 overflow-y-auto custom-scrollbar">
                                        @foreach($this->searchResults as $res)
                                            @php
                                                $resPhysical = (float) $res->warehouses->sum('pivot.stock');
                                                $resAtp = (float) $res->getATP();
                                            @endphp
                                            <li wire:click="addMaterialToRecipe({{ $res->id }}, {{ json_encode($res->code ?? '-') }}, {{ json_encode($res->name) }}, {{ json_encode($res->unit->name ?? 'pcs') }}, {{ json_encode($res->image) }})"
                                                class="px-3.5 py-2.5 hover:bg-zinc-50 dark:hover:bg-zinc-700/70 cursor-pointer flex items-center justify-between gap-3 transition-colors">
                                                <div class="flex items-center gap-2.5 min-w-0">
                                                    @if($res->image)
                                                        <img src="{{ Storage::url($res->image) }}" class="w-9 h-9 rounded-lg bg-zinc-100 object-cover shrink-0">
                                                    @else
                                                        <div class="w-9 h-9 rounded-lg bg-zinc-100 dark:bg-zinc-700 flex items-center justify-center text-zinc-400 shrink-0">
                                                            <flux:icon.cube class="w-4 h-4" />
                                                        </div>
                                                    @endif
                                                    <div class="min-w-0">
                                                        <div class="flex items-center gap-1.5 flex-wrap">
                                                            <span class="px-1 py-0.5 text-[9px] font-mono font-bold bg-zinc-200 dark:bg-zinc-700 text-zinc-700 dark:text-zinc-300 rounded">
                                                                {{ $res->code }}
                                                            </span>
                                                            @if($res->category)
                                                                <span class="text-[9px] text-zinc-500">{{ $res->category->name }}</span>
                                                            @endif
                                                        </div>
                                                        <div class="font-semibold text-xs text-zinc-900 dark:text-zinc-100 truncate">
                                                            {{ $res->alias ? "{$res->alias} - {$res->name}" : $res->name }}
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="text-right shrink-0 text-[10px]">
                                                    <div class="font-semibold {{ $resAtp > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-500' }}">
                                                        ATP: {{ number_format($resAtp, 0, ',', '.') }} {{ $res->unit->name ?? 'pcs' }}
                                                    </div>
                                                    <div class="text-zinc-400">
                                                        Fisik: {{ number_format($resPhysical, 0, ',', '.') }} &bull; Rp {{ number_format((float) ($res->purchase_price ?? 0), 0, ',', '.') }}
                                                    </div>
                                                </div>
                                            </li>
                                        @endforeach
                                    </ul>
                                @else
                                    <div class="px-4 py-3 text-xs text-zinc-500 text-center">Bahan tidak ditemukan.</div>
                                @endif
                            </div>
                        </div>

                        <flux:button variant="primary" class="shrink-0" x-data="{ loading: false }" x-on:click="loading = true; $wire.set('pickingMode', 'material'); $dispatch('update-request-items', { items: $wire.materials || [] }); Livewire.dispatch('open-gallery', { context: 'production_material' }); setTimeout(() => { $flux.modal('gallery-modal').show(); loading = false; }, 300)" x-bind:disabled="loading">
                            <div class="flex items-center gap-1.5">
                                <flux:icon.squares-2x2 class="w-4 h-4" x-show="!loading" />
                                <svg x-show="loading" class="animate-spin w-4 h-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                <span class="hidden sm:inline">Galeri</span>
                            </div>
                        </flux:button>

                        @can('inventory.item.create')
                            <flux:button variant="outline" icon="plus" class="shrink-0" x-on:click="$dispatch('open-item-modal')" title="Buat Item Bahan Baru">
                                <span class="hidden md:inline">Baru</span>
                            </flux:button>
                        @endcan
                    </div>

                    @if(empty($materials))
                        <div class="p-8 bg-zinc-50 dark:bg-zinc-800/40 rounded-xl text-center text-sm text-zinc-500 border-2 border-dashed border-zinc-200 dark:border-zinc-700">
                            <flux:icon.beaker class="w-9 h-9 mx-auto mb-2 opacity-30" />
                            <div class="font-medium text-zinc-700 dark:text-zinc-300">Belum ada komponen bahan baku</div>
                            <div class="text-xs text-zinc-400 mt-1">Cari bahan di atas, pilih dari Galeri, atau salin komposisi dari resep serupa.</div>
                        </div>
                    @else
                        <div class="border border-zinc-200 dark:border-zinc-700 rounded-xl bg-zinc-50 dark:bg-zinc-900/50 p-2.5 max-h-[45vh] overflow-y-auto custom-scrollbar space-y-2">
                            @foreach($materials as $index => $mat)
                                @php
                                    $meta = $enriched[$index] ?? [];
                                    $physical = (float) ($meta['physical'] ?? 0);
                                    $atp = (float) ($meta['atp'] ?? 0);
                                    $unitCost = (float) ($meta['unit_cost'] ?? 0);
                                    $lineCost = (float) ($meta['line_cost_unit'] ?? 0);
                                    $status = $meta['status'] ?? 'empty';
                                    $matImage = $meta['image'] ?? ($mat['image'] ?? null);
                                    $unitLabel = $meta['unit_name'] ?? ($mat['unit'] ?? 'pcs');
                                @endphp
                                <div wire:key="recipe-mat-{{ $mat['item_id'] }}-{{ $index }}" class="bg-white dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 rounded-xl p-3 space-y-2.5 shadow-sm hover:border-purple-400/50 transition-colors">
                                    {{-- Baris Atas: Foto + Judul Lengkap + Hapus --}}
                                    <div class="flex items-start gap-3">
                                        @if(!empty($matImage))
                                            <button type="button"
                                                    @click.stop="$dispatch('open-lightbox', { url: '{{ Storage::url($matImage) }}' })"
                                                    class="shrink-0 w-12 h-12 rounded-lg overflow-hidden border border-zinc-200 dark:border-zinc-700 bg-zinc-100 hover:opacity-85 transition cursor-zoom-in">
                                                <img src="{{ Storage::url($matImage) }}" class="w-full h-full object-cover" />
                                            </button>
                                        @else
                                            <div class="w-12 h-12 rounded-lg bg-zinc-100 dark:bg-zinc-700/60 flex items-center justify-center text-zinc-400 shrink-0">
                                                <flux:icon.cube class="w-5 h-5" />
                                            </div>
                                        @endif

                                        <div class="min-w-0 flex-1 space-y-1">
                                            <div class="flex items-start justify-between gap-2">
                                                <div class="flex items-center gap-1.5 flex-wrap pt-0.5">
                                                    <span class="px-1.5 py-0.5 text-[10px] font-mono font-bold bg-zinc-100 dark:bg-zinc-700 text-zinc-700 dark:text-zinc-300 rounded border border-zinc-200 dark:border-zinc-600 leading-none">
                                                        {{ $mat['code'] }}
                                                    </span>
                                                    @if(!empty($meta['category_name']))
                                                        <span class="text-[10px] font-medium text-zinc-500">{{ $meta['category_name'] }}</span>
                                                    @endif
                                                    @if(!empty($meta['requires_label']))
                                                        <span class="px-1.5 py-0.5 text-[9px] font-semibold rounded bg-indigo-50 text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800 leading-none">
                                                            Wajib Scan ID
                                                        </span>
                                                    @endif
                                                </div>

                                                <flux:button variant="subtle" size="sm" icon="trash" class="text-red-500 hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-900/30 w-7 h-7 p-0 shrink-0 -mt-0.5" wire:click="removeMaterial({{ $index }})" title="Hapus Bahan" />
                                            </div>

                                            <div class="font-bold text-zinc-900 dark:text-zinc-100 text-xs sm:text-sm leading-snug break-words">
                                                {{ !empty($meta['alias']) ? "{$meta['alias']} - {$mat['name']}" : $mat['name'] }}
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Baris Bawah: Stok/ATP & Harga di Kiri, Stepper Jumlah & Subtotal di Kanan --}}
                                    <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-zinc-100 dark:border-zinc-700/70">
                                        <div class="flex items-center gap-2 flex-wrap text-[11px]">
                                            <span class="px-2 py-0.5 rounded-md border {{ $status === 'sufficient' ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800' : ($status === 'low' ? 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800' : 'bg-red-50 text-red-700 border-red-200 dark:bg-red-950/40 dark:text-red-300 dark:border-red-800') }}">
                                                Stok: <strong>{{ number_format($physical, 0, ',', '.') }}</strong> &bull; ATP: <strong>{{ number_format($atp, 0, ',', '.') }}</strong> {{ $unitLabel }}
                                            </span>
                                            @if($unitCost > 0)
                                                <span class="text-zinc-500 dark:text-zinc-400">
                                                    @ Rp {{ number_format($unitCost, 0, ',', '.') }}/{{ $unitLabel }}
                                                </span>
                                            @endif
                                        </div>

                                        <div class="flex items-center gap-2.5 ml-auto">
                                            <div class="inline-flex items-center rounded-lg border border-zinc-300 dark:border-zinc-600 bg-white dark:bg-zinc-900 overflow-hidden shadow-xs">
                                                <button type="button"
                                                        wire:click="decrementQty({{ $index }})"
                                                        class="w-8 h-8 bg-zinc-50 dark:bg-zinc-800 hover:bg-zinc-100 dark:hover:bg-zinc-700 text-zinc-700 dark:text-zinc-200 font-bold text-sm flex items-center justify-center transition-colors">
                                                    &minus;
                                                </button>
                                                <input type="number"
                                                       inputmode="numeric"
                                                       pattern="[0-9]*"
                                                       wire:model.live.debounce.250ms="materials.{{ $index }}.qty"
                                                       step="1"
                                                       min="1"
                                                       aria-label="Jumlah {{ $mat['name'] }}"
                                                       class="w-12 h-8 text-center text-sm font-bold bg-transparent border-x border-zinc-200 dark:border-zinc-700 text-zinc-900 dark:text-zinc-100 focus:outline-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none" />
                                                <button type="button"
                                                        wire:click="incrementQty({{ $index }})"
                                                        class="w-8 h-8 bg-zinc-50 dark:bg-zinc-800 hover:bg-zinc-100 dark:hover:bg-zinc-700 text-zinc-700 dark:text-zinc-200 font-bold text-sm flex items-center justify-center transition-colors">
                                                    +
                                                </button>
                                            </div>
                                            <span class="text-xs text-zinc-500 font-medium">{{ $unitLabel }}</span>
                                            @if($unitCost > 0)
                                                <span class="text-xs font-bold text-zinc-800 dark:text-zinc-100 whitespace-nowrap pl-1 border-l border-zinc-200 dark:border-zinc-700">
                                                    Rp {{ number_format($lineCost, 0, ',', '.') }}
                                                </span>
                                            @endif
                                        </div>
                                    </div>
                                    @error('materials.'.$index.'.qty')
                                        <span class="text-[10px] text-red-500 block">{{ $message }}</span>
                                    @enderror
                                </div>
                            @endforeach
                        </div>
                    @endif

                    @error('materials')
                        <div class="text-xs text-red-500 font-medium">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-4 border-t border-zinc-200 dark:border-zinc-700">
                <flux:button variant="ghost" wire:click="closeModal">Batal</flux:button>
                <flux:button icon="check" variant="primary" wire:click="save" wire:target="save" wire:loading.attr="disabled">
                    Simpan Resep
                </flux:button>
            </div>
        </div>
    </flux:modal>
</div>
