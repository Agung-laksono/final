        {{-- Multi-level Speed Dial Global Navigation --}}
        <div x-data="{
            open: false,
            isNotifOpen: false,
            activeMenu: 'main',
            ignoreBackdrop: false,
            mainInteractive: true,
            submenuInteractive: true,
            mainLockTimer: null,
            submenuLockTimer: null,
            hoverTimer: null,
            isIdle: false,
            idleTimer: null,
            touchIdleTimer: null,
            supportsHover() {
                return typeof window !== 'undefined' && window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches;
            },
            lockMain(ms = 260) {
                this.mainInteractive = false;
                if (this.mainLockTimer) clearTimeout(this.mainLockTimer);
                this.mainLockTimer = setTimeout(() => { this.mainInteractive = true; }, ms);
            },
            lockSubmenu(ms = 320) {
                this.submenuInteractive = false;
                if (this.submenuLockTimer) clearTimeout(this.submenuLockTimer);
                this.submenuLockTimer = setTimeout(() => { this.submenuInteractive = true; }, ms);
            },
            startIdleTimer() {
                if (this.open) return;
                if (this.idleTimer) clearTimeout(this.idleTimer);
                this.idleTimer = setTimeout(() => {
                    this.isIdle = true;
                }, 4000);
            },
            clearIdle() {
                this.isIdle = false;
                if (this.idleTimer) {
                    clearTimeout(this.idleTimer);
                    this.idleTimer = null;
                }
                if (this.touchIdleTimer) {
                    clearTimeout(this.touchIdleTimer);
                    this.touchIdleTimer = null;
                }
            },
            init() {
                this.startIdleTimer();
                this.$watch('open', value => {
                    if (value) {
                        this.clearIdle();
                        this.lockMain(260);
                    } else {
                        this.cancelHover();
                        this.startIdleTimer();
                    }
                });
            },
            hoverMenu(menu) {
                if (!this.supportsHover()) return;
                this.cancelHover();
                this.hoverTimer = setTimeout(() => {
                    this.setActiveMenu(menu);
                }, 120);
            },
            cancelHover() {
                if (this.hoverTimer) {
                    clearTimeout(this.hoverTimer);
                    this.hoverTimer = null;
                }
            },
            setActiveMenu(menu) {
                this.cancelHover();
                if (this.activeMenu === menu) return;
                this.ignoreBackdrop = true;
                this.activeMenu = menu;
                if (menu && !['main', 'dashboard', 'workspaces'].includes(menu)) {
                    this.lockSubmenu(320);
                } else {
                    this.lockMain(260);
                }
                setTimeout(() => { this.ignoreBackdrop = false; }, 300);
            },
            close() {
                if (this.ignoreBackdrop) return;
                this.cancelHover();
                this.open = false;
                setTimeout(() => { this.activeMenu = 'main'; }, 300);
            }
        }"
        @keydown.escape.window="if (open) close()"
        @notifs-toggled.window="isNotifOpen = $event.detail; if(isNotifOpen) open = false;"
        @ai-chat-opened.window="open = false"
        @notification-received.window="clearIdle(); startIdleTimer()"
        class="relative z-[900]" 
        x-cloak>
            {{-- Backdrop (to close on click outside) --}}
            <div x-show="open" 
                 x-transition.opacity.duration.300ms
                 class="fixed inset-0 bg-gradient-to-t from-white/90 via-white/60 to-white/20 dark:from-zinc-950/90 dark:via-zinc-950/60 dark:to-zinc-950/20 backdrop-blur-xl z-[890]"
                 @click="close()"></div>
                 
            <div class="fixed z-[900] pointer-events-none print:hidden transition-all duration-500 ease-in-out"
                 :class="isIdle && !open ? 'bottom-1 left-1' : 'bottom-1 lg:bottom-6 left-3 lg:left-8'"
                 @mouseenter="if (supportsHover()) clearIdle()"
                 @mouseleave="if (supportsHover()) startIdleTimer()"
                 @touchstart.passive="clearIdle(); touchIdleTimer = setTimeout(() => startIdleTimer(), 3000)">
                <div class="pointer-events-auto">
                    <style>
                        .speed-dial-menu span {
                            white-space: nowrap !important;
                        }
                        .speed-dial-menu,
                        .speed-dial-menu a,
                        .speed-dial-menu button,
                        .speed-dial-menu [role="button"] {
                            touch-action: manipulation;
                            -webkit-tap-highlight-color: transparent;
                        }
                    </style>
                    {{-- Speed Dial Container --}}
            @php
    $groupedItems = app(\App\Services\NavigationService::class)->getGrouped();
