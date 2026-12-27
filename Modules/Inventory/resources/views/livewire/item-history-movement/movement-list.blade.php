<?php

use function Livewire\Volt\{state, layout, title, with, usesPagination, on};
use Modules\Inventory\Models\StockMovement;
use Modules\Inventory\Models\Warehouse;

usesPagination(theme: 'tailwind');

layout('layouts.app');
title('Riwayat Mutasi');

state([
    'search' => '',
    'type' => '',
    'warehouse_id' => '',
    'date_start' => '',
    'date_end' => '',
    'perPage' => 5,
]);

$loadMore = function () {
    $this->perPage += 5;
};

with(fn () => [
    'movements' => StockMovement::with(['item', 'warehouse', 'user'])
        ->when($this->search, function ($query) {
            $query->whereHas('item', function ($q) {
                $q->where('name', 'like', '%' . $this->search . '%')
                  ->orWhere('code', 'like', '%' . $this->search . '%');
            })->orWhere('reference_number', 'like', '%' . $this->search . '%');
        })
        ->when($this->type, function ($query) {
            $query->where('type', $this->type);
        })
        ->when($this->warehouse_id, function ($query) {
            $query->where('warehouse_id', $this->warehouse_id);
        })
        ->when($this->date_start, function ($query) {
            $query->whereDate('date', '>=', $this->date_start);
        })
        ->when($this->date_end, function ($query) {
            $query->whereDate('date', '<=', $this->date_end);
        })
        ->latest()
        ->paginate($this->perPage),
    'warehouses' => Warehouse::all(),
]);

$resetFilters = function () {
    $this->reset(['search', 'type', 'warehouse_id', 'date_start', 'date_end']);
    $this->resetPage();
};

on([
    'echo:inventory,InventoryUpdated' => function ($event) {
        $this->resetPage(); // Kembali ke halaman pertama untuk melihat mutasi terbaru
        \Flux\Flux::toast('Terdapat pembaruan data mutasi.', variant: 'info');
    }
]);

?>

@php
    $hasMovementFilter = !empty($warehouse_id) || !empty($type) || !empty($date_start) || !empty($date_end);
@endphp

