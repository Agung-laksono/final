@props([
    'name' => 'default',
    'fallbackIcon' => 'document-text',
    'iconType' => 'flux',
    'imagePath' => null,
    'variant' => 'tile', // 'solid' (Level 1 root icons) | 'tile' (Level 2 elevated squircle + duotone colored SVG)
    'tone' => 'slate',   // 'indigo' | 'pink' | 'amber' | 'sky' | 'purple' | 'emerald' | 'blue' | 'teal' | 'slate' | 'rose'
    'sizeClass' => 'w-14 h-14 sm:w-16 sm:h-16 rounded-[18px] sm:rounded-[20px]',
    'iconSizeClass' => 'w-7 h-7 sm:w-8 sm:h-8',
])

@php
    $solidPalettes = [
        'dashboard' => 'from-indigo-500 to-indigo-600 text-white shadow-indigo-500/20',
        'workspaces' => 'from-rose-500 to-pink-600 text-white shadow-rose-500/20',
        'folder.inventory' => 'from-amber-500 to-orange-500 text-white shadow-amber-500/20',
        'folder.purchase' => 'from-sky-500 to-blue-600 text-white shadow-sky-500/20',
        'folder.production' => 'from-violet-500 to-purple-600 text-white shadow-violet-500/20',
        'folder.sales' => 'from-emerald-500 to-teal-600 text-white shadow-emerald-500/20',
        'folder.finance' => 'from-blue-600 to-indigo-600 text-white shadow-blue-600/20',
        'chat.index' => 'from-emerald-500 to-green-600 text-white shadow-emerald-500/20',
        'folder.system' => 'from-slate-600 to-slate-700 text-white shadow-slate-500/20',
    ];

    $tileTones = [
        'amber' => 'text-amber-600 dark:text-amber-400',
        'sky' => 'text-sky-600 dark:text-sky-400',
        'purple' => 'text-violet-600 dark:text-violet-400',
        'emerald' => 'text-emerald-600 dark:text-emerald-400',
        'blue' => 'text-blue-600 dark:text-blue-400',
        'indigo' => 'text-indigo-600 dark:text-indigo-400',
        'pink' => 'text-pink-600 dark:text-pink-400',
        'teal' => 'text-teal-600 dark:text-teal-400',
        'rose' => 'text-rose-600 dark:text-rose-400',
        'slate' => 'text-slate-600 dark:text-slate-300',
    ];

    $isCustomImage = $iconType === 'image' && !empty($imagePath);
    $isSolid = $variant === 'solid' && !$isCustomImage;
    $solidClass = $solidPalettes[$name] ?? 'from-slate-600 to-slate-700 text-white shadow-slate-500/20';
    $toneClass = $tileTones[$tone] ?? $tileTones['slate'];
@endphp