@endphp
            <div class="speed-dial-menu absolute bottom-full left-1 mb-4 origin-bottom-left flex flex-row gap-6 items-end w-max">
                {{-- MAIN MENU --}}
                <div x-show="open"
                     x-transition:enter="transition ease-out duration-300 transform"
                     x-transition:enter-start="opacity-0 translate-y-4 scale-95"
                     x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                     x-transition:leave="transition-none"
                     class="flex-col-reverse gap-3 items-start max-h-[calc(100vh-10rem)]  custom-scrollbar px-6 -mx-6 shrink-0"
                     x-bind:class="[(['main', null, 'dashboard', 'workspaces'].includes(activeMenu) ? 'flex' : 'hidden md:flex'), mainInteractive ? '' : 'pointer-events-none']">
                    {{-- User Profile / Settings --}}
                    <div class="flex items-center gap-3 cursor-pointer group" @click.stop.prevent="setActiveMenu('settings')" @mouseenter="hoverMenu('settings')" @mouseleave="cancelHover()" x-bind:class="activeMenu !== null && activeMenu !== 'settings' ? 'opacity-40 scale-95 grayscale' : 'opacity-100 scale-100'">
                        <div class="flex items-center justify-center w-12 h-12 bg-white dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 rounded-full shadow-lg group-hover:bg-zinc-100 dark:group-hover:bg-zinc-700 transition-colors" x-bind:class="activeMenu === 'dashboard' ? 'bg-indigo-200 dark:bg-indigo-800' : ''">
                            <flux:avatar :src="auth()->user()->avatarUrl()" :initials="auth()->user()->initials()" class="w-full h-full !rounded-full overflow-hidden object-cover" />
                        </div>
                        <span class="bg-white/95 dark:bg-zinc-800/95 backdrop-blur-sm border border-zinc-200 dark:border-zinc-700 text-zinc-700 dark:text-zinc-200 px-4 py-2 rounded-xl shadow-lg text-sm font-semibold group-hover:scale-105 transition-transform origin-left" x-bind:class="activeMenu === 'settings' ? 'scale-105' : ''">
                            {{ auth()->user()->name }}
                        </span>
                    </div>
                    {{-- Keuangan --}}
                    @canany(['finance.dashboard.view', 'finance.inbox.view'])
                    <div class="relative flex items-center gap-3 cursor-pointer group w-max" @click.stop.prevent="setActiveMenu('finance')" @mouseenter="hoverMenu('finance')" @mouseleave="cancelHover()" x-bind:class="activeMenu !== null && activeMenu !== 'finance' ? 'opacity-40 scale-95 grayscale' : 'opacity-100 scale-100'">
                        <div class="flex items-center justify-center w-12 h-12 bg-white dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 rounded-full shadow-lg group-hover:bg-zinc-100 dark:group-hover:bg-zinc-700 transition-colors text-zinc-600 dark:text-zinc-400" x-bind:class="activeMenu === 'finance' ? 'bg-blue-200 dark:bg-blue-800' : ''">
                            <flux:icon.banknotes class="w-5 h-5" />
                            <livewire:layout.sidebar-badge type="module_finance"  :wire:key="($badgePrefix ?? 'float') . '-item-1'" />
                        </div>
                        <span class="bg-white/95 dark:bg-zinc-800/95 backdrop-blur-sm border border-zinc-200 dark:border-zinc-700 text-zinc-700 dark:text-zinc-200 px-4 py-2 rounded-xl shadow-lg text-sm font-semibold group-hover:scale-105 transition-transform origin-left" x-bind:class="activeMenu === 'finance' ? 'scale-105' : ''">Keuangan</span>
                        <div class="absolute -right-8 transition-all duration-300 transform flex items-center h-full z-[-1]"
                             x-bind:class="activeMenu === 'finance' ? 'opacity-100 translate-x-0' : 'opacity-0 -translate-x-4 pointer-events-none'">
                            <flux:icon.chevron-right class="w-5 h-5 text-zinc-400 dark:text-zinc-500" />
                        </div>
                    </div>
                    @endcanany
                    {{-- Penjualan --}}
                    @can('sales.dashboard.view')
                    <div wire:key="menu-sales" class="relative flex items-center gap-3 cursor-pointer group w-max" @click.stop.prevent="setActiveMenu('sales')" @mouseenter="hoverMenu('sales')" @mouseleave="cancelHover()" x-bind:class="activeMenu !== null && activeMenu !== 'sales' ? 'opacity-40 scale-95 grayscale' : 'opacity-100 scale-100'">
                        <div class="relative flex items-center justify-center w-12 h-12 bg-emerald-100 dark:bg-emerald-900/40 border border-emerald-200 dark:border-emerald-800 rounded-full shadow-lg group-hover:bg-emerald-200 dark:group-hover:bg-emerald-900/60 transition-colors text-emerald-600 dark:text-emerald-400" x-bind:class="activeMenu === 'sales' ? 'bg-emerald-200 dark:bg-emerald-800' : ''">
                            <flux:icon.calculator class="w-5 h-5" />
                            <livewire:layout.sidebar-badge type="module_sales" :wire:key="($badgePrefix ?? 'float') . '-item-2'" />
                        </div>
                        <div wire:ignore class="bg-white/95 dark:bg-zinc-800/95 backdrop-blur-sm border border-zinc-200 dark:border-zinc-700 text-zinc-700 dark:text-zinc-200 px-4 py-2 rounded-xl shadow-lg text-sm font-semibold group-hover:scale-105 transition-transform origin-left" x-bind:class="activeMenu === 'sales' ? 'scale-105' : ''" x-text="'Penjualan'">
                            Penjualan
                        </div>
                        <div class="absolute -right-8 transition-all duration-300 transform flex items-center h-full z-[-1]"
                             x-bind:class="activeMenu === 'sales' ? 'opacity-100 translate-x-0' : 'opacity-0 -translate-x-4 pointer-events-none'">
                            <flux:icon.chevron-right class="w-5 h-5 text-zinc-400 dark:text-zinc-500" />
                        </div>
                    </div>
                    @endcan
                    {{-- Produksi --}}
                    @if(is_production_enabled())
                    @can('production.dashboard.view')
                    <div class="relative flex items-center gap-3 cursor-pointer group w-max" @click.stop.prevent="setActiveMenu('production')" @mouseenter="hoverMenu('production')" @mouseleave="cancelHover()" x-bind:class="activeMenu !== null && activeMenu !== 'production' ? 'opacity-40 scale-95 grayscale' : 'opacity-100 scale-100'">
                        <div class="relative flex items-center justify-center w-12 h-12 bg-purple-100 dark:bg-purple-900/40 border border-purple-200 dark:border-purple-800 rounded-full shadow-lg group-hover:bg-purple-200 dark:group-hover:bg-purple-900/60 transition-colors text-purple-600 dark:text-purple-400" x-bind:class="activeMenu === 'production' ? 'bg-purple-200 dark:bg-purple-800' : ''">
                            <flux:icon.wrench-screwdriver class="w-5 h-5" />
                            <livewire:layout.sidebar-badge type="module_production"  :wire:key="($badgePrefix ?? 'float') . '-item-3'" />
                        </div>
                        <span class="bg-white/95 dark:bg-zinc-800/95 backdrop-blur-sm border border-zinc-200 dark:border-zinc-700 text-zinc-700 dark:text-zinc-200 px-4 py-2 rounded-xl shadow-lg text-sm font-semibold group-hover:scale-105 transition-transform origin-left" x-bind:class="activeMenu === 'production' ? 'scale-105' : ''">Produksi</span>
                        <div class="absolute -right-8 transition-all duration-300 transform flex items-center h-full z-[-1]"
                             x-bind:class="activeMenu === 'production' ? 'opacity-100 translate-x-0' : 'opacity-0 -translate-x-4 pointer-events-none'">
                            <flux:icon.chevron-right class="w-5 h-5 text-zinc-400 dark:text-zinc-500" />
                        </div>
                    </div>
                    @endcan
                    @endif
                    {{-- Pembelian --}}
                    @can('purchase.dashboard.view')
                    <div class="relative flex items-center gap-3 cursor-pointer group w-max" @click.stop.prevent="setActiveMenu('purchase')" @mouseenter="hoverMenu('purchase')" @mouseleave="cancelHover()" x-bind:class="activeMenu !== null && activeMenu !== 'purchase' ? 'opacity-40 scale-95 grayscale' : 'opacity-100 scale-100'">
                        <div class="relative flex items-center justify-center w-12 h-12 bg-sky-100 dark:bg-sky-900/40 border border-sky-200 dark:border-sky-800 rounded-full shadow-lg group-hover:bg-sky-200 dark:group-hover:bg-sky-900/60 transition-colors text-sky-600 dark:text-sky-400" x-bind:class="activeMenu === 'purchase' ? 'bg-sky-200 dark:bg-sky-800' : ''">
                            <flux:icon.shopping-cart class="w-5 h-5" />
                            <livewire:layout.sidebar-badge type="module_purchase"  :wire:key="($badgePrefix ?? 'float') . '-item-4'" />
                        </div>
                        <span class="bg-white/95 dark:bg-zinc-800/95 backdrop-blur-sm border border-zinc-200 dark:border-zinc-700 text-zinc-700 dark:text-zinc-200 px-4 py-2 rounded-xl shadow-lg text-sm font-semibold group-hover:scale-105 transition-transform origin-left" x-bind:class="activeMenu === 'purchase' ? 'scale-105' : ''">Pembelian</span>
                        <div class="absolute -right-8 transition-all duration-300 transform flex items-center h-full z-[-1]"
                             x-bind:class="activeMenu === 'purchase' ? 'opacity-100 translate-x-0' : 'opacity-0 -translate-x-4 pointer-events-none'">
                            <flux:icon.chevron-right class="w-5 h-5 text-zinc-400 dark:text-zinc-500" />
                        </div>
                    </div>
                    @endcan
                    {{-- Inventory --}}
                    @can('inventory.view')
                    <div class="relative flex items-center gap-3 cursor-pointer group w-max" @click.stop.prevent="setActiveMenu('inventory')" @mouseenter="hoverMenu('inventory')" @mouseleave="cancelHover()" x-bind:class="activeMenu !== null && activeMenu !== 'inventory' ? 'opacity-40 scale-95 grayscale' : 'opacity-100 scale-100'">
                        <div class="relative flex items-center justify-center w-12 h-12 bg-amber-100 dark:bg-amber-900/40 border border-amber-200 dark:border-amber-800 rounded-full shadow-lg group-hover:bg-amber-200 dark:group-hover:bg-amber-900/60 transition-colors text-amber-600 dark:text-amber-400" x-bind:class="activeMenu === 'inventory' ? 'bg-amber-200 dark:bg-amber-800' : ''">
                            <flux:icon.cube class="w-5 h-5" />
                            <livewire:layout.sidebar-badge type="module_inventory"  :wire:key="($badgePrefix ?? 'float') . '-item-5'" />
                        </div>
                        <span class="bg-white/95 dark:bg-zinc-800/95 backdrop-blur-sm border border-zinc-200 dark:border-zinc-700 text-zinc-700 dark:text-zinc-200 px-4 py-2 rounded-xl shadow-lg text-sm font-semibold group-hover:scale-105 transition-transform origin-left" x-bind:class="activeMenu === 'inventory' ? 'scale-105' : ''">Inventory Gudang</span>
                        <div class="absolute -right-8 transition-all duration-300 transform flex items-center h-full z-[-1]"
                             x-bind:class="activeMenu === 'inventory' ? 'opacity-100 translate-x-0' : 'opacity-0 -translate-x-4 pointer-events-none'">
                            <flux:icon.chevron-right class="w-5 h-5 text-zinc-400 dark:text-zinc-500" />
                        </div>
                    </div>
                    @endcan

                    {{-- Workspaces --}}
                    <a href="{{ route('workspaces.index') }}" wire:navigate @mouseenter="hoverMenu('workspaces')" @mouseleave="cancelHover()" class="flex items-center gap-3 group transition-transform duration-300 hover:translate-x-2" x-bind:class="activeMenu !== null && activeMenu !== 'workspaces' ? 'opacity-40 scale-95 grayscale' : 'opacity-100 scale-100'">
                        <div class="flex items-center justify-center w-12 h-12 bg-pink-100 dark:bg-pink-900/40 border border-pink-200 dark:border-pink-800 rounded-full shadow-lg group-hover:bg-pink-200 dark:group-hover:bg-pink-900/60 transition-colors text-pink-600 dark:text-pink-400" x-bind:class="activeMenu === 'workspaces' ? 'bg-pink-200 dark:bg-pink-800' : ''">
                            <flux:icon.rectangle-group class="w-6 h-6" />
                        </div>
                        <span class="bg-white/95 dark:bg-zinc-800/95 backdrop-blur-sm border border-zinc-200 dark:border-zinc-700 text-zinc-700 dark:text-zinc-200 px-4 py-2 rounded-xl shadow-lg text-sm font-semibold group-hover:scale-105 transition-transform origin-left" x-bind:class="activeMenu === 'workspaces' ? 'scale-105' : ''">Workspaces</span>
                    </a>

                    {{-- Dashboard --}}
                    @can('dashboard.main.view')
                    <a href="{{ route('dashboard') }}" wire:navigate @mouseenter="hoverMenu('dashboard')" @mouseleave="cancelHover()" class="flex items-center gap-3 group transition-transform duration-300 hover:translate-x-2" x-bind:class="activeMenu !== null && activeMenu !== 'dashboard' ? 'opacity-40 scale-95 grayscale' : 'opacity-100 scale-100'">
                        <div class="flex items-center justify-center w-12 h-12 bg-indigo-100 dark:bg-indigo-900/40 border border-indigo-200 dark:border-indigo-800 rounded-full shadow-lg group-hover:bg-indigo-200 dark:group-hover:bg-indigo-900/60 transition-colors text-indigo-600 dark:text-indigo-400" x-bind:class="activeMenu === 'dashboard' ? 'bg-indigo-200 dark:bg-indigo-800' : ''">
                            <flux:icon.home class="w-5 h-5" />
                        </div>
                        <span class="bg-white/95 dark:bg-zinc-800/95 backdrop-blur-sm border border-zinc-200 dark:border-zinc-700 text-zinc-700 dark:text-zinc-200 px-4 py-2 rounded-xl shadow-lg text-sm font-semibold group-hover:scale-105 transition-transform origin-left" x-bind:class="activeMenu === 'dashboard' ? 'scale-105' : ''">Dashboard Utama</span>
                    </a>
                    @endcan

                </div>
                                {{-- INVENTORY SUBMENU (MULTI-COLUMN) --}}
                <div x-show="open && activeMenu === 'inventory'"
                       x-bind:class="submenuInteractive ? '' : 'pointer-events-none'"
                       x-transition:enter="transition ease-out duration-300 transform delay-75"
                       x-transition:enter-start="opacity-0 translate-y-4 scale-95"
                       x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                       x-transition:leave="transition-none"
                       class="grid gap-8 max-h-[85vh] overflow-y-auto px-4 pb-8 w-full max-w-[calc(100vw-5rem)] md:max-w-[calc(100vw-20rem)]"
                       style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));">

                    @php
                        $items = $groupedItems['INVENTORY'] ?? [];
                        
                        // Filter item berdasarkan izin (permission) dan mode usaha sebelum dibagi per kolom
                        $visibleItems = collect($items)->filter(function($item) {
                            $hasPerm = !$item['permission'] || auth()->user()?->can($item['permission']);
                            $visibleInMode = \App\Services\NavigationService::isRouteVisibleInCurrentMode($item['route_name']);
                            return $hasPerm && $visibleInMode;
                        });

                        // Kelompokkan berdasarkan kolom
                        $col1 = $visibleItems->where('menu_column', 1);
                        $col2 = $visibleItems->where('menu_column', 2);
                        $col3 = $visibleItems->where('menu_column', 3);
                    @endphp
                    
                    {{-- COLUMN 1 --}}
                    @if($col1->isNotEmpty())
                    <div class="flex flex-col gap-3 items-start min-w-[220px]">
                        @php $currentGroup = null; @endphp
                        @foreach($col1 as $item)
                            @if($currentGroup !== $item['sub_group'] && $item['sub_group'])
                                <div class="flex items-center gap-3 w-full opacity-70 mb-1 mt-2 pointer-events-none">
                                    <div class="w-10 flex justify-center"><div class="w-1.5 h-1.5 rounded-full bg-zinc-400 dark:bg-zinc-600"></div></div>
                                    <span class="text-[10px] font-bold text-amber-600 dark:text-amber-500 uppercase tracking-widest">{{ $item['sub_group'] }}</span>
                                </div>
                                @php $currentGroup = $item['sub_group']; @endphp
                            @endif
                            <a href="{{ route($item['route_name']) }}" wire:navigate class="flex items-center gap-3 cursor-pointer group speed-dial-item w-full">
                                <div class="relative flex items-center justify-center w-10 h-10 bg-white dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 rounded-full shadow-md group-hover:bg-amber-50 dark:group-hover:bg-amber-900/20 transition-colors text-zinc-600 dark:text-zinc-400 group-hover:text-amber-600 dark:group-hover:text-amber-400 group-hover:border-amber-200 dark:group-hover:border-amber-800 shrink-0">
                                    <flux:icon icon="{{ $item['icon'] }}" class="w-4 h-4" />
                                    @if($item['badge_type'])
                                        <livewire:layout.sidebar-badge type="{{ $item['badge_type'] }}" :wire:key="($badgePrefix ?? 'float') . '-col1-' . $loop->index" />
                                    @endif
                                </div>
                                <span class="bg-white/95 dark:bg-zinc-800/95 backdrop-blur-sm border border-zinc-200 dark:border-zinc-700 text-zinc-700 dark:text-zinc-200 px-4 py-2 rounded-xl shadow-lg text-sm font-medium group-hover:scale-105 group-hover:border-amber-200 dark:group-hover:border-amber-800 group-hover:text-amber-700 dark:group-hover:text-amber-400 transition-all origin-left whitespace-nowrap">{{ $item['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                    @endif

                    {{-- COLUMN 2 --}}
                    @if($col2->isNotEmpty())
                    <div class="flex flex-col gap-3 items-start min-w-[220px]">
                        @php $currentGroup = null; @endphp
                        @foreach($col2 as $item)
                            @if($currentGroup !== $item['sub_group'] && $item['sub_group'])
                                <div class="flex items-center gap-3 w-full opacity-70 mb-1 mt-2 pointer-events-none">
                                    <div class="w-10 flex justify-center"><div class="w-1.5 h-1.5 rounded-full bg-zinc-400 dark:bg-zinc-600"></div></div>
                                    <span class="text-[10px] font-bold text-amber-600 dark:text-amber-500 uppercase tracking-widest">{{ $item['sub_group'] }}</span>
                                </div>
                                @php $currentGroup = $item['sub_group']; @endphp
                            @endif
                            <a href="{{ route($item['route_name']) }}" wire:navigate class="flex items-center gap-3 cursor-pointer group speed-dial-item w-full">
                                <div class="relative flex items-center justify-center w-10 h-10 bg-white dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 rounded-full shadow-md group-hover:bg-amber-50 dark:group-hover:bg-amber-900/20 transition-colors text-zinc-600 dark:text-zinc-400 group-hover:text-amber-600 dark:group-hover:text-amber-400 group-hover:border-amber-200 dark:group-hover:border-amber-800 shrink-0">
                                    <flux:icon icon="{{ $item['icon'] }}" class="w-4 h-4" />
                                    @if($item['badge_type'])
                                        <livewire:layout.sidebar-badge type="{{ $item['badge_type'] }}" :wire:key="($badgePrefix ?? 'float') . '-col2-' . $loop->index" />
                                    @endif
                                </div>
                                <span class="bg-white/95 dark:bg-zinc-800/95 backdrop-blur-sm border border-zinc-200 dark:border-zinc-700 text-zinc-700 dark:text-zinc-200 px-4 py-2 rounded-xl shadow-lg text-sm font-medium group-hover:scale-105 group-hover:border-amber-200 dark:group-hover:border-amber-800 group-hover:text-amber-700 dark:group-hover:text-amber-400 transition-all origin-left whitespace-nowrap">{{ $item['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                    @endif

                    {{-- COLUMN 3 --}}
                    @if($col3->isNotEmpty())
                    <div class="flex flex-col gap-3 items-start min-w-[220px]">
                        @php $currentGroup = null; @endphp
                        @foreach($col3 as $item)
                            @if($currentGroup !== $item['sub_group'] && $item['sub_group'])
                                <div class="flex items-center gap-3 w-full opacity-70 mb-1 mt-2 pointer-events-none">
                                    <div class="w-10 flex justify-center"><div class="w-1.5 h-1.5 rounded-full bg-zinc-400 dark:bg-zinc-600"></div></div>
                                    <span class="text-[10px] font-bold text-amber-600 dark:text-amber-500 uppercase tracking-widest">{{ $item['sub_group'] }}</span>
                                </div>
                                @php $currentGroup = $item['sub_group']; @endphp
                            @endif
                            <a href="{{ route($item['route_name']) }}" wire:navigate class="flex items-center gap-3 cursor-pointer group speed-dial-item w-full">
                                <div class="relative flex items-center justify-center w-10 h-10 bg-white dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 rounded-full shadow-md group-hover:bg-amber-50 dark:group-hover:bg-amber-900/20 transition-colors text-zinc-600 dark:text-zinc-400 group-hover:text-amber-600 dark:group-hover:text-amber-400 group-hover:border-amber-200 dark:group-hover:border-amber-800 shrink-0">
                                    <flux:icon icon="{{ $item['icon'] }}" class="w-4 h-4" />
                                    @if($item['badge_type'])
                                        <livewire:layout.sidebar-badge type="{{ $item['badge_type'] }}" :wire:key="($badgePrefix ?? 'float') . '-col3-' . $loop->index" />
                                    @endif
                                </div>
                                <span class="bg-white/95 dark:bg-zinc-800/95 backdrop-blur-sm border border-zinc-200 dark:border-zinc-700 text-zinc-700 dark:text-zinc-200 px-4 py-2 rounded-xl shadow-lg text-sm font-medium group-hover:scale-105 group-hover:border-amber-200 dark:group-hover:border-amber-800 group-hover:text-amber-700 dark:group-hover:text-amber-400 transition-all origin-left whitespace-nowrap">{{ $item['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                    @endif

                </div>
                {{-- PURCHASE SUBMENU --}}
                <div x-show="open && activeMenu === 'purchase'"
                     x-bind:class="submenuInteractive ? '' : 'pointer-events-none'"
                     x-transition:enter="transition ease-out duration-300 transform delay-75"
                     x-transition:enter-start="opacity-0 translate-y-4 scale-95"
                     x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                     x-transition:leave="transition-none"
                     class="flex flex-col-reverse gap-3 items-start max-h-[calc(100vh-10rem)]  custom-scrollbar px-6 -mx-6">

                    @can('purchase.vendor.view')
                    <a href="{{ route('purchase.vendors.index') }}" wire:navigate class="flex items-center gap-3 group transition-transform duration-300 hover:translate-x-2">
                        <div class="flex items-center justify-center w-10 h-10 bg-white dark:bg-zinc-800 rounded-full shadow-lg text-sky-500 group-hover:bg-zinc-100 dark:group-hover:bg-zinc-700 transition-colors">
                            <flux:icon.building-storefront class="w-4 h-4" />
                        </div>
                        <span class="bg-white/95 dark:bg-zinc-800/95 border border-zinc-200/80 dark:border-zinc-700/80 text-zinc-800 dark:text-zinc-200 px-3 py-1.5 rounded-lg shadow-md text-sm font-medium group-hover:scale-105 transition-transform origin-left">Data Vendor/Supplier</span>
                    </a>
                    @endcan
                    
                    @canany(['purchase.vendor.view'])
                    <div class="flex items-center gap-3 w-full opacity-70 mb-1 mt-2 pointer-events-none">
                        <div class="w-10 flex justify-center"><div class="w-1.5 h-1.5 rounded-full bg-zinc-400 dark:bg-zinc-600"></div></div>
                        <span class="text-[10px] font-bold text-zinc-500 dark:text-zinc-400 uppercase tracking-widest">Master Data</span>
                    </div>
                    @endcanany

                    @can('purchase.order.create')
                    <a href="{{ route('purchase.orders.create') }}" wire:navigate class="flex items-center gap-3 group transition-transform duration-300 hover:translate-x-2 my-3">
                        <div class="flex items-center justify-center w-10 h-10 bg-white dark:bg-zinc-800 rounded-full shadow-lg text-sky-500 group-hover:bg-zinc-100 dark:group-hover:bg-zinc-700 transition-colors border border-sky-100 dark:border-sky-900/50">
                            <flux:icon.plus class="w-5 h-5" />
                        </div>
                        <span class="bg-white/95 dark:bg-zinc-800/95 border border-zinc-200/80 dark:border-zinc-700/80 text-zinc-800 dark:text-zinc-200 px-3 py-1.5 rounded-lg shadow-md text-sm font-medium group-hover:scale-105 transition-transform origin-left text-sky-600 dark:text-sky-400">Buat PO Baru</span>
                    </a>
                    @endcan

                    @can('purchase.order.view')
                    <a href="{{ route('purchase.orders.kanban') }}" wire:navigate class="flex items-center gap-3 group transition-transform duration-300 hover:translate-x-2">
                        <div class="flex items-center justify-center w-10 h-10 bg-white dark:bg-zinc-800 rounded-full shadow-lg text-sky-500 relative group-hover:bg-zinc-100 dark:group-hover:bg-zinc-700 transition-colors">
                            <flux:icon.clipboard-document-check class="w-4 h-4" />
                            <livewire:layout.sidebar-badge type="purchase_order"  :wire:key="($badgePrefix ?? 'float') . '-item-9'" />
                        </div>
                        <span class="bg-white/95 dark:bg-zinc-800/95 border border-zinc-200/80 dark:border-zinc-700/80 text-zinc-800 dark:text-zinc-200 px-3 py-1.5 rounded-lg shadow-md text-sm font-medium group-hover:scale-105 transition-transform origin-left">Daftar Purchase Order</span>
                    </a>
                    @endcan

                    @can('purchase.queue.view')
                    <a href="{{ route('purchase.queues.kanban') }}" wire:navigate class="flex items-center gap-3 group transition-transform duration-300 hover:translate-x-2">
                        <div class="flex items-center justify-center w-10 h-10 bg-white dark:bg-zinc-800 rounded-full shadow-lg text-sky-500 relative group-hover:bg-zinc-100 dark:group-hover:bg-zinc-700 transition-colors">
                            <flux:icon.queue-list class="w-4 h-4" />
                            <livewire:layout.sidebar-badge type="purchase_queue"  :wire:key="($badgePrefix ?? 'float') . '-item-10'" />
                        </div>
                        <span class="bg-white/95 dark:bg-zinc-800/95 border border-zinc-200/80 dark:border-zinc-700/80 text-zinc-800 dark:text-zinc-200 px-3 py-1.5 rounded-lg shadow-md text-sm font-medium group-hover:scale-105 transition-transform origin-left">Request/Permintaan Purchase Order</span>
                    </a>
                    @endcan

                    @canany(['purchase.order.view', 'purchase.order.create', 'purchase.queue.view'])
                    <div class="flex items-center gap-3 w-full opacity-70 mb-1 mt-2 pointer-events-none">
                        <div class="w-10 flex justify-center"><div class="w-1.5 h-1.5 rounded-full bg-zinc-400 dark:bg-zinc-600"></div></div>
                        <span class="text-[10px] font-bold text-zinc-500 dark:text-zinc-400 uppercase tracking-widest">Transaksi</span>
                    </div>
                    @endcanany

                    @can('purchase.return.view')
                    <a href="{{ route('purchase.returns.index') }}" wire:navigate class="flex items-center gap-3 group transition-transform duration-300 hover:translate-x-2">
                        <div class="flex items-center justify-center w-10 h-10 bg-white dark:bg-zinc-800 rounded-full shadow-lg text-sky-500 relative group-hover:bg-zinc-100 dark:group-hover:bg-zinc-700 transition-colors">
                            <flux:icon.arrow-uturn-left class="w-4 h-4" />
                        </div>
                        <span class="bg-white/95 dark:bg-zinc-800/95 border border-zinc-200/80 dark:border-zinc-700/80 text-zinc-800 dark:text-zinc-200 px-3 py-1.5 rounded-lg shadow-md text-sm font-medium group-hover:scale-105 transition-transform origin-left">Retur Pembelian</span>
                    </a>
                    @endcan

                </div>

                {{-- PRODUCTION SUBMENU --}}
                <div x-show="open && activeMenu === 'production'"
                     x-bind:class="submenuInteractive ? '' : 'pointer-events-none'"
                     x-transition:enter="transition ease-out duration-300 transform delay-75"
                     x-transition:enter-start="opacity-0 translate-y-4 scale-95"
                     x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                     x-transition:leave="transition-none"
                     class="flex flex-col-reverse gap-3 items-start max-h-[calc(100vh-10rem)]  custom-scrollbar px-6 -mx-6">
                    
                    @can('production.recipe.view')
                    <a href="{{ route('production.recipes') }}" wire:navigate class="flex items-center gap-3 group transition-transform duration-300 hover:translate-x-2">
                        <div class="flex items-center justify-center w-10 h-10 bg-white dark:bg-zinc-800 rounded-full shadow-lg text-purple-500 group-hover:bg-zinc-100 dark:group-hover:bg-zinc-700 transition-colors">
                            <flux:icon.document-text class="w-4 h-4" />
                        </div>
                        <span class="bg-white/95 dark:bg-zinc-800/95 border border-zinc-200/80 dark:border-zinc-700/80 text-zinc-800 dark:text-zinc-200 px-3 py-1.5 rounded-lg shadow-md text-sm font-medium group-hover:scale-105 transition-transform origin-left">Resep Produksi</span>
                    </a>
                    @endcan
                    
                    @canany(['production.recipe.view'])
                    <div class="flex items-center gap-3 w-full opacity-70 mb-1 mt-2 pointer-events-none">
                        <div class="w-10 flex justify-center"><div class="w-1.5 h-1.5 rounded-full bg-zinc-400 dark:bg-zinc-600"></div></div>
                        <span class="text-[10px] font-bold text-zinc-500 dark:text-zinc-400 uppercase tracking-widest">Master Data</span>
                    </div>
                    @endcanany

                    @can('production.order.view')
                    <a href="{{ route('production.orders') }}" wire:navigate class="flex items-center gap-3 group transition-transform duration-300 hover:translate-x-2">
                        <div class="flex items-center justify-center w-10 h-10 bg-white dark:bg-zinc-800 rounded-full shadow-lg text-purple-500 relative group-hover:bg-zinc-100 dark:group-hover:bg-zinc-700 transition-colors">
                            <flux:icon.wrench-screwdriver class="w-4 h-4" />
                            <livewire:layout.sidebar-badge type="production_order"  :wire:key="($badgePrefix ?? 'float') . '-item-11'" />
                        </div>
                        <span class="bg-white/95 dark:bg-zinc-800/95 border border-zinc-200/80 dark:border-zinc-700/80 text-zinc-800 dark:text-zinc-200 px-3 py-1.5 rounded-lg shadow-md text-sm font-medium group-hover:scale-105 transition-transform origin-left">Daftar Produksi</span>
                    </a>
                    @endcan

                    @canany(['production.order.view'])
<div class="flex items-center gap-3 w-full opacity-70 mb-1 mt-2 pointer-events-none">
                        <div class="w-10 flex justify-center"><div class="w-1.5 h-1.5 rounded-full bg-zinc-400 dark:bg-zinc-600"></div></div>
                        <span class="text-[10px] font-bold text-zinc-500 dark:text-zinc-400 uppercase tracking-widest">Operasional</span>
                    </div>
@endcanany

                </div>
                {{-- SALES SUBMENU --}}
                <div x-show="open && activeMenu === 'sales'"
                     x-bind:class="submenuInteractive ? '' : 'pointer-events-none'"
                     x-transition:enter="transition ease-out duration-300 transform delay-75"
                     x-transition:enter-start="opacity-0 translate-y-4 scale-95"
                     x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                     x-transition:leave="transition-none"
                     class="flex flex-col-reverse gap-3 items-start max-h-[calc(100vh-10rem)]  custom-scrollbar px-6 -mx-6">
@can('sales.customer.view')
                    <a href="{{ route('sales.customers.index') }}" wire:navigate class="flex items-center gap-3 group transition-transform duration-300 hover:translate-x-2">
                        <div class="flex items-center justify-center w-10 h-10 bg-white dark:bg-zinc-800 rounded-full shadow-lg text-emerald-500 group-hover:bg-zinc-100 dark:group-hover:bg-zinc-700 transition-colors">
                            <flux:icon.user-group class="w-4 h-4" />
                        </div>
                        <span class="bg-white/95 dark:bg-zinc-800/95 border border-zinc-200/80 dark:border-zinc-700/80 text-zinc-800 dark:text-zinc-200 px-3 py-1.5 rounded-lg shadow-md text-sm font-medium group-hover:scale-105 transition-transform origin-left">Data Pelanggan</span>
                    </a>
                    @endcan
                    @canany(['sales.customer.view'])
<div class="flex items-center gap-3 w-full opacity-70 mb-1 mt-2 pointer-events-none">
                        <div class="w-10 flex justify-center"><div class="w-1.5 h-1.5 rounded-full bg-zinc-400 dark:bg-zinc-600"></div></div>
                        <span class="text-[10px] font-bold text-zinc-500 dark:text-zinc-400 uppercase tracking-widest">Master Data</span>
                    </div>
@endcanany
@can('sales.quotation.view')
                    <a href="{{ route('sales.quotations.index') }}" wire:navigate class="flex items-center gap-3 group transition-transform duration-300 hover:translate-x-2">
                        <div class="flex items-center justify-center w-10 h-10 bg-white dark:bg-zinc-800 rounded-full shadow-lg text-emerald-500 group-hover:bg-zinc-100 dark:group-hover:bg-zinc-700 transition-colors">
                            <flux:icon.document-text class="w-4 h-4" />
                        </div>
                        <span class="bg-white/95 dark:bg-zinc-800/95 border border-zinc-200/80 dark:border-zinc-700/80 text-zinc-800 dark:text-zinc-200 px-3 py-1.5 rounded-lg shadow-md text-sm font-medium group-hover:scale-105 transition-transform origin-left">Daftar Penawaran</span>
                    </a>
@endcan
@can('sales.order.create')
                    <a href="{{ route('sales.orders.create') }}" wire:navigate class="flex items-center gap-3 group transition-transform duration-300 hover:translate-x-2 my-3">
                        <div class="flex items-center justify-center w-10 h-10 bg-white dark:bg-zinc-800 rounded-full shadow-lg text-emerald-500 group-hover:bg-zinc-100 dark:group-hover:bg-zinc-700 transition-colors border border-emerald-100 dark:border-emerald-900/50">
                            <flux:icon.plus class="w-5 h-5" />
                        </div>
                        <span class="bg-white/95 dark:bg-zinc-800/95 border border-zinc-200/80 dark:border-zinc-700/80 text-zinc-800 dark:text-zinc-200 px-3 py-1.5 rounded-lg shadow-md text-sm font-medium group-hover:scale-105 transition-transform origin-left text-emerald-600 dark:text-emerald-400">Buat SO Baru</span>
                    </a>
                    @endcan
@can('sales.order.view')
                    <a href="{{ route('sales.orders.index') }}" wire:navigate class="flex items-center gap-3 group transition-transform duration-300 hover:translate-x-2">
                        <div class="flex items-center justify-center w-10 h-10 bg-white dark:bg-zinc-800 rounded-full shadow-lg text-emerald-500 relative group-hover:bg-zinc-100 dark:group-hover:bg-zinc-700 transition-colors">
                            <flux:icon.clipboard-document-list class="w-4 h-4" />
                            <livewire:layout.sidebar-badge type="sales_order"  :wire:key="($badgePrefix ?? 'float') . '-item-12'" />
                        </div>
                        <span class="bg-white/95 dark:bg-zinc-800/95 border border-zinc-200/80 dark:border-zinc-700/80 text-zinc-800 dark:text-zinc-200 px-3 py-1.5 rounded-lg shadow-md text-sm font-medium group-hover:scale-105 transition-transform origin-left">Daftar Sales Order</span>
                    </a>
                    @endcan
                    @canany(['sales.order.view', 'sales.order.create'])
                    <div class="flex items-center gap-3 w-full opacity-70 mb-1 mt-2 pointer-events-none">
                        <div class="w-10 flex justify-center"><div class="w-1.5 h-1.5 rounded-full bg-zinc-400 dark:bg-zinc-600"></div></div>
                        <span class="text-[10px] font-bold text-zinc-500 dark:text-zinc-400 uppercase tracking-widest">Transaksi</span>
                    </div>
                    @endcanany

@can('sales.return.view')
                    <a href="{{ route('sales.returns.index') }}" wire:navigate class="flex items-center gap-3 group transition-transform duration-300 hover:translate-x-2">
                        <div class="flex items-center justify-center w-10 h-10 bg-white dark:bg-zinc-800 rounded-full shadow-lg text-emerald-500 relative group-hover:bg-zinc-100 dark:group-hover:bg-zinc-700 transition-colors">
                            <flux:icon.arrow-uturn-left class="w-4 h-4" />
                        </div>
                        <span class="bg-white/95 dark:bg-zinc-800/95 border border-zinc-200/80 dark:border-zinc-700/80 text-zinc-800 dark:text-zinc-200 px-3 py-1.5 rounded-lg shadow-md text-sm font-medium group-hover:scale-105 transition-transform origin-left">Retur Penjualan</span>
                    </a>
                    @endcan

                </div>
                {{-- FINANCE SUBMENU --}}
                <div x-show="open && activeMenu === 'finance'"
                     x-bind:class="submenuInteractive ? '' : 'pointer-events-none'"
                     x-transition:enter="transition ease-out duration-300 transform delay-75"
                     x-transition:enter-start="opacity-0 translate-y-4 scale-95"
                     x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                     x-transition:leave="transition-none"
                     class="flex flex-col-reverse gap-3 items-start max-h-[calc(100vh-10rem)]  custom-scrollbar px-6 -mx-6">
                    
                    @if(is_area_delegated('finance'))
                    @can('finance.inbox.view')
                    <a href="{{ route('finance.inbox') }}" wire:navigate class="flex items-center gap-3 group transition-transform duration-300 hover:translate-x-2">
                        <div class="flex items-center justify-center w-10 h-10 bg-white dark:bg-zinc-800 rounded-full shadow-lg text-zinc-500 relative group-hover:bg-zinc-100 dark:group-hover:bg-zinc-700 transition-colors">
                            <flux:icon.inbox-arrow-down class="w-4 h-4" />
                            <livewire:layout.sidebar-badge type="finance_inbox"  :wire:key="($badgePrefix ?? 'float') . '-item-13'" />
                        </div>
                        <span class="bg-white/95 dark:bg-zinc-800/95 border border-zinc-200/80 dark:border-zinc-700/80 text-zinc-800 dark:text-zinc-200 px-3 py-1.5 rounded-lg shadow-md text-sm font-medium group-hover:scale-105 transition-transform origin-left">Validasi Transaksi</span>
                    </a>
                    @endcan
                    @endif
                    
                    @can('finance.payables.view')
                    <a href="{{ route('finance.payables') }}" wire:navigate class="flex items-center gap-3 group transition-transform duration-300 hover:translate-x-2">
                        <div class="flex items-center justify-center w-10 h-10 bg-white dark:bg-zinc-800 rounded-full shadow-lg text-zinc-500 relative group-hover:bg-zinc-100 dark:group-hover:bg-zinc-700 transition-colors">
                            <flux:icon.credit-card class="w-4 h-4" />
                            <livewire:layout.sidebar-badge type="finance_payables"  :wire:key="($badgePrefix ?? 'float') . '-item-14'" />
                        </div>
                        <span class="bg-white/95 dark:bg-zinc-800/95 border border-zinc-200/80 dark:border-zinc-700/80 text-zinc-800 dark:text-zinc-200 px-3 py-1.5 rounded-lg shadow-md text-sm font-medium group-hover:scale-105 transition-transform origin-left">Hutang Pembelian</span>
                    </a>
                    @endcan

                    @canany(['finance.receivables.view', 'finance.dashboard.view', 'sales.payment.validate'])
                    <a href="{{ route('finance.receivables') }}" wire:navigate class="flex items-center gap-3 group transition-transform duration-300 hover:translate-x-2">
                        <div class="flex items-center justify-center w-10 h-10 bg-white dark:bg-zinc-800 rounded-full shadow-lg text-zinc-500 relative group-hover:bg-zinc-100 dark:group-hover:bg-zinc-700 transition-colors">
                            <flux:icon.currency-dollar class="w-4 h-4" />
                            <livewire:layout.sidebar-badge type="finance_receivables"  :wire:key="($badgePrefix ?? 'float') . '-item-15'" />
                        </div>
                        <span class="bg-white/95 dark:bg-zinc-800/95 border border-zinc-200/80 dark:border-zinc-700/80 text-zinc-800 dark:text-zinc-200 px-3 py-1.5 rounded-lg shadow-md text-sm font-medium group-hover:scale-105 transition-transform origin-left">Piutang Penjualan</span>
                    </a>
                    @endcanany

                    @canany(['finance.receivables.view', 'finance.dashboard.view'])
                    <a href="{{ route('finance.other-receivables') }}" wire:navigate class="flex items-center gap-3 group transition-transform duration-300 hover:translate-x-2">
                        <div class="flex items-center justify-center w-10 h-10 bg-white dark:bg-zinc-800 rounded-full shadow-lg text-zinc-500 relative group-hover:bg-zinc-100 dark:group-hover:bg-zinc-700 transition-colors">
                            <flux:icon.identification class="w-4 h-4" />
                        </div>
                        <span class="bg-white/95 dark:bg-zinc-800/95 border border-zinc-200/80 dark:border-zinc-700/80 text-zinc-800 dark:text-zinc-200 px-3 py-1.5 rounded-lg shadow-md text-sm font-medium group-hover:scale-105 transition-transform origin-left">Piutang Lainnya</span>
                    </a>
                    @endcanany
                    
                    @if(is_area_delegated('finance'))
                    @can('finance.transfers.view')
                    <a href="{{ route('finance.transfers') }}" wire:navigate class="flex items-center gap-3 group transition-transform duration-300 hover:translate-x-2">
                        <div class="flex items-center justify-center w-10 h-10 bg-white dark:bg-zinc-800 rounded-full shadow-lg text-zinc-500 relative group-hover:bg-zinc-100 dark:group-hover:bg-zinc-700 transition-colors">
                            <flux:icon.arrows-right-left class="w-4 h-4" />
                            <livewire:layout.sidebar-badge type="finance_transfer"  :wire:key="($badgePrefix ?? 'float') . '-item-16'" />
                        </div>
                        <span class="bg-white/95 dark:bg-zinc-800/95 border border-zinc-200/80 dark:border-zinc-700/80 text-zinc-800 dark:text-zinc-200 px-3 py-1.5 rounded-lg shadow-md text-sm font-medium group-hover:scale-105 transition-transform origin-left">Mutasi Internal</span>
                    </a>
                    @endcan
                    @endif

                    @canany(['finance.transfers.view', 'finance.inbox.view'])
                    <div class="flex items-center gap-3 w-full opacity-70 mb-1 mt-2 pointer-events-none">
                        <div class="w-10 flex justify-center"><div class="w-1.5 h-1.5 rounded-full bg-zinc-400 dark:bg-zinc-600"></div></div>
                        <span class="text-[10px] font-bold text-zinc-500 dark:text-zinc-400 uppercase tracking-widest">Operasional</span>
                    </div>
                    @endcanany

                    @can('finance.dashboard.view')
                    <a href="{{ route('finance.dashboard') }}" wire:navigate class="flex items-center gap-3 group transition-transform duration-300 hover:translate-x-2">
                        <div class="flex items-center justify-center w-10 h-10 bg-white dark:bg-zinc-800 rounded-full shadow-lg text-zinc-500 group-hover:bg-zinc-100 dark:group-hover:bg-zinc-700 transition-colors">
                            <flux:icon.banknotes class="w-4 h-4" />
                        </div>
                        <span class="bg-white/95 dark:bg-zinc-800/95 border border-zinc-200/80 dark:border-zinc-700/80 text-zinc-800 dark:text-zinc-200 px-3 py-1.5 rounded-lg shadow-md text-sm font-medium group-hover:scale-105 transition-transform origin-left">Dashboard Keuangan</span>
                    </a>
                    @endcan
                    
                    @canany(['finance.dashboard.view'])
                    <div class="flex items-center gap-3 w-full opacity-70 mb-1 mt-2 pointer-events-none">
                        <div class="w-10 flex justify-center"><div class="w-1.5 h-1.5 rounded-full bg-zinc-400 dark:bg-zinc-600"></div></div>
                        <span class="text-[10px] font-bold text-zinc-500 dark:text-zinc-400 uppercase tracking-widest">Dashboard & Mutasi</span>
                    </div>
                    @endcanany

                </div>
                {{-- SETTINGS SUBMENU --}}
                <div x-show="open && activeMenu === 'settings'"
                     x-bind:class="submenuInteractive ? '' : 'pointer-events-none'"
                     x-transition:enter="transition ease-out duration-300 transform delay-75"
                     x-transition:enter-start="opacity-0 translate-y-4 scale-95"
                     x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                     x-transition:leave="transition-none"
                     class="flex flex-col-reverse gap-3 items-start max-h-[calc(100vh-10rem)]  custom-scrollbar px-6 -mx-6">
{{-- Logout --}}
                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <button type="submit" class="flex items-center gap-3 group w-full text-left">
                            <div class="flex items-center justify-center w-10 h-10 bg-red-100 dark:bg-red-900/40 border border-red-200 dark:border-red-800 rounded-full shadow-lg text-red-600 group-hover:bg-red-200 dark:group-hover:bg-red-900/60 transition-colors">
                                <flux:icon.arrow-right-start-on-rectangle class="w-4 h-4" />
                            </div>
                            <span class="bg-white/95 dark:bg-zinc-800/95 border border-zinc-200/80 dark:border-zinc-700/80 text-zinc-800 dark:text-zinc-200 px-3 py-1.5 rounded-lg shadow-md text-sm font-medium text-red-600">Logout</span>
                        </button>
                    </form>
                    <div class="flex items-center gap-3 w-full opacity-70 mb-1 mt-2 pointer-events-none">
                        <div class="w-10 flex justify-center"><div class="w-1.5 h-1.5 rounded-full bg-zinc-400 dark:bg-zinc-600"></div></div>
                        <span class="text-[10px] font-bold text-zinc-500 dark:text-zinc-400 uppercase tracking-widest">Sesi</span>
                    </div>
                    @can('settings.view')
                    <a href="{{ route('settings.index') }}" wire:navigate class="flex items-center gap-3 group transition-transform duration-300 hover:translate-x-2">
                        <div class="flex items-center justify-center w-10 h-10 bg-white dark:bg-zinc-800 rounded-full shadow-lg text-zinc-600 group-hover:bg-zinc-100 dark:group-hover:bg-zinc-700 transition-colors">
                            <flux:icon.cog-6-tooth class="w-4 h-4" />
                        </div>
                        <span class="bg-white/95 dark:bg-zinc-800/95 border border-zinc-200/80 dark:border-zinc-700/80 text-zinc-800 dark:text-zinc-200 px-3 py-1.5 rounded-lg shadow-md text-sm font-medium group-hover:scale-105 transition-transform origin-left">Pengaturan Aplikasi</span>
                    </a>
                    
                    <div class="flex items-center gap-3 w-full opacity-70 mb-1 mt-2 pointer-events-none">
                        <div class="w-10 flex justify-center"><div class="w-1.5 h-1.5 rounded-full bg-zinc-400 dark:bg-zinc-600"></div></div>
                        <span class="text-[10px] font-bold text-zinc-500 dark:text-zinc-400 uppercase tracking-widest">Sistem</span>
                    </div>
                    @endcan

                </div>
                {{-- Notification Bell (Rides to Top) --}}
                <div class="z-10 transition-all duration-500 transform" x-bind:class="[
                    (open || isIdle) ? 'opacity-0 scale-50 pointer-events-none translate-y-4' : 'opacity-100 scale-100',
                    isNotifOpen ? 'translate-y-[58px] -translate-x-1' : 'translate-y-0 translate-x-0'
                ]">
                    <livewire:layout.floating-notification-bell  :wire:key="($badgePrefix ?? 'float') . '-item-17'" />
                </div>
            </div>
            {{-- Mobile Submenu Back Pill (Thumb Zone) --}}
            <div x-show="open && activeMenu && !['main', 'dashboard', 'workspaces'].includes(activeMenu)" x-transition.opacity.duration.200ms class="md:hidden mb-6 flex items-center">
                <button type="button" @click.stop.prevent="setActiveMenu(null)" class="flex items-center gap-2 text-zinc-700 dark:text-zinc-200 bg-white/95 dark:bg-zinc-800/95 backdrop-blur-md px-4 py-2 rounded-full shadow-lg border border-zinc-200 dark:border-zinc-700 active:scale-95 transition-transform touch-manipulation">
                    <flux:icon.arrow-left class="w-4 h-4" />
                    <span class="text-sm font-semibold">Kembali</span>
                </button>
            </div>
            {{-- Main Toggle Button (Hamburger / Close) --}}
            <div class="flex items-center gap-4 transition-all duration-500 transform origin-left" x-bind:class="isNotifOpen ? 'opacity-0 scale-75 pointer-events-none' : 'opacity-100 scale-100'">
                @php
                    $fabIconPath = \Illuminate\Support\Facades\Cache::rememberForever('setting_pwa_icon', function () {
                        if (!\Illuminate\Support\Facades\Schema::hasTable('settings')) return null;
                        return \App\Models\Setting::where('key', 'pwa_icon')->value('value');
                    });
                    $fabIconUrl = $fabIconPath ? \Illuminate\Support\Facades\Storage::url($fabIconPath) : null;
                    $fabAppName = \Illuminate\Support\Facades\Cache::rememberForever('setting_pwa_name', function () {
                        if (!\Illuminate\Support\Facades\Schema::hasTable('settings')) return config('app.name', 'Menu');
                        return \App\Models\Setting::where('key', 'pwa_name')->value('value') ?? 'Menu';
                    });
                @endphp
                <button @click.stop="open = !open; if(!open) setTimeout(() => activeMenu = null, 300); else activeMenu = null; clearIdle(); startIdleTimer();"
                        :aria-expanded="open.toString()"
                        aria-label="Menu Navigasi Utama"
                        class="relative touch-manipulation bg-accent hover:bg-accent-hover text-[var(--color-accent-foreground)] shadow-xl flex items-center justify-center transition-all duration-500 focus:outline-none z-20 group/fab hover:opacity-100"
                        :class="isIdle && !open ? 'w-12 h-12 lg:w-14 lg:h-14 rounded-2xl shadow-md border border-accent/40 bg-accent/85 opacity-70' : 'w-12 h-12 lg:w-16 lg:h-16 rounded-full hover:scale-105 opacity-100 grayscale-0'"
                        title="{{ $fabAppName }}">
                    
                    {{-- PWA Icon sebagai background --}}
                    @if($fabIconUrl)
                        <div class="absolute inset-0 pointer-events-none overflow-hidden transition-all duration-500" :class="isIdle && !open ? 'rounded-2xl' : 'rounded-full'">
                            <img x-show="!open" src="{{ $fabIconUrl }}" alt="{{ $fabAppName }}" class="absolute inset-0 w-full h-full object-cover select-none scale-110 blur-[1px] brightness-75 transition-all duration-500" :class="isIdle ? 'opacity-80' : 'opacity-100'" />
                            {{-- Overlay agar icon hamburger tetap terbaca --}}
                            <div x-show="!open" class="absolute inset-0 transition-all duration-500" :class="isIdle ? 'bg-zinc-950/35' : 'bg-zinc-950/50'"></div>
                        </div>
                    @endif

                    {{-- Badge saat normal (Kiri atas) --}}
                    <div x-show="!open && !isIdle" x-transition.opacity.duration.300ms class="absolute inset-0 pointer-events-none">
                        <livewire:layout.sidebar-badge type="total_all" positionClass="-left-2 -top-1.5"  :wire:key="($badgePrefix ?? 'float') . '-item-18'" />
                    </div>

                    {{-- Badge saat idle (Kanan atas, agar tidak terpotong tepi layar) --}}
                    <div x-show="!open && isIdle" x-transition.opacity.duration.300ms class="absolute inset-0 pointer-events-none">
                        <livewire:layout.sidebar-badge type="total_all" positionClass="-right-1 -top-1"  :wire:key="($badgePrefix ?? 'float') . '-item-19'" />
                    </div>

                    <flux:icon.bars-3 class="absolute transition-all duration-500 drop-shadow text-[var(--color-accent-foreground)]" 
                                      x-bind:class="[
                                          open ? 'opacity-0 rotate-90 scale-50' : 'opacity-100 rotate-0 scale-100',
                                          'w-5 h-5 lg:w-6 lg:h-6'
                                      ]" />
                    <flux:icon.x-mark class="absolute transition-all duration-500 drop-shadow text-[var(--color-accent-foreground)]" 
                                      x-bind:class="[
                                          open ? 'opacity-100 rotate-0 scale-100' : 'opacity-0 -rotate-90 scale-50',
                                          'w-5 h-5 lg:w-6 lg:h-6'
                                      ]" />
                </button>
                {{-- Global Utility Buttons (Grouped by function) --}}
                <div class="flex items-center gap-2 lg:gap-3 transition-all duration-300 transform origin-left" 
                     x-bind:class="open ? 'opacity-100 translate-x-0 scale-100' : 'opacity-0 -translate-x-8 scale-75 pointer-events-none'">
                     
                    {{-- Group 1: Komunikasi & Eksternal --}}
                    <div class="flex items-center bg-white/70 dark:bg-zinc-800/70 backdrop-blur-md border border-zinc-200/80 dark:border-zinc-700/80 rounded-full shadow-lg p-1.5 gap-1">
                        {{-- Chat Shortcut --}}
                        <a href="{{ route('chat.index') }}" wire:navigate
                                class="w-9 h-9 lg:w-10 lg:h-10 flex items-center justify-center rounded-full hover:bg-[#00a884]/10 dark:hover:bg-[#00a884]/20 text-[#00a884] transition-colors"
                                title="Buka WhatsApp">
                            <flux:icon.chat-bubble-left-right class="w-4 h-4 lg:w-5 lg:h-5" />
                        </a>
    
                        {{-- PWA Install Button --}}
                        <button type="button"
                                x-data="{ deferredPrompt: null, showInstall: false }"
                                @beforeinstallprompt.window="
                                    $event.preventDefault();
                                    deferredPrompt = $event;
                                    showInstall = true;
                                "
                                @appinstalled.window="showInstall = false"
                                x-show="showInstall"
                                x-cloak
                                @click="
                                    if (deferredPrompt) {
                                        deferredPrompt.prompt();
                                        deferredPrompt.userChoice.then((choiceResult) => {
                                            if (choiceResult.outcome === 'accepted') {
                                                showInstall = false;
                                            }
                                            deferredPrompt = null;
                                        });
                                    }
                                "
                                class="w-9 h-9 lg:w-10 lg:h-10 flex items-center justify-center rounded-full hover:bg-emerald-500/10 dark:hover:bg-emerald-500/20 text-emerald-600 transition-colors"
                                title="Install Aplikasi (PWA)">
                            <flux:icon.arrow-down-tray class="w-4 h-4 lg:w-5 lg:h-5" />
                        </button>
                    </div>

                    {{-- Group 2: Edukasi & Konten --}}
                    <div class="flex items-center bg-white/70 dark:bg-zinc-800/70 backdrop-blur-md border border-zinc-200/80 dark:border-zinc-700/80 rounded-full shadow-lg p-1.5 gap-1">
                        {{-- Documentation Shortcut --}}
                        <a href="{{ route('docs.index') }}" wire:navigate
                                class="w-9 h-9 lg:w-10 lg:h-10 flex items-center justify-center rounded-full hover:bg-zinc-100 dark:hover:bg-zinc-700 text-zinc-600 dark:text-zinc-300 transition-colors"
                                title="Buka Dokumentasi Sistem">
                            <flux:icon.book-open class="w-4 h-4 lg:w-5 lg:h-5" />
                        </a>
    
                        {{-- CMS (Artikel) Shortcut --}}
                        @can('cms.posts.view')
                        <a href="{{ route('cms.posts.index') }}" wire:navigate
                                class="w-9 h-9 lg:w-10 lg:h-10 flex items-center justify-center rounded-full hover:bg-zinc-100 dark:hover:bg-zinc-700 text-zinc-600 dark:text-zinc-300 transition-colors"
                                title="Kelola Artikel & Berita (CMS)">
                            <flux:icon.newspaper class="w-4 h-4 lg:w-5 lg:h-5" />
                        </a>
                        @endcan
                    </div>

                    {{-- Group 3: Tampilan --}}
                    <div class="flex items-center bg-white/70 dark:bg-zinc-800/70 backdrop-blur-md border border-zinc-200/80 dark:border-zinc-700/80 rounded-full shadow-lg p-1.5 gap-1">
                        {{-- Quick Switch to Android Grid Mode --}}
                        <button type="button"
                                x-data="{ switching: false }"
                                x-on:click="
                                    if (switching) return;
                                    switching = true;
                                    fetch('{{ route('settings.layout-mode') }}', {
                                        method: 'POST',
                                        headers: {
                                            'Content-Type': 'application/json',
                                            'Accept': 'application/json',
                                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                                        },
                                        body: JSON.stringify({ mode: 'floating_grid' })
                                    }).then((res) => {
                                        if (res.ok) window.top.location.reload();
                                        else switching = false;
                                    }).catch(() => { switching = false; });
                                "
                                class="w-9 h-9 lg:w-10 lg:h-10 flex items-center justify-center rounded-full hover:bg-accent/10 text-zinc-600 dark:text-zinc-300 hover:text-accent-content transition-colors"
                                title="Ganti ke Menu Grid Android">
                            <flux:icon.device-phone-mobile class="w-4 h-4 lg:w-5 lg:h-5" />
                        </button>

                        {{-- Theme Toggle --}}
                        <button type="button" 
                                x-on:click="
                                    let newTheme = $flux.dark ? 'light' : 'dark';
                                    if (document.startViewTransition) {
                                        document.startViewTransition(() => $flux.appearance = newTheme);
                                    } else {
                                        $flux.appearance = newTheme;
                                    }
                                "
                                class="w-9 h-9 lg:w-10 lg:h-10 flex items-center justify-center rounded-full hover:bg-zinc-100 dark:hover:bg-zinc-700 text-zinc-600 dark:text-zinc-300 transition-colors"
                                title="Ganti Tema">
                            <flux:icon.moon x-show="!$flux.dark" class="w-4 h-4 lg:w-5 lg:h-5" />
                            <flux:icon.sun x-cloak x-show="$flux.dark" class="w-4 h-4 lg:w-5 lg:h-5" />
                        </button>
                        
                        {{-- Fullscreen Toggle --}}
                        <button type="button"
                                x-data="{ isFullscreen: false }"
                                x-on:fullscreenchange.document="isFullscreen = !!document.fullscreenElement"
                                x-on:click="document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen()"
                                class="w-9 h-9 lg:w-10 lg:h-10 flex items-center justify-center rounded-full hover:bg-zinc-100 dark:hover:bg-zinc-700 text-zinc-600 dark:text-zinc-300 transition-colors"
                                title="Layar Penuh">
                            <flux:icon.arrows-pointing-out x-show="!isFullscreen" class="w-4 h-4 lg:w-5 lg:h-5" />
                            <flux:icon.arrows-pointing-in x-cloak x-show="isFullscreen" class="w-4 h-4 lg:w-5 lg:h-5" />
                        </button>
                    </div>
                </div>
            </div>
        </div>
            </div>
        </div>