<div>
    <x-table.header searchModel="search" searchPlaceholder="Cari barang atau no referensi...">
        <flux:dropdown position="bottom" align="end" class="shrink-0">
            <button type="button"
                    title="Filter Riwayat Mutasi"
                    aria-label="Filter Riwayat Mutasi"
                    class="relative inline-flex items-center justify-center w-8 h-8 rounded-lg border transition-colors {{ $hasMovementFilter ? 'border-sky-300 dark:border-sky-700 bg-sky-50 dark:bg-sky-950/40 text-sky-600 dark:text-sky-400' : 'border-zinc-200/80 dark:border-zinc-700/80 bg-zinc-50/80 dark:bg-zinc-800/80 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-700/80 hover:text-zinc-900 dark:hover:text-white' }}">
                <flux:icon.funnel class="w-4 h-4 shrink-0" />
                @if($hasMovementFilter)
                    <span class="absolute -top-1 -right-1 w-2.5 h-2.5 rounded-full bg-sky-500 border-2 border-white dark:border-zinc-900"></span>
                @endif
            </button>

            <flux:menu class="!p-0 !border-0 !bg-transparent !shadow-none !w-[max-content] !min-w-0">
                <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 shadow-2xl rounded-2xl w-[88vw] sm:w-[340px] p-4 space-y-3">
                    <div class="flex items-center justify-between border-b border-zinc-100 dark:border-zinc-800 pb-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-zinc-500">Filter Mutasi</span>
                        @if($hasMovementFilter || !empty($search))
                            <button type="button" wire:click="resetFilters" class="text-[11px] font-semibold text-rose-600 hover:text-rose-700 dark:text-rose-400 flex items-center gap-1">
                                <flux:icon.arrow-path class="w-3 h-3" />
                                Reset
                            </button>
                        @endif
                    </div>

                    <div class="space-y-2.5">
                        <flux:select wire:model.live="warehouse_id" label="Gudang" placeholder="Semua Gudang">
                            <flux:select.option value="">Semua Gudang</flux:select.option>
                            @foreach($warehouses as $warehouse)
                                <flux:select.option value="{{ $warehouse->id }}">{{ $warehouse->name }}</flux:select.option>
                            @endforeach
                        </flux:select>

                        <flux:select wire:model.live="type" label="Tipe Mutasi" placeholder="Semua Tipe">
                            <flux:select.option value="">Semua Tipe</flux:select.option>
                            <flux:select.option value="in">Masuk (In)</flux:select.option>
                            <flux:select.option value="out">Keluar (Out)</flux:select.option>
                            <flux:select.option value="transfer_in">Transfer Masuk</flux:select.option>
                            <flux:select.option value="transfer_out">Transfer Keluar</flux:select.option>
                            <flux:select.option value="adjustment_plus">Penyesuaian (+)</flux:select.option>
                            <flux:select.option value="adjustment_minus">Penyesuaian (-)</flux:select.option>
                        </flux:select>

                        <div class="grid grid-cols-2 gap-2">
                            <flux:input type="date" wire:model.live="date_start" label="Dari Tanggal" />
                            <flux:input type="date" wire:model.live="date_end" label="Sampai Tanggal" />
                        </div>
                    </div>
                </div>
            </flux:menu>
        </flux:dropdown>
    </x-table.header>

    <div class="bg-white border dark:bg-zinc-900 border-zinc-200 dark:border-zinc-700 rounded-xl overflow-hidden pl-3">
        <div class="overflow-x-auto">
            <x-table.wrapper>
    <flux:table class="table-mobile-cards">
                <flux:table.columns>
                    <flux:table.column>{{ __('Waktu') }}</flux:table.column>
                    <flux:table.column>{{ __('No. Ref') }}</flux:table.column>
                    <flux:table.column>{{ __('Barang') }}</flux:table.column>
                    <flux:table.column>{{ __('Gudang') }}</flux:table.column>
                    <flux:table.column>{{ __('Tipe') }}</flux:table.column>
                    <flux:table.column class="text-right">{{ __('Qty') }}</flux:table.column>
                    <flux:table.column class="text-center">{{ __('Stok Akhir') }}</flux:table.column>
                    <flux:table.column>{{ __('Petugas') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($movements as $move)
                        <flux:table.row :key="$move->id">
                            <flux:table.cell>
                                <div class="whitespace-nowrap">{{ \Carbon\Carbon::parse($move->created_at)->format('d M Y') }}</div>
                                <div class="text-xs text-zinc-500">{{ \Carbon\Carbon::parse($move->created_at)->format('H:i') }}</div>
                            </flux:table.cell>
                            <flux:table.cell class="font-medium whitespace-nowrap">{{ $move->reference_number }}</flux:table.cell>
                            <flux:table.cell>
                                <div class="font-medium text-zinc-900 dark:text-white">{{ $move->item->name ?? '-' }}</div>
                                <div class="text-xs text-zinc-500">{{ $move->item->code ?? '-' }}</div>
                            </flux:table.cell>
                            <flux:table.cell>{{ $move->warehouse->name ?? '-' }}</flux:table.cell>
                            <flux:table.cell>
                                @php
                                    $typeColors = [
                                        'in' => 'success',
                                        'out' => 'danger',
                                        'transfer_in' => 'info',
                                        'transfer_out' => 'warning',
                                        'adjustment_plus' => 'success',
                                        'adjustment_minus' => 'danger',
                                    ];
                                    $typeLabels = [
                                        'in' => 'Masuk',
                                        'out' => 'Keluar',
                                        'transfer_in' => 'Trf In',
                                        'transfer_out' => 'Trf Out',
                                        'adjustment_plus' => 'Adj (+)',
                                        'adjustment_minus' => 'Adj (-)',
                                    ];
                                    $color = $typeColors[$move->type] ?? 'zinc';
                                    $label = $typeLabels[$move->type] ?? ucfirst($move->type);
                                @endphp
                                <flux:badge :color="$color" size="sm">{{ $label }}</flux:badge>
                            </flux:table.cell>
                            <flux:table.cell class="text-right font-medium">
                                @if(str_contains($move->type, 'in') || str_contains($move->type, 'plus'))
                                    <span class="text-emerald-600 dark:text-emerald-400">+{{ $move->quantity }}</span>
                                @else
                                    <span class="text-red-600 dark:text-red-400">-{{ abs($move->quantity) }}</span>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell class="text-center font-semibold">{{ $move->stock_after }}</flux:table.cell>
                            <flux:table.cell>
                                <div class="truncate max-w-[120px]" title="{{ $move->user->name ?? '-' }}">
                                    {{ $move->user->name ?? '-' }}
                                </div>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="8" class="text-center text-zinc-500 py-8">
                                {{ __('Belum ada riwayat mutasi stok.') }}
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
</x-table.wrapper>
        </div>
    </div>
    <x-load-more :paginator="$movements" item-name="mutasi" />
</div>
