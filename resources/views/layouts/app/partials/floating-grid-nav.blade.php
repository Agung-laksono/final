@php
    $groupedItems = \App\Services\NavigationService::getGrouped();
    $user = auth()->user();

    $filterVisibleItems = function (string $section) use ($groupedItems, $user): \Illuminate\Support\Collection {
        return collect($groupedItems[$section] ?? [])
            ->filter(function ($item) use ($user) {
                $routeExists = \Illuminate\Support\Facades\Route::has($item['route_name']);
                $hasPerm = empty($item['permission']) || ($user && $user->can($item['permission']));
                $visibleInMode = \App\Services\NavigationService::isRouteVisibleInCurrentMode($item['route_name']);

                return $routeExists && $hasPerm && $visibleInMode;
            })
            ->values();
    };

    $folders = [];

    $inventoryItems = $filterVisibleItems('INVENTORY');
    if ($user && $user->can('inventory.view') && $inventoryItems->isNotEmpty()) {
        $folders['inventory'] = [
            'key' => 'inventory',
            'label' => 'Inventory Gudang',
            'short_label' => 'Inventory',
            'icon' => 'cube',
            'badge_type' => 'module_inventory',
            'tone' => 'amber',
            'items' => $inventoryItems,
        ];
    }

    $purchaseItems = $filterVisibleItems('PEMBELIAN');
    if ($user && $user->can('purchase.dashboard.view') && $purchaseItems->isNotEmpty()) {
        $folders['purchase'] = [
            'key' => 'purchase',
            'label' => 'Pembelian',
            'short_label' => 'Pembelian',
            'icon' => 'shopping-cart',
            'badge_type' => 'module_purchase',
            'tone' => 'sky',
            'items' => $purchaseItems,
        ];
    }

    $productionItems = $filterVisibleItems('PRODUKSI');
    if (is_production_enabled() && $user && $user->can('production.dashboard.view') && $productionItems->isNotEmpty()) {
        $folders['production'] = [
            'key' => 'production',
            'label' => 'Produksi',
            'short_label' => 'Produksi',
            'icon' => 'wrench-screwdriver',
            'badge_type' => 'module_production',
            'tone' => 'purple',
            'items' => $productionItems,
        ];
    }

    $salesItems = $filterVisibleItems('PENJUALAN');
    if ($user && $user->can('sales.dashboard.view') && $salesItems->isNotEmpty()) {
        $folders['sales'] = [
            'key' => 'sales',
            'label' => 'Penjualan',
            'short_label' => 'Penjualan',
            'icon' => 'calculator',
            'badge_type' => 'module_sales',
            'tone' => 'emerald',
            'items' => $salesItems,
        ];
    }

    $financeItems = $filterVisibleItems('KEUANGAN');
    if ($user && $user->canAny(['finance.dashboard.view', 'finance.inbox.view']) && $financeItems->isNotEmpty()) {
        $folders['finance'] = [
            'key' => 'finance',
            'label' => 'Keuangan',
            'short_label' => 'Keuangan',
            'icon' => 'banknotes',
            'badge_type' => 'module_finance',
            'tone' => 'blue',
            'items' => $financeItems,
        ];
    }

    $otherItems = $filterVisibleItems('LAINNYA')
        ->reject(fn ($item) => $item['route_name'] === 'dashboard')
        ->values();

    $availableCategories = array_values(array_merge(['root'], array_keys($folders), ['system']));

    $categoryPaths = [];
    foreach ($folders as $folderKey => $folder) {
        $categoryPaths[$folderKey] = $folder['items']
            ->map(fn ($item) => parse_url(route($item['route_name']), PHP_URL_PATH))
            ->filter()
            ->values()
            ->all();
    }
    $systemPaths = $otherItems
        ->map(fn ($item) => parse_url(route($item['route_name']), PHP_URL_PATH))
        ->filter()
        ->values()
        ->all();
    if (\Illuminate\Support\Facades\Route::has('appearance.edit')) {
        $systemPaths[] = parse_url(route('appearance.edit'), PHP_URL_PATH);
    }
    $categoryPaths['system'] = array_values(array_unique($systemPaths));

    $allKnownPaths = collect($categoryPaths)->flatten(1);
    if ($user && $user->can('dashboard.main.view') && \Illuminate\Support\Facades\Route::has('dashboard')) {
        $allKnownPaths->push(parse_url(route('dashboard'), PHP_URL_PATH));
    }
    if (config('modules_statuses.Workspace', true) && \Illuminate\Support\Facades\Route::has('workspaces.index')) {
        $allKnownPaths->push(parse_url(route('workspaces.index'), PHP_URL_PATH));
    }
    if (\Illuminate\Support\Facades\Route::has('chat.index')) {
        $allKnownPaths->push(parse_url(route('chat.index'), PHP_URL_PATH));
    }
    if (\Illuminate\Support\Facades\Route::has('docs.index')) {
        $allKnownPaths->push(parse_url(route('docs.index'), PHP_URL_PATH));
    }
    $allKnownPaths = $allKnownPaths->filter()->unique()->values()->all();

    $categoryCounts = collect($folders)->mapWithKeys(fn ($f, $k) => [$k => $f['items']->count() . ' menu'])->all();
    $rootCount = count($folders)
        + (($user && $user->can('dashboard.main.view')) ? 1 : 0)
        + ((config('modules_statuses.Workspace', true) && \Illuminate\Support\Facades\Route::has('workspaces.index')) ? 1 : 0)
        + (\Illuminate\Support\Facades\Route::has('chat.index') ? 1 : 0)
        + 1;
    $categoryCounts['root'] = $rootCount . ' aplikasi';
    $categoryCounts['system'] = 'Pengaturan & utilitas';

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

