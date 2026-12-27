@props([
    'mode', 
])

@php
    $viewMode = $mode
@endphp

{{-- Toggle View (Mobile: Single Button Toggle) --}}
<div class="md:hidden">
    @if ($viewMode === 'grid')
        <flux:button wire:click="setViewMode('table')" icon="table-cells" class="px-2" title="Tampilan Tabel" />
    @else
        <flux:button wire:click="setViewMode('grid')" icon="squares-2x2" class="px-2" title="Tampilan Grid" />
    @endif
</div>
<div class="hidden md:flex bg-zinc-100 dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 p-0.5 rounded-lg h-8 items-center">
    <button type="button" wire:click="setViewMode('table')" wire:loading.attr="disabled" class="h-full px-2 rounded-md flex items-center justify-center transition-colors {{ $viewMode === 'table' ? 'bg-white dark:bg-zinc-700 shadow-xs text-zinc-900 dark:text-zinc-100' : 'text-zinc-500 hover:text-zinc-700 dark:hover:text-zinc-300' }}" title="Tampilan Tabel">
        <flux:icon.table-cells wire:loading.remove wire:target="setViewMode('table')" class="w-3.5 h-3.5" />
        <flux:icon.arrow-path wire:loading wire:target="setViewMode('table')" class="w-3.5 h-3.5 animate-spin" />
    </button>
    <button type="button" wire:click="setViewMode('grid')" wire:loading.attr="disabled" class="h-full px-2 rounded-md flex items-center justify-center transition-colors {{ $viewMode === 'grid' ? 'bg-white dark:bg-zinc-700 shadow-xs text-zinc-900 dark:text-zinc-100' : 'text-zinc-500 hover:text-zinc-700 dark:hover:text-zinc-300' }}" title="Tampilan Grid">
        <flux:icon.squares-2x2 wire:loading.remove wire:target="setViewMode('grid')" class="w-3.5 h-3.5" />
        <flux:icon.arrow-path wire:loading wire:target="setViewMode('grid')" class="w-3.5 h-3.5 animate-spin" />
    </button>
</div>