<div {{ $attributes->class([
    $sizeClass,
    'relative overflow-hidden flex items-center justify-center transition-all duration-200',
    $isSolid
        ? 'bg-gradient-to-br shadow-md ring-1 ring-inset ring-white/25 group-data-[active=true]/tile:scale-105 group-data-[active=true]/tile:shadow-lg ' . $solidClass
        : 'bg-white dark:bg-zinc-800/95 border border-zinc-200/80 dark:border-zinc-700/80 shadow-[0_2px_8px_rgba(15,23,42,0.06),inset_0_1px_0_rgba(255,255,255,0.9)] dark:shadow-[0_2px_10px_rgba(0,0,0,0.28),inset_0_1px_0_rgba(255,255,255,0.06)] ' . $toneClass . ($isCustomImage ? '' : ' group-data-[active=true]/tile:!bg-accent group-data-[active=true]/tile:!text-[var(--color-accent-foreground)] group-data-[active=true]/tile:!border-accent group-data-[active=true]/tile:shadow-lg group-data-[active=true]/tile:shadow-accent/35 group-data-[active=true]/tile:scale-105'),
]) }}>
    @if($isCustomImage)
        <img src="{{ \Illuminate\Support\Facades\Storage::url($imagePath) }}" alt="{{ $name }}" class="relative z-10 w-8 h-8 sm:w-9 sm:h-9 object-contain" />
    @else
        @switch($name)
            {{-- Dashboard --}}
            @case('dashboard')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <path d="M12 3.4L3.5 10.2V19.5A1.5 1.5 0 0 0 5 21h14a1.5 1.5 0 0 0 1.5-1.5v-9.3L12 3.4Z" fill="currentColor" fill-opacity="0.24"/>
                    <path d="M3.5 10.2L12 3.4l8.5 6.8" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    <path d="M5 10.5V19.5A1.5 1.5 0 0 0 6.5 21h11a1.5 1.5 0 0 0 1.5-1.5v-9" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                    <rect x="9.75" y="13.5" width="4.5" height="7.5" rx="1.1" fill="currentColor"/>
                </svg>
                @break

            {{-- Workspaces --}}
            @case('workspaces')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <rect x="3.5" y="4.5" width="4.8" height="15" rx="1.5" fill="currentColor"/>
                    <rect x="9.6" y="4.5" width="4.8" height="10.5" rx="1.5" fill="currentColor" fill-opacity="0.45"/>
                    <rect x="15.7" y="4.5" width="4.8" height="13.2" rx="1.5" fill="currentColor"/>
                </svg>
                @break

            {{-- Folder: Inventory --}}
            @case('folder.inventory')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <path d="M12 3L19.5 7.2v9.6L12 21l-7.5-4.2V7.2L12 3Z" fill="currentColor" fill-opacity="0.26"/>
                    <path d="M12 3L19.5 7.2 12 11.4 4.5 7.2 12 3Z" fill="currentColor" fill-opacity="0.65"/>
                    <path d="M12 11.4V21l7.5-4.2V7.2L12 11.4Z" fill="currentColor" fill-opacity="0.42"/>
                    <path d="M12 3L19.5 7.2v9.6L12 21l-7.5-4.2V7.2L12 3Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/>
                    <path d="M4.5 7.2L12 11.4l7.5-4.2M12 11.4V21" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                @break

            {{-- Folder: Purchase --}}
            @case('folder.purchase')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <path d="M6.8 8h13.5l-1.4 6.2a1.3 1.3 0 0 1-1.27 1.02H8.6a1.3 1.3 0 0 1-1.27-1.03L6.8 8Z" fill="currentColor" fill-opacity="0.28"/>
                    <path d="M3.5 5h2.2l2 9.4a1.4 1.4 0 0 0 1.37 1.1h8.43a1.4 1.4 0 0 0 1.36-1.06L20.3 8H6.5" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>
                    <circle cx="9.6" cy="19" r="1.6" fill="currentColor"/>
                    <circle cx="17.2" cy="19" r="1.6" fill="currentColor"/>
                </svg>
                @break

            {{-- Folder: Production --}}
            @case('folder.production')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <path d="M10.7 3.5h2.6l.5 2a6.4 6.4 0 0 1 1.6.66l1.7-1.05 1.84 1.84-1.05 1.7c.27.5.5 1.04.66 1.6l2 .5v2.6l-2 .5a6.4 6.4 0 0 1-.66 1.6l1.05 1.7-1.84 1.84-1.7-1.05a6.4 6.4 0 0 1-1.6.66l-.5 2h-2.6l-.5-2a6.4 6.4 0 0 1-1.6-.66l-1.7 1.05-1.84-1.84 1.05-1.7a6.4 6.4 0 0 1-.66-1.6l-2-.5v-2.6l2-.5c.16-.56.39-1.1.66-1.6L5.06 6.95 6.9 5.11l1.7 1.05c.5-.27 1.04-.5 1.6-.66l.5-2Z" fill="currentColor" fill-opacity="0.28" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/>
                    <circle cx="12" cy="12" r="3" fill="currentColor"/>
                </svg>
                @break

            {{-- Folder: Sales --}}
            @case('folder.sales')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <path d="M5.5 4.8A1.3 1.3 0 0 1 6.8 3.5h10.4a1.3 1.3 0 0 1 1.3 1.3V20l-2.1-1.35L14.2 20 12 18.65 9.8 20l-2.2-1.35L5.5 20V4.8Z" fill="currentColor" fill-opacity="0.24" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round"/>
                    <path d="M8.5 8.2h7M8.5 11.7h7M8.5 15.2h4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                </svg>
                @break

            {{-- Folder: Finance --}}
            @case('folder.finance')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <rect x="3.5" y="6" width="17" height="12.5" rx="2.4" fill="currentColor" fill-opacity="0.22" stroke="currentColor" stroke-width="1.8"/>
                    <path d="M3.5 9.5h17" stroke="currentColor" stroke-width="1.8"/>
                    <rect x="14.2" y="12.2" width="6.3" height="3.8" rx="1.2" fill="currentColor"/>
                </svg>
                @break

            {{-- Chat WhatsApp --}}
            @case('chat.index')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <path d="M12 3.5a8.4 8.4 0 0 0-7.27 12.6L3.7 20.3l4.38-.95A8.4 8.4 0 1 0 12 3.5Z" fill="currentColor" fill-opacity="0.24" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round"/>
                    <path d="M9.6 8.9c.2-.45.45-.46.7-.46h.38c.18 0 .4.04.55.38l.65 1.5c.08.2.06.38-.04.55l-.4.55c-.1.14-.14.27-.04.45.5.88 1.22 1.6 2.1 2.1.18.1.31.06.45-.04l.55-.4c.17-.1.35-.12.55-.04l1.5.65c.34.15.38.37.38.55v.38c0 .25-.01.5-.46.7-.54.24-1.5.35-2.75-.14-1.38-.54-3.01-1.9-4.01-3.6-.99-1.7-.8-2.81-.56-3.35Z" fill="currentColor"/>
                </svg>
                @break

            {{-- Inventory: Warehouses --}}
            @case('inventory.warehouses')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <path d="M3.5 9.8L12 4.3l8.5 5.5V19.5a1 1 0 0 1-1 1h-15a1 1 0 0 1-1-1V9.8Z" fill="currentColor" fill-opacity="0.16" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round"/>
                    <rect x="7.8" y="13" width="8.4" height="7.5" rx="0.8" fill="currentColor" fill-opacity="0.28" stroke="currentColor" stroke-width="1.6"/>
                    <path d="M8 15.8h8M8 18.2h8" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
                </svg>
                @break

            {{-- Inventory: Items --}}
            @case('inventory.items')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <rect x="4" y="5" width="16" height="14" rx="2.3" fill="currentColor" fill-opacity="0.16" stroke="currentColor" stroke-width="1.75"/>
                    <path d="M4 9.5h16" stroke="currentColor" stroke-width="1.75"/>
                    <rect x="9.8" y="5" width="4.4" height="6.8" rx="0.8" fill="currentColor" fill-opacity="0.35" stroke="currentColor" stroke-width="1.5"/>
                    <path d="M7.2 15.2h4.2" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"/>
                </svg>
                @break

            {{-- Inventory: Dashboard --}}
            @case('inventory')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <path d="M11 4a8 8 0 1 0 9 9h-9V4Z" fill="currentColor" fill-opacity="0.2" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round"/>
                    <path d="M13.5 3.5v7h7a7 7 0 0 0-7-7Z" fill="currentColor"/>
                </svg>
                @break

            {{-- Inventory: Dispatch --}}
            @case('inventory.dispatch')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <rect x="11.5" y="4.5" width="8.5" height="15" rx="2" fill="currentColor" fill-opacity="0.18" stroke="currentColor" stroke-width="1.75"/>
                    <path d="M4 12h10m0 0-3-3m3 3-3 3" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    <path d="M16 9v6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                </svg>
                @break

            {{-- Inventory: Production Receipts QC --}}
            @case('inventory.production-receipts')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <path d="M12 3.5l7 3v5.2c0 4.5-3 8.2-7 9.4-4-1.2-7-4.9-7-9.4V6.5l7-3Z" fill="currentColor" fill-opacity="0.18" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round"/>
                    <path d="M9 12.2l2.1 2.1 4-4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                @break

            {{-- Inventory: Requests --}}
            @case('inventory.requests')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <path d="M4.5 13h4l1.5 2.3h4l1.5-2.3h4V18a1.8 1.8 0 0 1-1.8 1.8H6.3A1.8 1.8 0 0 1 4.5 18v-5Z" fill="currentColor" fill-opacity="0.22" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round"/>
                    <path d="M12 4.5v6.5m0 0-2.6-2.6M12 11l2.6-2.6" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                @break

            {{-- Inventory: Transfers --}}
            @case('inventory.transfers')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <rect x="4" y="4.5" width="7" height="6" rx="1.4" fill="currentColor" fill-opacity="0.22" stroke="currentColor" stroke-width="1.6"/>
                    <rect x="13" y="13.5" width="7" height="6" rx="1.4" fill="currentColor" fill-opacity="0.22" stroke="currentColor" stroke-width="1.6"/>
                    <path d="M13.5 7.5h5.5m0 0-2-2m2 2-2 2M10.5 16.5H5m0 0 2-2m-2 2 2 2" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                @break

            {{-- Inventory: Fulfillments --}}
            @case('inventory.fulfillments')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <rect x="5" y="4.5" width="14" height="16" rx="2" fill="currentColor" fill-opacity="0.16" stroke="currentColor" stroke-width="1.75"/>
                    <rect x="9" y="3" width="6" height="2.8" rx="1" fill="currentColor"/>
                    <path d="M8.8 12.2l2 2 4.4-4.4M8.8 17h6.4" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                @break

            {{-- Inventory: Sales Deliveries --}}
            @case('inventory.sales-deliveries')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <path d="M3 7.5A1.5 1.5 0 0 1 4.5 6h10v10.5H3V7.5Z" fill="currentColor" fill-opacity="0.2" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round"/>
                    <path d="M14.5 9.5h3.6a1.4 1.4 0 0 1 1.22.71l1.43 2.54v3.75h-6.25v-7Z" fill="currentColor" fill-opacity="0.12" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round"/>
                    <circle cx="7.2" cy="17.5" r="2" fill="white" class="dark:fill-zinc-900" stroke="currentColor" stroke-width="1.75"/>
                    <circle cx="17.3" cy="17.5" r="2" fill="white" class="dark:fill-zinc-900" stroke="currentColor" stroke-width="1.75"/>
                </svg>
                @break

            {{-- Inventory: Movements --}}
            @case('inventory.movements')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <circle cx="12" cy="12" r="8" fill="currentColor" fill-opacity="0.16" stroke="currentColor" stroke-width="1.75"/>
                    <path d="M12 8v4.2l3 1.8" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                @break

            {{-- Inventory: Stock Opname --}}
            @case('inventory.stock-opname')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <rect x="4" y="4.5" width="16" height="15" rx="2.4" fill="currentColor" fill-opacity="0.16" stroke="currentColor" stroke-width="1.75"/>
                    <path d="M7.5 9.5h9M7.5 14.5h9" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                    <circle cx="10" cy="9.5" r="1.8" fill="currentColor"/>
                    <circle cx="14" cy="14.5" r="1.8" fill="currentColor"/>
                </svg>
                @break

            {{-- Purchase: Vendors --}}
            @case('purchase.vendors.index')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <rect x="4.5" y="4.5" width="9" height="15" rx="1.6" fill="currentColor" fill-opacity="0.22" stroke="currentColor" stroke-width="1.75"/>
                    <path d="M13.5 9.5h6v10h-6" fill="currentColor" fill-opacity="0.12" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round"/>
                    <path d="M7.5 8.5h3M7.5 11.5h3M7.5 14.5h3M16 13h1.5M16 16h1.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>
                </svg>
                @break

            {{-- Purchase & Sales: Create New --}}
            @case('purchase.orders.create')
            @case('sales.orders.create')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <rect x="4.5" y="4" width="12.5" height="16" rx="2" fill="currentColor" fill-opacity="0.18" stroke="currentColor" stroke-width="1.75"/>
                    <path d="M8 8.5h5.5M8 12h4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
                    <circle cx="16.8" cy="16.8" r="4" fill="currentColor"/>
                    <path d="M16.8 15v3.6M15 16.8h3.6" stroke="white" stroke-width="1.8" stroke-linecap="round"/>
                </svg>
                @break

            {{-- Purchase & Sales: Orders Kanban/List --}}
            @case('purchase.orders.kanban')
            @case('sales.orders.index')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <rect x="5" y="4.5" width="14" height="16" rx="2" fill="currentColor" fill-opacity="0.18" stroke="currentColor" stroke-width="1.75"/>
                    <rect x="9" y="3" width="6" height="2.8" rx="1" fill="currentColor"/>
                    <path d="M8.2 10.2h7.6M8.2 13.7h7.6M8.2 17.2h4.8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                </svg>
                @break

            {{-- Purchase: Queues --}}
            @case('purchase.queues.kanban')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <rect x="4.5" y="5" width="15" height="3.8" rx="1.2" fill="currentColor"/>
                    <rect x="4.5" y="10.2" width="15" height="3.8" rx="1.2" fill="currentColor" fill-opacity="0.55"/>
                    <rect x="4.5" y="15.4" width="10.5" height="3.8" rx="1.2" fill="currentColor" fill-opacity="0.3"/>
                </svg>
                @break

            {{-- Purchase: Dashboard --}}
            @case('purchase.index')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <path d="M6.8 8h13.5l-1.4 6.2a1.3 1.3 0 0 1-1.27 1.02H8.6a1.3 1.3 0 0 1-1.27-1.03L6.8 8Z" fill="currentColor" fill-opacity="0.18"/>
                    <path d="M3.5 5h2.2l2 9.4a1.4 1.4 0 0 0 1.37 1.1h8.43a1.4 1.4 0 0 0 1.36-1.06L20.3 8H6.5" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round"/>
                    <circle cx="9.6" cy="19" r="1.6" fill="currentColor"/>
                    <circle cx="17.2" cy="19" r="1.6" fill="currentColor"/>
                </svg>
                @break

            {{-- Purchase & Sales: Returns --}}
            @case('purchase.returns.index')
            @case('sales.returns.index')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <rect x="4.5" y="5" width="15" height="14" rx="2.4" fill="currentColor" fill-opacity="0.16" stroke="currentColor" stroke-width="1.75"/>
                    <path d="M9.8 9.2L7 12l2.8 2.8" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>
                    <path d="M7.5 12h6.2a3 3 0 1 1 0 6H11" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/>
                </svg>
                @break

            {{-- Production: Recipes --}}
            @case('production.recipes')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <path d="M9.5 4h5v4.5l4.2 7.5A2 2 0 0 1 17 19H7a2 2 0 0 1-1.7-3L9.5 8.5V4Z" fill="currentColor" fill-opacity="0.16" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round"/>
                    <path d="M7.2 14.5h9.6l1.1 2A1 1 0 0 1 17 18H7a1 1 0 0 1-.9-1.5l1.1-2Z" fill="currentColor" fill-opacity="0.45"/>
                    <path d="M8.5 4h7" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                </svg>
                @break

            {{-- Production: Orders --}}
            @case('production.orders')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <circle cx="9.5" cy="14.2" r="4.6" fill="currentColor" fill-opacity="0.22" stroke="currentColor" stroke-width="1.75"/>
                    <circle cx="9.5" cy="14.2" r="1.7" fill="currentColor"/>
                    <circle cx="16.5" cy="8.2" r="3.3" fill="currentColor" fill-opacity="0.32" stroke="currentColor" stroke-width="1.75"/>
                    <circle cx="16.5" cy="8.2" r="1.2" fill="currentColor"/>
                </svg>
                @break

            {{-- Sales: Customers --}}
            @case('sales.customers.index')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <circle cx="9.5" cy="8.5" r="3.2" fill="currentColor" fill-opacity="0.25" stroke="currentColor" stroke-width="1.75"/>
                    <path d="M4 18.8a5.5 5.5 0 0 1 11 0" fill="currentColor" fill-opacity="0.22" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"/>
                    <circle cx="16.8" cy="9.5" r="2.2" stroke="currentColor" stroke-width="1.6"/>
                    <path d="M16 18.8h4.5a4 4 0 0 0-4.2-4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>
                </svg>
                @break

            {{-- Sales: Quotations --}}
            @case('sales.quotations.index')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <path d="M6.5 4h8l4.5 4.5V19a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 5 19V5.5A1.5 1.5 0 0 1 6.5 4Z" fill="currentColor" fill-opacity="0.16" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round"/>
                    <circle cx="9.6" cy="12" r="1.1" fill="currentColor"/>
                    <circle cx="14.4" cy="16.6" r="1.1" fill="currentColor"/>
                    <path d="M14.4 12l-4.8 4.6" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"/>
                </svg>
                @break

            {{-- Finance: Inbox / Validasi --}}
            @case('finance.inbox')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <path d="M12 3.5l7 3v5.2c0 4.5-3 8.2-7 9.4-4-1.2-7-4.9-7-9.4V6.5l7-3Z" fill="currentColor" fill-opacity="0.2" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round"/>
                    <path d="M9 12.2l2.1 2.1 4-4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                @break

            {{-- Finance: Payables --}}
            @case('finance.payables')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <rect x="3.5" y="5.5" width="17" height="13" rx="2.4" fill="currentColor" fill-opacity="0.16" stroke="currentColor" stroke-width="1.75"/>
                    <path d="M3.5 9.5h17" stroke="currentColor" stroke-width="2"/>
                    <path d="M13.5 14.8h4m0 0-1.6-1.6m1.6 1.6-1.6 1.6" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                @break

            {{-- Finance: Receivables --}}
            @case('finance.receivables')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <circle cx="12" cy="12" r="8" fill="currentColor" fill-opacity="0.18" stroke="currentColor" stroke-width="1.75"/>
                    <path d="M12 7v10M14.6 9.5c0-1-1.1-1.7-2.6-1.7s-2.6.7-2.6 1.7 1 1.5 2.6 1.8 2.6.8 2.6 1.8-1.1 1.8-2.6 1.8-2.6-.7-2.6-1.7" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"/>
                </svg>
                @break

            {{-- Finance: Other Receivables --}}
            @case('finance.other-receivables')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <rect x="4" y="4.5" width="16" height="15" rx="2.4" fill="currentColor" fill-opacity="0.16" stroke="currentColor" stroke-width="1.75"/>
                    <circle cx="9.5" cy="10.2" r="2" fill="currentColor" fill-opacity="0.45" stroke="currentColor" stroke-width="1.5"/>
                    <path d="M6.8 15.8a3.2 3.2 0 0 1 5.4 0M14 9.5h3.5M14 13h3.5" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"/>
                </svg>
                @break

            {{-- Finance: Transfers --}}
            @case('finance.transfers')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <rect x="3.5" y="5" width="17" height="14" rx="2.4" fill="currentColor" fill-opacity="0.16" stroke="currentColor" stroke-width="1.75"/>
                    <path d="M7.5 10h9m0 0-2.2-2.2M16.5 10l-2.2 2.2M16.5 14.5h-9m0 0 2.2-2.2M7.5 14.5l2.2 2.2" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                @break

            {{-- Finance: Dashboard --}}
            @case('finance.dashboard')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <rect x="4.5" y="13" width="3.5" height="6.5" rx="1" fill="currentColor" fill-opacity="0.4"/>
                    <rect x="10.25" y="9" width="3.5" height="10.5" rx="1" fill="currentColor" fill-opacity="0.7"/>
                    <rect x="16" y="5" width="3.5" height="14.5" rx="1" fill="currentColor"/>
                </svg>
                @break

            {{-- CMS Posts --}}
            @case('cms.posts.index')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <rect x="4" y="4.5" width="16" height="15" rx="2.4" fill="currentColor" fill-opacity="0.16" stroke="currentColor" stroke-width="1.75"/>
                    <rect x="7" y="7.5" width="10" height="4" rx="0.9" fill="currentColor" fill-opacity="0.45"/>
                    <path d="M7 14.5h10M7 17h6" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"/>
                </svg>
                @break

            {{-- Settings --}}
            @case('settings.index')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <path d="M10.7 3.5h2.6l.5 2a6.4 6.4 0 0 1 1.6.66l1.7-1.05 1.84 1.84-1.05 1.7c.27.5.5 1.04.66 1.6l2 .5v2.6l-2 .5a6.4 6.4 0 0 1-.66 1.6l1.05 1.7-1.84 1.84-1.7-1.05a6.4 6.4 0 0 1-1.6.66l-.5 2h-2.6l-.5-2a6.4 6.4 0 0 1-1.6-.66l-1.7 1.05-1.84-1.84 1.05-1.7a6.4 6.4 0 0 1-.66-1.6l-2-.5v-2.6l2-.5c.16-.56.39-1.1.66-1.6L5.06 6.95 6.9 5.11l1.7 1.05c.5-.27 1.04-.5 1.6-.66l.5-2Z" fill="currentColor" fill-opacity="0.18" stroke="currentColor" stroke-width="1.65" stroke-linejoin="round"/>
                    <circle cx="12" cy="12" r="3" fill="currentColor" fill-opacity="0.35" stroke="currentColor" stroke-width="1.65"/>
                </svg>
                @break

            {{-- Appearance --}}
            @case('appearance.edit')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <path d="M12 4a8 8 0 0 0 0 16c1.3 0 2.2-.85 2.2-1.85 0-.45-.18-.88-.46-1.2-.28-.35-.46-.75-.46-1.2 0-.95.75-1.75 1.75-1.75h2.1A4.35 4.35 0 0 0 20 12c0-4.42-3.58-8-8-8Z" fill="currentColor" fill-opacity="0.18" stroke="currentColor" stroke-width="1.75"/>
                    <circle cx="8.2" cy="10.5" r="1.2" fill="currentColor"/>
                    <circle cx="11.5" cy="7.8" r="1.2" fill="currentColor"/>
                    <circle cx="15.5" cy="9.2" r="1.2" fill="currentColor"/>
                    <circle cx="8.8" cy="14.6" r="1.2" fill="currentColor"/>
                </svg>
                @break

            {{-- Docs --}}
            @case('docs.index')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <path d="M4.5 5.8A2.3 2.3 0 0 1 6.8 3.5H12v16H6.8A2.3 2.3 0 0 0 4.5 21V5.8Z" fill="currentColor" fill-opacity="0.22" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round"/>
                    <path d="M19.5 5.8A2.3 2.3 0 0 0 17.2 3.5H12v16h5.2a2.3 2.3 0 0 1 2.3 1.5V5.8Z" fill="currentColor" fill-opacity="0.12" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round"/>
                </svg>
                @break

            {{-- Theme Toggle: Light (Sun) --}}
            @case('system.theme.light')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <circle cx="12" cy="12" r="4.5" fill="currentColor" fill-opacity="0.3" stroke="currentColor" stroke-width="1.8"/>
                    <path d="M12 3v2M12 19v2M5.6 5.6l1.4 1.4M17 17l1.4 1.4M3 12h2M19 12h2M5.6 18.4L7 17M17 7l1.4-1.4" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/>
                </svg>
                @break

            {{-- Theme Toggle: Dark (Moon) --}}
            @case('system.theme.dark')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <path d="M19.2 14.3A7.5 7.5 0 0 1 9.7 4.8a7.5 7.5 0 1 0 9.5 9.5Z" fill="currentColor" fill-opacity="0.24" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
                </svg>
                @break

            {{-- Fullscreen --}}
            @case('system.fullscreen')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <rect x="7" y="7" width="10" height="10" rx="1.8" fill="currentColor" fill-opacity="0.18"/>
                    <path d="M4.5 8.5V5.5a1 1 0 0 1 1-1h3M15.5 4.5h3a1 1 0 0 1 1 1v3M19.5 15.5v3a1 1 0 0 1-1 1h-3M8.5 19.5h-3a1 1 0 0 1-1-1v-3" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/>
                </svg>
                @break

            {{-- Install App --}}
            @case('system.install')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <rect x="6.5" y="3.5" width="11" height="17" rx="2.4" fill="currentColor" fill-opacity="0.16" stroke="currentColor" stroke-width="1.75"/>
                    <path d="M12 7.8v6m0 0-2.4-2.4M12 13.8l2.4-2.4M9.5 17.2h5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                @break

            {{-- Logout --}}
            @case('system.logout')
                <svg class="relative z-10 {{ $iconSizeClass }}" viewBox="0 0 24 24" fill="none">
                    <path d="M10 4.5H6.8A2.3 2.3 0 0 0 4.5 6.8v10.4a2.3 2.3 0 0 0 2.3 2.3H10" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/>
                    <path d="M10 12h9.2m0 0-3-3m3 3-3 3" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                @break

            @default
                <flux:icon :icon="$fallbackIcon" class="relative z-10 {{ $iconSizeClass }}" />
        @endswitch
    @endif
</div>