<div x-data="{
        open: false,
        isNotifOpen: false,
        isIdle: false,
        idleTimer: null,
        touchIdleTimer: null,
        activeCategory: 'root',
        currentPath: window.location.pathname,
        storageKey: 'floating_grid_nav_state_{{ auth()->id() ?? 'guest' }}',
        availableCategories: @js($availableCategories),
        categoryPaths: @js($categoryPaths),
        allKnownPaths: @js($allKnownPaths),
        categoryTitles: @js(array_merge(['root' => 'Menu Utama', 'system' => 'Akun & Sistem'], collect($folders)->mapWithKeys(fn ($f, $k) => [$k => $f['label']])->all())),
        categorySubtitles: @js($categoryCounts),

        supportsHover() {
            return typeof window !== 'undefined' && window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches;
        },
        readSavedCategory() {
            try {
                const saved = localStorage.getItem(this.storageKey);
                if (saved && this.availableCategories.includes(saved)) {
                    return saved;
                }
            } catch (e) {}
            return 'root';
        },
        saveCategory(category) {
            const safeCategory = this.availableCategories.includes(category) ? category : 'root';
            this.activeCategory = safeCategory;
            try {
                localStorage.setItem(this.storageKey, safeCategory);
            } catch (e) {}
        },
        enterCategory(category) {
            this.saveCategory(category);
        },
        goBackOrExit() {
            if (this.activeCategory !== 'root') {
                this.saveCategory('root');
            } else {
                this.close();
            }
        },
        selectItem(category) {
            this.saveCategory(category);
            this.open = false;
        },
        toggleMenu() {
            this.clearIdle();
            if (this.open) {
                this.open = false;
            } else {
                this.activeCategory = this.readSavedCategory();
                this.currentPath = window.location.pathname;
                this.open = true;
            }
            this.startIdleTimer();
        },
        close() {
            this.open = false;
        },
        get bestActivePath() {
            const current = this.currentPath || '/';
            if (this.allKnownPaths.includes(current)) {
                return current;
            }
            let best = null;
            for (const p of this.allKnownPaths) {
                if (!p || p === '/' || p === '/dashboard') continue;
                if (current.startsWith(p + '/')) {
                    if (!best || p.length > best.length) {
                        best = p;
                    }
                }
            }
            return best;
        },
        isPathActive(path) {
            if (!path) return false;
            return this.bestActivePath === path;
        },
        isCategoryActive(category) {
            const paths = this.categoryPaths[category] || [];
            const active = this.bestActivePath;
            return active ? paths.includes(active) : false;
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
            this.activeCategory = this.readSavedCategory();
            this.startIdleTimer();
            this.$watch('open', (value) => {
                if (value) {
                    this.clearIdle();
                } else {
                    this.startIdleTimer();
                }
            });
        }
    }"
    @keydown.escape.window="if (open) close()"
    x-on:livewire:navigated.window="currentPath = window.location.pathname; open = false;"
    @notifs-toggled.window="isNotifOpen = $event.detail; if (isNotifOpen) open = false;"
    @ai-chat-opened.window="open = false"
    @notification-received.window="clearIdle(); startIdleTimer()"
    x-effect="if (open && window.innerWidth < 1024) { document.documentElement.classList.add('overflow-hidden'); } else { document.documentElement.classList.remove('overflow-hidden'); }"
    class="relative z-[900]"
    x-cloak>

    <style>
        .android-grid-panel,
        .android-grid-panel a,
        .android-grid-panel button {
            touch-action: manipulation;
            -webkit-tap-highlight-color: transparent;
        }
        .android-grid-scroll::-webkit-scrollbar { display: none; }
        .android-grid-scroll { -ms-overflow-style: none; scrollbar-width: none; }
    </style>

    {{-- Backdrop Blur --}}
    <div x-show="open"
         x-transition.opacity.duration.250ms
         class="fixed inset-0 bg-zinc-950/45 dark:bg-zinc-950/75 backdrop-blur-md z-[9998]"
         @click="close()"></div>

    {{-- Android Grid Panel: Fullscreen on HP & Tablet (< lg), Fixed-Height Modal on PC (>= lg) --}}
    <div x-show="open"
         x-transition:enter="transition ease-out duration-250 transform"
         x-transition:enter-start="opacity-0 translate-y-4 lg:scale-95"
         x-transition:enter-end="opacity-100 translate-y-0 lg:scale-100"
         x-transition:leave="transition ease-in duration-150 transform"
         x-transition:leave-start="opacity-100 translate-y-0 lg:scale-100"
         x-transition:leave-end="opacity-0 translate-y-3 lg:scale-95"
         @click.stop
         class="android-grid-panel fixed inset-0 z-[10000] w-full h-dvh flex flex-col bg-zinc-100/95 dark:bg-zinc-950/95 backdrop-blur-2xl pt-[env(safe-area-inset-top)] lg:inset-auto lg:bottom-[104px] lg:left-8 lg:w-[640px] xl:w-[700px] lg:max-w-[calc(100vw-4rem)] lg:h-[520px] xl:h-[560px] lg:max-h-[calc(100vh-8rem)] lg:pt-0 lg:rounded-3xl lg:bg-zinc-50/95 lg:dark:bg-zinc-900/95 lg:border lg:border-zinc-200/80 lg:dark:border-zinc-700/80 lg:shadow-[0_24px_60px_rgba(0,0,0,0.28)] overflow-hidden select-none">

        {{-- Top Header --}}
        <div class="relative z-30 flex items-start lg:items-center justify-between gap-3 px-5 pt-6 pb-3 lg:px-6 lg:py-4 lg:border-b lg:border-zinc-200/70 lg:dark:border-zinc-800/80 lg:bg-white/70 lg:dark:bg-zinc-950/40 shrink-0">
            <div class="flex items-center gap-3 min-w-0">
                {{-- PC Left Arrow Button (top-left of modal) --}}
                <button type="button"
                        @click="goBackOrExit()"
                        :title="activeCategory === 'root' ? 'Keluar dari menu' : 'Kembali ke menu utama'"
                        :aria-label="activeCategory === 'root' ? 'Keluar dari menu' : 'Kembali ke menu utama'"
                        class="hidden lg:flex w-9 h-9 rounded-xl bg-white dark:bg-zinc-800 border border-zinc-200/90 dark:border-zinc-700/90 items-center justify-center text-zinc-700 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-700 active:scale-90 transition-all shadow-xs shrink-0">
                    <flux:icon.arrow-left class="w-4 h-4" />
                </button>
                <div class="min-w-0">
                    <div class="flex items-center gap-1.5 text-[11px] font-medium text-zinc-500 dark:text-zinc-400 lg:hidden mb-1">
                        <span :class="activeCategory === 'root' ? 'text-accent-content font-semibold' : ''">Menu Utama</span>
                        <template x-if="activeCategory !== 'root'">
                            <span class="inline-flex items-center gap-1.5">
                                <flux:icon.chevron-right class="w-3 h-3 text-zinc-400" />
                                <span class="text-accent-content font-semibold truncate" x-text="categoryTitles[activeCategory]"></span>
                            </span>
                        </template>
                    </div>
                    <div class="text-2xl lg:text-base font-bold tracking-tight text-zinc-900 dark:text-zinc-50 truncate" x-text="categoryTitles[activeCategory] || 'Menu Utama'"></div>
                    <div class="text-xs text-zinc-500 dark:text-zinc-400 truncate mt-0.5" x-text="categorySubtitles[activeCategory] || ''"></div>
                </div>
            </div>

            {{-- Header Right: Quick Global Utilities (Docs, Dark/Light, Fullscreen) + Close --}}
            <div class="flex items-center gap-2 shrink-0">
                <div class="flex items-center gap-0.5 p-1 rounded-2xl bg-white/80 dark:bg-zinc-800/80 border border-zinc-200/80 dark:border-zinc-700/80 shadow-2xs">
                    {{-- Dokumentasi --}}
                    @if(\Illuminate\Support\Facades\Route::has('docs.index'))
                    @php $docsPath = parse_url(route('docs.index'), PHP_URL_PATH); @endphp
                    <a href="{{ route('docs.index') }}"
                       wire:navigate
                       @click="open = false"
                       title="Dokumentasi Sistem"
                       aria-label="Dokumentasi Sistem"
                       class="w-8 h-8 rounded-xl flex items-center justify-center transition-all active:scale-90"
                       :class="isPathActive('{{ $docsPath }}') ? 'bg-accent/15 text-accent-content' : 'text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-700/80'">
                        <flux:icon.book-open class="w-4 h-4" />
                    </a>
                    @endif

                    {{-- Theme Selector (Light / Dark / System) --}}
                    <div x-data="{
                            themeOpen: false,
                            setTheme(mode) {
                                if (document.startViewTransition) {
                                    document.startViewTransition(() => $flux.appearance = mode);
                                } else {
                                    $flux.appearance = mode;
                                }
                                this.themeOpen = false;
                            }
                         }"
                         @click.outside="themeOpen = false"
                         class="relative">
                        <button type="button"
                                @click.stop="themeOpen = !themeOpen"
                                :aria-expanded="themeOpen.toString()"
                                title="Pilih Tema: Terang, Gelap, atau Sistem"
                                aria-label="Pilih Tema Aplikasi"
                                class="w-8 h-8 rounded-xl flex items-center justify-center text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-700/80 transition-all active:scale-90"
                                :class="themeOpen ? 'bg-zinc-100 dark:bg-zinc-700/80' : ''">
                            <flux:icon.sun x-show="$flux.appearance === 'light'" class="w-4 h-4 text-amber-500" />
                            <flux:icon.moon x-cloak x-show="$flux.appearance === 'dark'" class="w-4 h-4 text-indigo-400" />
                            <flux:icon.computer-desktop x-cloak x-show="!['light', 'dark'].includes($flux.appearance)" class="w-4 h-4 text-accent-content" />
                        </button>

                        <div x-show="themeOpen"
                             x-transition.origin.top.right.duration.150ms
                             x-cloak
                             @click.stop
                             class="absolute right-0 mt-2 w-40 rounded-2xl bg-white dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 shadow-xl p-1.5 space-y-0.5 z-50">
                            <button type="button"
                                    @click="setTheme('light')"
                                    class="w-full flex items-center justify-between gap-2 px-2.5 py-2 rounded-xl text-xs font-medium transition-colors"
                                    :class="$flux.appearance === 'light' ? 'bg-accent/15 text-accent-content font-semibold' : 'text-zinc-700 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-700/70'">
                                <span class="flex items-center gap-2">
                                    <flux:icon.sun class="w-4 h-4 text-amber-500" />
                                    <span>Terang</span>
                                </span>
                                <flux:icon.check x-show="$flux.appearance === 'light'" class="w-3.5 h-3.5" />
                            </button>
                            <button type="button"
                                    @click="setTheme('dark')"
                                    class="w-full flex items-center justify-between gap-2 px-2.5 py-2 rounded-xl text-xs font-medium transition-colors"
                                    :class="$flux.appearance === 'dark' ? 'bg-accent/15 text-accent-content font-semibold' : 'text-zinc-700 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-700/70'">
                                <span class="flex items-center gap-2">
                                    <flux:icon.moon class="w-4 h-4 text-indigo-400" />
                                    <span>Gelap</span>
                                </span>
                                <flux:icon.check x-show="$flux.appearance === 'dark'" class="w-3.5 h-3.5" />
                            </button>
                            <button type="button"
                                    @click="setTheme('system')"
                                    class="w-full flex items-center justify-between gap-2 px-2.5 py-2 rounded-xl text-xs font-medium transition-colors"
                                    :class="!['light', 'dark'].includes($flux.appearance) ? 'bg-accent/15 text-accent-content font-semibold' : 'text-zinc-700 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-700/70'">
                                <span class="flex items-center gap-2">
                                    <flux:icon.computer-desktop class="w-4 h-4" />
                                    <span>Sistem</span>
                                </span>
                                <flux:icon.check x-show="!['light', 'dark'].includes($flux.appearance)" class="w-3.5 h-3.5" />
                            </button>
                        </div>
                    </div>

                    {{-- Fullscreen Toggle --}}
                    <button type="button"
                            x-data="{ isFullscreen: false }"
                            x-on:fullscreenchange.document="isFullscreen = !!document.fullscreenElement"
                            x-on:click="document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen()"
                            :title="isFullscreen ? 'Keluar Layar Penuh' : 'Layar Penuh'"
                            aria-label="Layar Penuh"
                            class="w-8 h-8 rounded-xl flex items-center justify-center text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-700/80 transition-all active:scale-90">
                        <flux:icon.arrows-pointing-out x-show="!isFullscreen" class="w-4 h-4" />
                        <flux:icon.arrows-pointing-in x-cloak x-show="isFullscreen" class="w-4 h-4 text-accent-content" />
                    </button>
                </div>

                {{-- Close Button --}}
                <button type="button"
                        @click="close()"
                        title="Tutup menu"
                        aria-label="Tutup menu"
                        class="w-10 h-10 lg:w-9 lg:h-9 rounded-xl bg-white/80 dark:bg-zinc-800/80 border border-zinc-200/80 dark:border-zinc-700/80 flex items-center justify-center text-zinc-500 dark:text-zinc-400 hover:text-zinc-800 dark:hover:text-zinc-100 hover:bg-zinc-200/60 dark:hover:bg-zinc-700 active:scale-90 transition-all shadow-2xs shrink-0">
                    <flux:icon.x-mark class="w-4 h-4" />
                </button>
            </div>
        </div>

        {{-- Scrollable Body (Grounded lower-middle card on HP/Tablet, direct modal body on PC) --}}
        <div class="flex-1 overflow-y-auto android-grid-scroll px-4 pb-4 lg:p-6 flex flex-col">
            <div class="mt-auto mb-1 lg:my-0 w-full rounded-3xl bg-white/85 dark:bg-zinc-900/85 border border-zinc-200/70 dark:border-zinc-800/80 shadow-xs p-4 sm:p-5 lg:p-0 lg:bg-transparent lg:dark:bg-transparent lg:border-0 lg:shadow-none lg:rounded-none">

                {{-- LEVEL 1: ROOT GRID --}}
                <div x-show="activeCategory === 'root'"
                     x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0 -translate-x-3"
                     x-transition:enter-end="opacity-100 translate-x-0"
                     class="grid grid-cols-4 sm:grid-cols-4 md:grid-cols-5 lg:grid-cols-4 xl:grid-cols-5 gap-x-2 gap-y-3 sm:gap-x-3 sm:gap-y-4 lg:gap-x-4 lg:gap-y-4">

                    {{-- Dashboard Utama (Direct App) --}}
                    @can('dashboard.main.view')
                    @php $dashboardPath = parse_url(route('dashboard'), PHP_URL_PATH); @endphp
                    <a href="{{ route('dashboard') }}"
                       wire:navigate
                       @click="selectItem('root')"
                       :data-active="isPathActive('{{ $dashboardPath }}') ? 'true' : 'false'"
                       class="flex flex-col items-center gap-1.5 sm:gap-2 py-2 px-1 rounded-2xl transition-colors group group/tile data-[active=true]:bg-accent/12 dark:data-[active=true]:bg-accent/15">
                        <div class="relative rounded-[18px] sm:rounded-[20px] transition-transform duration-200 group-hover:scale-105 group-active:scale-95"
                             :class="isPathActive('{{ $dashboardPath }}') ? 'ring-2 ring-accent ring-offset-2 ring-offset-white dark:ring-offset-zinc-900' : ''">
                            <x-nav.android-app-icon name="dashboard" variant="solid" fallback-icon="home" class="group-hover:shadow-lg" />
                        </div>
                        <span class="text-[11px] sm:text-xs font-medium text-center leading-[1.25] line-clamp-2 max-w-[76px] sm:max-w-[92px] text-zinc-700 dark:text-zinc-200 group-data-[active=true]/tile:text-accent-content group-data-[active=true]/tile:font-bold">Dashboard</span>
                    </a>
                    @endcan

                    {{-- Workspaces (Direct App) --}}
                    @if(config('modules_statuses.Workspace', true) && \Illuminate\Support\Facades\Route::has('workspaces.index'))
                    @php $workspacePath = parse_url(route('workspaces.index'), PHP_URL_PATH); @endphp
                    <a href="{{ route('workspaces.index') }}"
                       wire:navigate
                       @click="selectItem('root')"
                       :data-active="isPathActive('{{ $workspacePath }}') ? 'true' : 'false'"
                       class="flex flex-col items-center gap-1.5 sm:gap-2 py-2 px-1 rounded-2xl transition-colors group group/tile data-[active=true]:bg-accent/12 dark:data-[active=true]:bg-accent/15">
                        <div class="relative rounded-[18px] sm:rounded-[20px] transition-transform duration-200 group-hover:scale-105 group-active:scale-95"
                             :class="isPathActive('{{ $workspacePath }}') ? 'ring-2 ring-accent ring-offset-2 ring-offset-white dark:ring-offset-zinc-900' : ''">
                            <x-nav.android-app-icon name="workspaces" variant="solid" fallback-icon="rectangle-group" class="group-hover:shadow-lg" />
                        </div>
                        <span class="text-[11px] sm:text-xs font-medium text-center leading-[1.25] line-clamp-2 max-w-[76px] sm:max-w-[92px] text-zinc-700 dark:text-zinc-200 group-data-[active=true]/tile:text-accent-content group-data-[active=true]/tile:font-bold">Workspaces</span>
                    </a>
                    @endif

                    {{-- Module Folders (Level 1 -> Level 2) --}}
                    @foreach($folders as $folderKey => $folder)
                    <button type="button"
                            @click="enterCategory('{{ $folderKey }}')"
                            :data-active="isCategoryActive('{{ $folderKey }}') ? 'true' : 'false'"
                            class="flex flex-col items-center gap-1.5 sm:gap-2 py-2 px-1 rounded-2xl transition-colors group group/tile data-[active=true]:bg-accent/12 dark:data-[active=true]:bg-accent/15 focus:outline-none">
                        <div class="relative rounded-[18px] sm:rounded-[20px] transition-transform duration-200 group-hover:scale-105 group-active:scale-95"
                             :class="isCategoryActive('{{ $folderKey }}') ? 'ring-2 ring-accent ring-offset-2 ring-offset-white dark:ring-offset-zinc-900' : ''">
                            <x-nav.android-app-icon :name="'folder.' . $folderKey" variant="solid" :fallback-icon="$folder['icon']" class="group-hover:shadow-lg" />
                            <livewire:layout.sidebar-badge :type="$folder['badge_type']" positionClass="-right-1.5 -top-1.5" :wire:key="'float-grid-folder-' . $folderKey" />
                            <span class="absolute -bottom-0.5 -right-0.5 w-4 h-4 sm:w-5 sm:h-5 rounded-md sm:rounded-lg bg-white dark:bg-zinc-900 border border-zinc-200/90 dark:border-zinc-700 flex items-center justify-center text-zinc-600 dark:text-zinc-300 shadow-xs">
                                <flux:icon.chevron-right class="w-2.5 h-2.5 sm:w-3 sm:h-3" />
                            </span>
                        </div>
                        <span class="text-[11px] sm:text-xs font-medium text-center leading-[1.25] line-clamp-2 max-w-[76px] sm:max-w-[92px] text-zinc-700 dark:text-zinc-200 group-data-[active=true]/tile:text-accent-content group-data-[active=true]/tile:font-bold">{{ $folder['short_label'] }}</span>
                    </button>
                    @endforeach

                    {{-- Komunikasi / Chat WhatsApp (Direct App) --}}
                    @if(\Illuminate\Support\Facades\Route::has('chat.index'))
                    @php $chatPath = parse_url(route('chat.index'), PHP_URL_PATH); @endphp
                    <a href="{{ route('chat.index') }}"
                       wire:navigate
                       @click="selectItem('root')"
                       :data-active="isPathActive('{{ $chatPath }}') ? 'true' : 'false'"
                       class="flex flex-col items-center gap-1.5 sm:gap-2 py-2 px-1 rounded-2xl transition-colors group group/tile data-[active=true]:bg-accent/12 dark:data-[active=true]:bg-accent/15">
                        <div class="relative rounded-[18px] sm:rounded-[20px] transition-transform duration-200 group-hover:scale-105 group-active:scale-95"
                             :class="isPathActive('{{ $chatPath }}') ? 'ring-2 ring-accent ring-offset-2 ring-offset-white dark:ring-offset-zinc-900' : ''">
                            <x-nav.android-app-icon name="chat.index" variant="solid" fallback-icon="chat-bubble-left-right" class="group-hover:shadow-lg" />
                        </div>
                        <span class="text-[11px] sm:text-xs font-medium text-center leading-[1.25] line-clamp-2 max-w-[76px] sm:max-w-[92px] text-zinc-700 dark:text-zinc-200 group-data-[active=true]/tile:text-accent-content group-data-[active=true]/tile:font-bold">WhatsApp</span>
                    </a>
                    @endif

                    {{-- Sistem & Akun (Folder -> Level 2) --}}
                    <button type="button"
                            @click="enterCategory('system')"
                            :data-active="isCategoryActive('system') ? 'true' : 'false'"
                            class="flex flex-col items-center gap-1.5 sm:gap-2 py-2 px-1 rounded-2xl transition-colors group group/tile data-[active=true]:bg-accent/12 dark:data-[active=true]:bg-accent/15 focus:outline-none">
                        <div class="relative rounded-[18px] sm:rounded-[20px] transition-transform duration-200 group-hover:scale-105 group-active:scale-95"
                             :class="isCategoryActive('system') ? 'ring-2 ring-accent ring-offset-2 ring-offset-white dark:ring-offset-zinc-900' : ''">
                            <div class="relative w-14 h-14 sm:w-16 sm:h-16 rounded-[18px] sm:rounded-[20px] overflow-hidden flex items-center justify-center bg-gradient-to-br from-slate-600 to-slate-700 shadow-md shadow-slate-500/20 ring-1 ring-inset ring-white/25 group-hover:shadow-lg transition-all duration-200">
                                <flux:avatar :src="auth()->user()->avatarUrl()" :initials="auth()->user()->initials()" class="relative z-10 w-9 h-9 sm:w-11 sm:h-11 !rounded-xl sm:!rounded-2xl overflow-hidden object-cover ring-2 ring-white/80" />
                            </div>
                            <span class="absolute -bottom-0.5 -right-0.5 w-4 h-4 sm:w-5 sm:h-5 rounded-md sm:rounded-lg bg-white dark:bg-zinc-900 border border-zinc-200/90 dark:border-zinc-700 flex items-center justify-center text-zinc-600 dark:text-zinc-300 shadow-xs">
                                <flux:icon.chevron-right class="w-2.5 h-2.5 sm:w-3 sm:h-3" />
                            </span>
                        </div>
                        <span class="text-[11px] sm:text-xs font-medium text-center leading-[1.25] line-clamp-2 max-w-[76px] sm:max-w-[92px] text-zinc-700 dark:text-zinc-200 group-data-[active=true]/tile:text-accent-content group-data-[active=true]/tile:font-bold">Akun & Sistem</span>
                    </button>
                </div>

                {{-- LEVEL 2: MODULE SUBMENU GRIDS (Cohesive Module Palette on Elevated Squircles) --}}
                @foreach($folders as $folderKey => $folder)
                <div x-show="activeCategory === '{{ $folderKey }}'"
                     x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0 translate-x-3"
                     x-transition:enter-end="opacity-100 translate-x-0"
                     class="grid grid-cols-4 sm:grid-cols-4 md:grid-cols-5 lg:grid-cols-4 xl:grid-cols-5 gap-x-2 gap-y-3 sm:gap-x-3 sm:gap-y-4 lg:gap-x-4 lg:gap-y-4">
                    @foreach($folder['items'] as $item)
                    @php $itemPath = parse_url(route($item['route_name']), PHP_URL_PATH); @endphp
                    <a href="{{ route($item['route_name']) }}"
                       wire:navigate
                       @click="selectItem('{{ $folderKey }}')"
                       :data-active="isPathActive('{{ $itemPath }}') ? 'true' : 'false'"
                       class="flex flex-col items-center gap-1.5 sm:gap-2 py-2 px-1 rounded-2xl transition-colors group group/tile data-[active=true]:bg-accent/12 dark:data-[active=true]:bg-accent/15">
                        <div class="relative rounded-[18px] sm:rounded-[20px] transition-transform duration-200 group-hover:scale-105 group-active:scale-95"
                             :class="isPathActive('{{ $itemPath }}') ? 'ring-2 ring-accent/50 ring-offset-2 ring-offset-white dark:ring-offset-zinc-900' : ''">
                            <x-nav.android-app-icon
                                :name="$item['route_name']"
                                variant="tile"
                                :tone="$folder['tone']"
                                :fallback-icon="$item['icon']"
                                :icon-type="$item['icon_type'] ?? 'flux'"
                                :image-path="$item['image_path'] ?? null"
                                class="group-hover:shadow-md" />

                            @if(!empty($item['badge_type']))
                                <livewire:layout.sidebar-badge :type="$item['badge_type']" positionClass="-right-1.5 -top-1.5" :wire:key="'float-grid-item-' . $folderKey . '-' . $loop->index" />
                            @endif
                        </div>
                        <span class="text-[11px] sm:text-xs font-medium text-center leading-[1.25] line-clamp-2 max-w-[76px] sm:max-w-[92px] text-zinc-700 dark:text-zinc-200 group-data-[active=true]/tile:text-accent-content group-data-[active=true]/tile:font-bold">{{ __($item['label']) }}</span>
                    </a>
                    @endforeach
                </div>
                @endforeach

                {{-- LEVEL 2: SISTEM & AKUN --}}
                <div x-show="activeCategory === 'system'"
                     x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0 translate-x-3"
                     x-transition:enter-end="opacity-100 translate-x-0"
                     class="space-y-5">

                    {{-- User Info Card --}}
                    <div class="flex items-center gap-3 p-3 rounded-2xl bg-zinc-50 dark:bg-zinc-800/60 border border-zinc-200/70 dark:border-zinc-700/60">
                        <flux:avatar :src="auth()->user()->avatarUrl()" :initials="auth()->user()->initials()" class="w-10 h-10 !rounded-xl overflow-hidden object-cover shrink-0" />
                        <div class="min-w-0 flex-1">
                            <div class="text-sm font-semibold text-zinc-900 dark:text-zinc-100 truncate">{{ auth()->user()->name }}</div>
                            <div class="text-xs text-zinc-500 dark:text-zinc-400 truncate">{{ auth()->user()->email }}</div>
                        </div>
                    </div>

                    <div class="grid grid-cols-4 sm:grid-cols-4 md:grid-cols-5 lg:grid-cols-4 xl:grid-cols-5 gap-x-2 gap-y-3 sm:gap-x-3 sm:gap-y-4 lg:gap-x-4 lg:gap-y-4">
                        @foreach($otherItems as $item)
                        @php $itemPath = parse_url(route($item['route_name']), PHP_URL_PATH); @endphp
                        <a href="{{ route($item['route_name']) }}"
                           wire:navigate
                           @click="selectItem('system')"
                           :data-active="isPathActive('{{ $itemPath }}') ? 'true' : 'false'"
                           class="flex flex-col items-center gap-1.5 sm:gap-2 py-2 px-1 rounded-2xl transition-colors group group/tile data-[active=true]:bg-accent/12 dark:data-[active=true]:bg-accent/15">
                            <div class="relative rounded-[18px] sm:rounded-[20px] transition-transform duration-200 group-hover:scale-105 group-active:scale-95"
                                 :class="isPathActive('{{ $itemPath }}') ? 'ring-2 ring-accent/50 ring-offset-2 ring-offset-white dark:ring-offset-zinc-900' : ''">
                                <x-nav.android-app-icon
                                    :name="$item['route_name']"
                                    variant="tile"
                                    :tone="$item['route_name'] === 'cms.posts.index' ? 'sky' : 'slate'"
                                    :fallback-icon="$item['icon']"
                                    :icon-type="$item['icon_type'] ?? 'flux'"
                                    :image-path="$item['image_path'] ?? null"
                                    class="group-hover:shadow-md" />
                            </div>
                            <span class="text-[11px] sm:text-xs font-medium text-center leading-[1.25] line-clamp-2 max-w-[76px] sm:max-w-[92px] text-zinc-700 dark:text-zinc-200 group-data-[active=true]/tile:text-accent-content group-data-[active=true]/tile:font-bold">{{ __($item['label']) }}</span>
                        </a>
                        @endforeach

                        @if(\Illuminate\Support\Facades\Route::has('appearance.edit'))
                        @php $appearancePath = parse_url(route('appearance.edit'), PHP_URL_PATH); @endphp
                        <a href="{{ route('appearance.edit') }}"
                           wire:navigate
                           @click="selectItem('system')"
                           :data-active="isPathActive('{{ $appearancePath }}') ? 'true' : 'false'"
                           class="flex flex-col items-center gap-1.5 sm:gap-2 py-2 px-1 rounded-2xl transition-colors group group/tile data-[active=true]:bg-accent/12 dark:data-[active=true]:bg-accent/15">
                            <div class="relative rounded-[18px] sm:rounded-[20px] transition-transform duration-200 group-hover:scale-105 group-active:scale-95"
                                 :class="isPathActive('{{ $appearancePath }}') ? 'ring-2 ring-accent/50 ring-offset-2 ring-offset-white dark:ring-offset-zinc-900' : ''">
                                <x-nav.android-app-icon name="appearance.edit" variant="tile" tone="purple" fallback-icon="paint-brush" class="group-hover:shadow-md" />
                            </div>
                            <span class="text-[11px] sm:text-xs font-medium text-center leading-[1.25] line-clamp-2 max-w-[76px] sm:max-w-[92px] text-zinc-700 dark:text-zinc-200 group-data-[active=true]/tile:text-accent-content group-data-[active=true]/tile:font-bold">Tampilan</span>
                        </a>
                        @endif

                        <button type="button"
                                x-data="{ deferredPrompt: null, showInstall: false }"
                                @beforeinstallprompt.window="$event.preventDefault(); deferredPrompt = $event; showInstall = true;"
                                @appinstalled.window="showInstall = false"
                                x-show="showInstall"
                                x-cloak
                                @click="
                                    if (deferredPrompt) {
                                        deferredPrompt.prompt();
                                        deferredPrompt.userChoice.then((choiceResult) => {
                                            if (choiceResult.outcome === 'accepted') showInstall = false;
                                            deferredPrompt = null;
                                        });
                                    }
                                "
                                class="flex flex-col items-center gap-1.5 sm:gap-2 group focus:outline-none">
                            <div class="relative rounded-[18px] sm:rounded-[20px] transition-transform duration-200 group-hover:scale-105 group-active:scale-95">
                                <x-nav.android-app-icon name="system.install" variant="tile" tone="emerald" fallback-icon="arrow-down-tray" class="group-hover:shadow-md" />
                            </div>
                            <span class="text-[11px] sm:text-xs font-medium text-center text-zinc-700 dark:text-zinc-200 leading-[1.25] max-w-[76px] sm:max-w-[92px]">Install App</span>
                        </button>

                        <form method="POST" action="{{ route('logout') }}" class="m-0">
                            @csrf
                            <button type="submit"
                                    @click="localStorage.removeItem(storageKey)"
                                    class="w-full flex flex-col items-center gap-1.5 sm:gap-2 group focus:outline-none">
                                <div class="relative rounded-[18px] sm:rounded-[20px] transition-transform duration-200 group-hover:scale-105 group-active:scale-95">
                                    <x-nav.android-app-icon name="system.logout" variant="tile" tone="rose" fallback-icon="arrow-right-start-on-rectangle" class="group-hover:shadow-md" />
                                </div>
                                <span class="text-[11px] sm:text-xs font-medium text-center text-rose-600 dark:text-rose-400 leading-[1.25] max-w-[76px] sm:max-w-[92px]">Keluar</span>
                            </button>
                        </form>
                    </div>
                </div>

            </div>
        </div>

        {{-- Mobile & Tablet Bottom Bar: Calm Glass Pill with Left Arrow Back/Exit in Thumb Zone --}}
        <div class="lg:hidden px-5 pt-3 pb-[max(1rem,env(safe-area-inset-bottom))] border-t border-zinc-200/70 dark:border-zinc-800/80 bg-white/85 dark:bg-zinc-900/85 backdrop-blur-xl flex items-center justify-between shrink-0">
            <button type="button"
                    @click="goBackOrExit()"
                    :aria-label="activeCategory === 'root' ? 'Keluar dari menu' : 'Kembali ke menu utama'"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-2xl bg-zinc-100 dark:bg-zinc-800 border border-zinc-200/80 dark:border-zinc-700/80 text-zinc-800 dark:text-zinc-100 hover:bg-zinc-200/70 dark:hover:bg-zinc-700 text-sm font-semibold shadow-2xs active:scale-95 transition-all">
                <flux:icon.arrow-left class="w-4 h-4" />
                <span x-text="activeCategory === 'root' ? 'Keluar' : 'Kembali'"></span>
            </button>

            {{-- Level Indicator Dots --}}
            <div class="flex items-center gap-1.5 pr-1" aria-hidden="true">
                <span class="h-2 rounded-full transition-all duration-200"
                      :class="activeCategory === 'root' ? 'w-5 bg-accent' : 'w-2 bg-zinc-300 dark:bg-zinc-700'"></span>
                <span class="h-2 rounded-full transition-all duration-200"
                      :class="activeCategory !== 'root' ? 'w-5 bg-accent' : 'w-2 bg-zinc-300 dark:bg-zinc-700'"></span>
            </div>
        </div>
    </div>

    {{-- Bottom-left Floating Trigger & Notification Bell (hidden on < lg when fullscreen drawer is open) --}}
    <div class="fixed pointer-events-none print:hidden transition-all duration-500 ease-in-out"
         :class="[
            isIdle && !open ? 'bottom-1 left-1' : 'bottom-2 lg:bottom-6 left-3 lg:left-8',
            open ? 'hidden lg:block z-[10001]' : 'block z-[900]'
         ]"
         @mouseenter="if (supportsHover()) clearIdle()"
         @mouseleave="if (supportsHover()) startIdleTimer()"
         @touchstart.passive="clearIdle(); touchIdleTimer = setTimeout(() => startIdleTimer(), 3000)">

        <div class="pointer-events-auto relative">
            {{-- Notification Bell (Rides above FAB when menu closed) --}}
            <div class="mb-2.5 z-10 transition-all duration-500 transform"
                 :class="[
                    (open || isIdle) ? 'opacity-0 scale-50 pointer-events-none translate-y-4' : 'opacity-100 scale-100',
                    isNotifOpen ? 'translate-y-[58px] -translate-x-1' : 'translate-y-0 translate-x-0'
                 ]">
                <livewire:layout.floating-notification-bell :wire:key="'float-grid-notif-bell'" />
            </div>

            {{-- Main Toggle FAB --}}
            <div class="flex items-center gap-3 transition-all duration-500 transform origin-left"
                 :class="isNotifOpen ? 'opacity-0 scale-75 pointer-events-none' : 'opacity-100 scale-100'">
                <button type="button"
                        @click.stop="toggleMenu()"
                        :aria-expanded="open.toString()"
                        aria-label="Menu Navigasi Grid"
                        class="relative touch-manipulation bg-accent hover:bg-accent-hover text-[var(--color-accent-foreground)] shadow-xl flex items-center justify-center transition-all duration-500 focus:outline-none z-20 hover:opacity-100"
                        :class="isIdle && !open ? 'w-12 h-12 lg:w-14 lg:h-14 rounded-2xl shadow-md border border-accent/40 bg-accent/85 opacity-70' : 'w-12 h-12 lg:w-16 lg:h-16 rounded-full hover:scale-105 opacity-100'"
                        title="{{ $fabAppName }}">

                    @if($fabIconUrl)
                        <div class="absolute inset-0 pointer-events-none overflow-hidden transition-all duration-500" :class="isIdle && !open ? 'rounded-2xl' : 'rounded-full'">
                            <img x-show="!open" src="{{ $fabIconUrl }}" alt="{{ $fabAppName }}" class="absolute inset-0 w-full h-full object-cover select-none scale-110 blur-[1px] brightness-75 transition-all duration-500" :class="isIdle ? 'opacity-80' : 'opacity-100'" />
                            <div x-show="!open" class="absolute inset-0 transition-all duration-500" :class="isIdle ? 'bg-zinc-950/35' : 'bg-zinc-950/50'"></div>
                        </div>
                    @endif

                    <div x-show="!open && !isIdle" x-transition.opacity.duration.300ms class="absolute inset-0 pointer-events-none">
                        <livewire:layout.sidebar-badge type="total_all" positionClass="-left-2 -top-1.5" :wire:key="'float-grid-total-normal'" />
                    </div>

                    <div x-show="!open && isIdle" x-transition.opacity.duration.300ms class="absolute inset-0 pointer-events-none">
                        <livewire:layout.sidebar-badge type="total_all" positionClass="-right-1 -top-1" :wire:key="'float-grid-total-idle'" />
                    </div>

                    <flux:icon.squares-2x2 class="absolute transition-all duration-300 drop-shadow text-[var(--color-accent-foreground)]"
                                           x-bind:class="[
                                               open ? 'opacity-0 rotate-90 scale-50' : 'opacity-100 rotate-0 scale-100',
                                               'w-5 h-5 lg:w-6 lg:h-6'
                                           ]" />
                    <flux:icon.x-mark class="absolute transition-all duration-300 drop-shadow text-[var(--color-accent-foreground)]"
                                      x-bind:class="[
                                          open ? 'opacity-100 rotate-0 scale-100' : 'opacity-0 -rotate-90 scale-50',
                                          'w-5 h-5 lg:w-6 lg:h-6'
                                      ]" />
                </button>
            </div>
        </div>
    </div>
</div>
