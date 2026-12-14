<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800" data-layout-mode="sidebar">
    @include('layouts.app.global-loader')

        @php
            $navGroups = \App\Services\NavigationService::getGrouped();
            $sectionOrder = ['INVENTORY','PEMBELIAN','PRODUKSI','PENJUALAN','KOMUNIKASI','KEUANGAN'];
            $sectionPermissions = [
                'INVENTORY'   => 'inventory.view',
                'PEMBELIAN'   => 'purchase.dashboard.view',
                'PRODUKSI'    => 'production.dashboard.view',
                'PENJUALAN'   => 'sales.dashboard.view',
                'KOMUNIKASI'  => null,
                'KEUANGAN'    => 'finance.dashboard.view',
            ];
            $badgeItems = [
                'inventory.transfers'    => 'inventory_transfer',
                'inventory.requests'     => 'inventory_request',
                'purchase.queues.kanban' => 'purchase_queue',
                'purchase.orders.kanban' => 'purchase_order',
                'production.orders'      => 'production_order',
                'sales.orders.index'     => 'sales_order',
                'finance.receivables'    => 'finance_receivables',
                'finance.payables'       => 'finance_payables',
                'finance.inbox'          => 'finance_inbox',
                'finance.transfers'      => 'finance_transfer',
            ];

            $mainModules = [
                'INVENTORY' => [
                    'label' => 'Inventory',
                    'icon' => 'archive-box',
                    'permission' => 'inventory.view',
                    'badge' => 'module_inventory',
                    'preferred_route' => 'inventory.items',
                    'fallback' => 'inventory.items',
                ],
                'PEMBELIAN' => [
                    'label' => 'Pembelian',
                    'icon' => 'shopping-cart',
                    'permission' => 'purchase.dashboard.view',
                    'badge' => 'module_purchase',
                    'preferred_route' => 'purchase.orders.kanban',
                    'fallback' => 'purchase.orders.kanban',
                ],
                'PRODUKSI' => [
                    'label' => 'Produksi',
                    'icon' => 'wrench-screwdriver',
                    'permission' => 'production.dashboard.view',
                    'badge' => 'module_production',
                    'preferred_route' => 'production.orders',
                    'fallback' => 'production.orders',
                ],
                'PENJUALAN' => [
                    'label' => 'Penjualan',
                    'icon' => 'calculator',
                    'permission' => 'sales.dashboard.view',
                    'badge' => 'module_sales',
                    'preferred_route' => 'sales.orders.index',
                    'fallback' => 'sales.orders.index',
                ],
                'KOMUNIKASI' => [
                    'label' => 'Komunikasi',
                    'icon' => 'chat-bubble-left-right',
                    'permission' => null,
                    'badge' => null,
                    'fallback' => 'chat.index',
                ],
                'KEUANGAN' => [
                    'label' => 'Keuangan',
                    'icon' => 'banknotes',
                    'permission' => 'finance.dashboard.view',
                    'badge' => 'module_finance',
                    'fallback' => 'finance.dashboard',
                ],
            ];

            // Resolve dynamic URL for each main module to preferred route or first accessible & mode-visible route
            foreach ($mainModules as $mKey => &$mod) {
                $targetUrl = '#';
                $groupItems = collect($navGroups[$mKey] ?? []);
                $preferredRoute = $mod['preferred_route'] ?? null;

                if ($preferredRoute && \Illuminate\Support\Facades\Route::has($preferredRoute)) {
                    $preferredItem = $groupItems->firstWhere('route_name', $preferredRoute);
                    $preferredPerm = $preferredItem['permission'] ?? null;
                    $hasPreferredPerm = ! $preferredPerm || auth()->user()?->can($preferredPerm);
                    $preferredVisible = \App\Services\NavigationService::isRouteVisibleInCurrentMode($preferredRoute);

                    if ($hasPreferredPerm && $preferredVisible) {
                        $targetUrl = route($preferredRoute);
                    }
                }

                if ($targetUrl === '#' && $groupItems->isNotEmpty()) {
                    foreach ($groupItems as $nItem) {
                        $routeName = $nItem['route_name'] ?? '';
                        $perm = $nItem['permission'] ?? null;
                        if ($routeName && \Illuminate\Support\Facades\Route::has($routeName)) {
                            $hasPerm = ! $perm || auth()->user()?->can($perm);
                            $visibleInMode = \App\Services\NavigationService::isRouteVisibleInCurrentMode($routeName);
                            if ($hasPerm && $visibleInMode) {
                                $targetUrl = route($routeName);
                                break;
                            }
                        }
                    }
                }

                if ($targetUrl === '#' && \Illuminate\Support\Facades\Route::has($mod['fallback'])) {
                    $targetUrl = route($mod['fallback']);
                }
                $mod['url'] = $targetUrl;
            }
            unset($mod);

            $isRouteCurrent = fn (string $name): bool => request()->routeIs($name)
                || (str_contains($name, '.') && request()->routeIs($name . '.*'));

            // Determine currently active section
            $activeSection = null;
            if (request()->routeIs('dashboard')) {
                $activeSection = 'DASHBOARD';
            } elseif (request()->routeIs('workspaces.*')) {
                $activeSection = 'WORKSPACES';
            } elseif (request()->routeIs('inventory.*') || request()->routeIs('inventory')) {
                $activeSection = 'INVENTORY';
            } elseif (request()->routeIs('purchase.*')) {
                $activeSection = 'PEMBELIAN';
            } elseif (request()->routeIs('production.*')) {
                $activeSection = 'PRODUKSI';
            } elseif (request()->routeIs('sales.*')) {
                $activeSection = 'PENJUALAN';
            } elseif (request()->routeIs('chat.*')) {
                $activeSection = 'KOMUNIKASI';
            } elseif (request()->routeIs('finance.*')) {
                $activeSection = 'KEUANGAN';
            } elseif (request()->routeIs('settings.*') || request()->routeIs('profile.*') || request()->routeIs('security.*') || request()->routeIs('appearance.*') || request()->routeIs('cms.*')) {
                $activeSection = 'LAINNYA';
            } else {
                foreach ($navGroups as $sec => $items) {
                    foreach ($items as $item) {
                        $routeName = $item['route_name'] ?? '';
                        if ($routeName && $isRouteCurrent($routeName)) {
                            $activeSection = $sec;
                            break 2;
                        }
                    }
                }
            }
            $activeSection = $activeSection ?? 'DASHBOARD';

            // Helper builder untuk menyusun daftar sub-menu suatu modul sesuai izin & mode usaha
            $settingsTabs = [
                ['label' => 'Profil', 'route' => 'profile.edit', 'icon' => 'user', 'perm' => 'profile.view', 'sub_group' => 'Akun'],
                ['label' => 'Tampilan', 'route' => 'appearance.edit', 'icon' => 'swatch', 'perm' => null, 'sub_group' => 'Akun'],
                ['label' => 'Keamanan', 'route' => 'security.edit', 'icon' => 'shield-check', 'perm' => null, 'sub_group' => 'Akun'],
                ['label' => 'Artikel & Berita', 'route' => 'cms.posts.index', 'icon' => 'newspaper', 'perm' => 'cms.posts.view', 'sub_group' => 'Konten & Tim'],
                ['label' => 'Pengguna', 'route' => 'settings.users', 'icon' => 'users', 'perm' => 'users.view', 'sub_group' => 'Konten & Tim'],
                ['label' => 'Mode & Workflow', 'route' => 'settings.workflow', 'icon' => 'adjustments-horizontal', 'role' => 'Super Admin', 'sub_group' => 'Sistem'],
                ['label' => 'Integrasi', 'route' => 'settings.integrations', 'icon' => 'cpu-chip', 'role' => 'Super Admin', 'sub_group' => 'Sistem'],
                ['label' => 'Navigasi', 'route' => 'settings.navigation', 'icon' => 'bars-3', 'role' => 'Super Admin', 'sub_group' => 'Sistem'],
                ['label' => 'PWA', 'route' => 'settings.pwa', 'icon' => 'device-phone-mobile', 'role' => 'Super Admin', 'sub_group' => 'Sistem'],
                ['label' => 'Sistem', 'route' => 'settings.system', 'icon' => 'server-stack', 'role' => 'Super Admin', 'sub_group' => 'Sistem'],
            ];

            $hiddenHeaderCreateRoutes = ['purchase.orders.create', 'sales.orders.create'];
            $headerParentActiveAliases = [
                'purchase.orders.kanban' => ['purchase.orders.*'],
                'sales.orders.index' => ['sales.orders.*'],
            ];

            $moduleSubmenus = [];
            foreach ($mainModules as $mKey => $mod) {
                $itemsList = [];
                if (isset($navGroups[$mKey])) {
                    foreach ($navGroups[$mKey] as $item) {
                        $routeName = $item['route_name'] ?? '';
                        if (in_array($routeName, $hiddenHeaderCreateRoutes, true)) {
                            continue;
                        }
                        $perm = $item['permission'] ?? null;
                        if ($routeName && \Illuminate\Support\Facades\Route::has($routeName)) {
                            $hasPerm = ! $perm || auth()->user()?->can($perm);
                            $visibleInMode = \App\Services\NavigationService::isRouteVisibleInCurrentMode($routeName);
                            if ($hasPerm && $visibleInMode) {
                                $isCurrent = $isRouteCurrent($routeName)
                                    || (! empty($headerParentActiveAliases[$routeName]) && request()->routeIs(...$headerParentActiveAliases[$routeName]));
                                $itemsList[] = [
                                    'label' => $item['label'] ?? '',
                                    'url' => route($routeName),
                                    'icon' => $item['icon'] ?? null,
                                    'icon_type' => $item['icon_type'] ?? 'flux',
                                    'image_path' => $item['image_path'] ?? null,
                                    'sub_group' => $item['sub_group'] ?? null,
                                    'badge' => $badgeItems[$routeName] ?? null,
                                    'is_current' => $isCurrent,
                                ];
                            }
                        }
                    }
                }
                $moduleSubmenus[$mKey] = $itemsList;
            }

            // Build Sub-menu items for Desktop Header
            $headerSubmenus = [];
            if ($activeSection === 'LAINNYA') {
                foreach ($settingsTabs as $st) {
                    if (\Illuminate\Support\Facades\Route::has($st['route'])) {
                        $canAccess = true;
                        if (! empty($st['perm']) && ! auth()->user()?->can($st['perm'])) {
                            $canAccess = false;
                        }
                        if (! empty($st['role']) && ! auth()->user()?->hasRole($st['role'])) {
                            $canAccess = false;
                        }
                        if ($canAccess) {
                            $headerSubmenus[] = [
                                'label' => $st['label'],
                                'url' => route($st['route']),
                                'icon' => $st['icon'],
                                'icon_type' => 'flux',
                                'image_path' => null,
                                'sub_group' => $st['sub_group'] ?? null,
                                'badge' => null,
                                'is_current' => $isRouteCurrent($st['route']),
                            ];
                        }
                    }
                }
            } elseif ($activeSection === 'WORKSPACES') {
                if (\Illuminate\Support\Facades\Route::has('workspaces.index')) {
                    $headerSubmenus[] = [
                        'label' => 'Boards',
                        'url' => route('workspaces.index'),
                        'icon' => 'rectangle-group',
                        'icon_type' => 'flux',
                        'image_path' => null,
                        'badge' => null,
                        'is_current' => request()->routeIs('workspaces.*'),
                    ];
                }
            } elseif ($activeSection === 'DASHBOARD') {
                if (\Illuminate\Support\Facades\Route::has('dashboard')) {
                    $headerSubmenus[] = [
                        'label' => 'Ringkasan Utama',
                        'url' => route('dashboard'),
                        'icon' => 'home',
                        'icon_type' => 'flux',
                        'image_path' => null,
                        'badge' => null,
                        'is_current' => request()->routeIs('dashboard'),
                    ];
                }
            } elseif (isset($moduleSubmenus[$activeSection])) {
                $headerSubmenus = $moduleSubmenus[$activeSection];
            }
        @endphp

        {{-- SIDEBAR: MENU UTAMA (Tablet Horisontal & Desktop >= 1024px) --}}
        <flux:sidebar sticky collapsible class="max-lg:hidden! border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 transition-all duration-300 ease-in-out z-30">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" :href="route('dashboard')" wire:navigate />
                <flux:sidebar.collapse />
            </flux:sidebar.header>

            {{-- Daftar Menu Utama --}}
            <flux:sidebar.nav>
                {{-- Dashboard --}}
                <flux:sidebar.item
                    :href="route('dashboard')"
                    :current="$activeSection === 'DASHBOARD'"
                    icon="home"
                    wire:navigate
                    class="transition-transform duration-200 hover:translate-x-1"
                >
                    {{ __('Dashboard') }}
                </flux:sidebar.item>

                {{-- Modul Utama ERP --}}
                @foreach($mainModules as $modKey => $mod)
                    @if($modKey === 'KOMUNIKASI')
                        @continue
                    @endif
                    @if($modKey === 'PRODUKSI' && !is_production_enabled())
                        @continue
                    @endif
                    @if(!$mod['permission'] || auth()->user()?->can($mod['permission']))
                    <flux:sidebar.item
                        :href="$mod['url']"
                        :current="$activeSection === $modKey"
                        wire:navigate
                        class="transition-transform duration-200 hover:translate-x-1"
                    >
                        <x-slot:icon>
                            <div class="relative">
                                <flux:icon :icon="$mod['icon']" class="size-4 [[data-flux-sidebar-item]:hover_&]:text-current!" />
                                @if(!empty($mod['badge']))
                                    <livewire:layout.sidebar-badge :type="$mod['badge']" />
                                @endif
                            </div>
                        </x-slot:icon>
                        {{ __($mod['label']) }}
                    </flux:sidebar.item>
                    @endif
                @endforeach
            </flux:sidebar.nav>

            <flux:spacer />

            {{-- Bottom Utilities --}}
            <flux:sidebar.nav>
                @if(config('modules_statuses.Workspace', true) && \Illuminate\Support\Facades\Route::has('workspaces.index'))
                <flux:sidebar.item
                    :href="route('workspaces.index')"
                    :current="$activeSection === 'WORKSPACES'"
                    icon="rectangle-group"
                    tooltip="Boards"
                    wire:navigate
                >
                    <span>{{ __('Boards') }}</span>
                </flux:sidebar.item>
                @endif

                @if(isset($mainModules['KOMUNIKASI']) && ($mainModules['KOMUNIKASI']['url'] ?? '#') !== '#')
                <flux:sidebar.item
                    :href="$mainModules['KOMUNIKASI']['url']"
                    :current="$activeSection === 'KOMUNIKASI'"
                    icon="chat-bubble-left-right"
                    tooltip="Komunikasi"
                    wire:navigate
                >
                    <span>{{ __($mainModules['KOMUNIKASI']['label']) }}</span>
                </flux:sidebar.item>
                @endif

                @if(\Illuminate\Support\Facades\Route::has('docs.index'))
                <flux:sidebar.item
                    :href="route('docs.index')"
                    :current="request()->routeIs('docs.*')"
                    icon="book-open"
                    tooltip="Dokumentasi Sistem"
                    wire:navigate
                >
                    <span>{{ __('Dokumentasi') }}</span>
                </flux:sidebar.item>
                @endif

                @can('cms.posts.view')
                @if(\Illuminate\Support\Facades\Route::has('cms.posts.index'))
                <flux:sidebar.item
                    :href="route('cms.posts.index')"
                    :current="request()->routeIs('cms.*')"
                    icon="newspaper"
                    tooltip="Artikel & Pengumuman"
                    wire:navigate
                >
                    <span>{{ __('Pengumuman') }}</span>
                </flux:sidebar.item>
                @endif
                @endcan

                <flux:sidebar.item
                    class="cursor-pointer text-indigo-600 dark:text-indigo-400 font-medium"
                    tooltip="Install Aplikasi"
                    x-data="{ deferredPrompt: null, showInstall: false }"
                    @beforeinstallprompt.window="
                        $event.preventDefault();
                        deferredPrompt = $event;
                        showInstall = true;
                    "
                    @appinstalled.window="showInstall = false"
                    x-show="showInstall"
                    x-cloak
                    x-on:click="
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
                >
                    <x-slot:icon>
                        <flux:icon.arrow-down-tray class="size-4 [[data-flux-sidebar-item]:hover_&]:text-current!" />
                    </x-slot:icon>
                    <span>{{ __('Install Aplikasi') }}</span>
                </flux:sidebar.item>

                <flux:sidebar.item
                    class="cursor-pointer"
                    tooltip="Layar Penuh"
                    x-data="{ isFullscreen: false }"
                    x-on:fullscreenchange.document="isFullscreen = !!document.fullscreenElement"
                    x-on:click="document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen()"
                >
                    <x-slot:icon>
                        <flux:icon.arrows-pointing-out x-show="!isFullscreen" variant="outline" class="size-4 [[data-flux-sidebar-item]:hover_&]:text-current!" />
                        <flux:icon.arrows-pointing-in x-cloak x-show="isFullscreen" variant="outline" class="size-4 [[data-flux-sidebar-item]:hover_&]:text-current!" />
                    </x-slot:icon>
                    <span x-show="!isFullscreen">{{ __('Layar Penuh') }}</span>
                    <span x-cloak x-show="isFullscreen">{{ __('Keluar Layar Penuh') }}</span>
                </flux:sidebar.item>

                <flux:sidebar.item
                    class="cursor-pointer"
                    tooltip="Ganti Tema"
                    x-on:click="
                        let newTheme = $flux.dark ? 'light' : 'dark';
                        if (document.startViewTransition) {
                            document.startViewTransition(() => $flux.appearance = newTheme);
                        } else {
                            $flux.appearance = newTheme;
                        }
                    "
                >
                    <x-slot:icon>
                        <flux:icon.moon x-show="!$flux.dark" variant="outline" class="size-4 [[data-flux-sidebar-item]:hover_&]:text-current!" />
                        <flux:icon.sun x-cloak x-show="$flux.dark" variant="outline" class="size-4 [[data-flux-sidebar-item]:hover_&]:text-current!" />
                    </x-slot:icon>
                    <span x-show="!$flux.dark">{{ __('Mode Gelap') }}</span>
                    <span x-cloak x-show="$flux.dark">{{ __('Mode Terang') }}</span>
                </flux:sidebar.item>
            </flux:sidebar.nav>

            <div class="hidden lg:block">
                <x-desktop-user-menu :name="auth()->user()->name" />
            </div>
        </flux:sidebar>

        {{-- HEADER: SUB-MENUS & TOP UTILITIES (Tablet Horisontal & Desktop >= 1024px) --}}
        <flux:header sticky class="max-lg:hidden! border-b border-zinc-200/80 dark:border-zinc-700/80 bg-white/95 dark:bg-zinc-900/95 backdrop-blur-md z-30 px-3 sm:px-6 h-14">
            <div
                id="header-submenu-wrapper"
                class="flex items-center w-full min-w-0"
                x-data="{
                    syncHeaderMetrics() {
                        const rightEl = this.$refs.rightActions;
                        if (rightEl) {
                            const rightOffset = Math.max(96, Math.ceil(window.innerWidth - rightEl.getBoundingClientRect().left + 10));
                            document.documentElement.style.setProperty('--header-right-offset', rightOffset + 'px');
                        }
                        window.updateHeaderToolbarSpace?.();
                    }
                }"
                x-init="
                    $nextTick(() => syncHeaderMetrics());
                    if (this.$refs.rightActions) {
                        const ro = new ResizeObserver(() => syncHeaderMetrics());
                        ro.observe(this.$refs.rightActions);
                        this._hdrResizeObserver = ro;
                    }
                    this._hdrWinResize = () => syncHeaderMetrics();
                    window.addEventListener('resize', this._hdrWinResize);
                "
                x-on:livewire:navigated.window="$nextTick(() => syncHeaderMetrics())"
            >
                <style>
                    #header-submenu-nav [data-content] {
                        display: flex !important;
                        align-items: center !important;
                        justify-content: center !important;
                    }
                </style>

            {{-- Active Module Indicator Badge --}}
            <div class="flex items-center gap-2 pr-3 border-r border-zinc-200 dark:border-zinc-700/80 shrink-0 min-w-0">
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-bold uppercase tracking-wider bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-300 border border-zinc-200/80 dark:border-zinc-700/80 truncate">
                    @if(isset($mainModules[$activeSection]))
                        <flux:icon :icon="$mainModules[$activeSection]['icon']" class="w-3.5 h-3.5 text-indigo-500 shrink-0" />
                        <span class="truncate">{{ __($mainModules[$activeSection]['label']) }}</span>
                    @elseif($activeSection === 'WORKSPACES')
                        <flux:icon icon="rectangle-group" class="w-3.5 h-3.5 text-pink-500 shrink-0" />
                        <span>Workspaces</span>
                    @elseif($activeSection === 'LAINNYA')
                        <flux:icon icon="cog-6-tooth" class="w-3.5 h-3.5 text-zinc-500 shrink-0" />
                        <span>Pengaturan</span>
                    @else
                        <flux:icon icon="home" class="w-3.5 h-3.5 text-indigo-500 shrink-0" />
                        <span>Dashboard</span>
                    @endif
                </span>
            </div>

            {{-- SUB-MENU HORIZONTAL NAVBAR (Paten Icon-Only + Label saat Aktif / Tooltip saat Hover) --}}
            @if(count($headerSubmenus) > 0)
            <div id="header-submenu-nav" class="flex-1 min-w-0 overflow-x-auto no-scrollbar py-2 px-2">
                <flux:navbar class="gap-1.5 flex-nowrap min-w-max py-0">
                    @foreach($headerSubmenus as $subItem)
                        @php $isActiveSub = !empty($subItem['is_current']); @endphp
                        @if($isActiveSub)
                            <flux:navbar.item
                                :href="$subItem['url']"
                                :current="true"
                                wire:navigate
                                aria-label="{{ __($subItem['label']) }}"
                                class="shrink-0 w-auto! h-8! px-2.5! justify-center rounded-lg! border border-sky-600! bg-sky-600! text-white! shadow-sm! dark:bg-sky-500! dark:border-sky-400! hover:bg-sky-700! dark:hover:bg-sky-400! hover:text-white! data-current:after:hidden! transition-all"
                            >
                                <span class="inline-flex items-center justify-center gap-1.5">
                                    @if(($subItem['icon_type'] ?? 'flux') === 'image' && !empty($subItem['image_path']))
                                        <img src="{{ Storage::url($subItem['image_path']) }}" class="object-contain inline-block w-4 h-4 shrink-0" />
                                    @elseif(!empty($subItem['icon']))
                                        <flux:icon :icon="$subItem['icon']" class="inline-block size-4 shrink-0" />
                                    @endif
                                    <span class="text-xs font-semibold whitespace-nowrap">{{ __($subItem['label']) }}</span>
                                </span>
                                @if(!empty($subItem['badge']))
                                    <livewire:layout.sidebar-badge :type="$subItem['badge']" positionClass="-right-1.5 -top-1.5" wire:key="hdr-sub-{{ $loop->index }}" />
                                @endif
                            </flux:navbar.item>
                        @else
                            <flux:tooltip position="bottom" :content="__($subItem['label'])">
                                <flux:navbar.item
                                    :href="$subItem['url']"
                                    :current="false"
                                    wire:navigate
                                    aria-label="{{ __($subItem['label']) }}"
                                    class="shrink-0 w-9! h-8! px-0! justify-center rounded-lg! border border-transparent text-zinc-500 dark:text-zinc-400 hover:bg-zinc-800/5! dark:hover:bg-white/[7%]! hover:text-zinc-800! dark:hover:text-white! transition-colors"
                                >
                                    <span class="inline-flex items-center justify-center">
                                        @if(($subItem['icon_type'] ?? 'flux') === 'image' && !empty($subItem['image_path']))
                                            <img src="{{ Storage::url($subItem['image_path']) }}" class="object-contain inline-block w-4 h-4" />
                                        @elseif(!empty($subItem['icon']))
                                            <flux:icon :icon="$subItem['icon']" class="inline-block size-4" />
                                        @endif
                                    </span>
                                    @if(!empty($subItem['badge']))
                                        <livewire:layout.sidebar-badge :type="$subItem['badge']" positionClass="-right-1.5 -top-1.5" wire:key="hdr-sub-{{ $loop->index }}" />
                                    @endif
                                </flux:navbar.item>
                            </flux:tooltip>
                        @endif
                    @endforeach
                </flux:navbar>
            </div>
            @else
            <div class="flex-1 min-w-0"></div>
            @endif

            {{-- Dynamic Spacer untuk Toolbar Halaman yang Menyatu ke Header (Mode Sidebar >= 1024px) --}}
            <div id="header-page-controls-spacer" class="shrink-0 transition-[width] duration-150" style="width: var(--page-toolbar-width, 0px);"></div>

            {{-- Header Right Actions --}}
            <div x-ref="rightActions" class="flex items-center gap-2 ml-2 shrink-0">
                <livewire:layout.notification-bell />
            </div>
            </div>
        </flux:header>

        {{ $slot }}

        {{-- HP & Tablet Portrait (< 1024px): Otomatis pakai Floating Speed Dial --}}
        <div class="lg:hidden">
            @include('layouts.app.partials.floating-nav', ['badgePrefix' => 'sidebar-float'])
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
        @stack('scripts')
        <script>
            window.updateHeaderToolbarSpace = function () {
                if (document.body?.dataset?.layoutMode !== 'sidebar' || window.innerWidth < 1024) {
                    document.documentElement.style.setProperty('--page-toolbar-width', '0px');
                    return;
                }
                const toolbars = document.querySelectorAll('[data-docked-toolbar]');
                let visibleWidth = 0;
                toolbars.forEach((el) => {
                    if (el.getClientRects().length > 0 && getComputedStyle(el).display !== 'none') {
                        visibleWidth = Math.max(visibleWidth, Math.ceil(el.getBoundingClientRect().width));
                    }
                });
                document.documentElement.style.setProperty('--page-toolbar-width', (visibleWidth > 0 ? visibleWidth + 12 : 0) + 'px');
            };

            document.addEventListener('livewire:navigating', () => {
                document.documentElement.style.setProperty('--page-toolbar-width', '0px');
            });

            document.addEventListener('livewire:init', () => {
                Livewire.hook('request', ({ options }) => {
                    options.headers['X-Tab-Focused'] = document.hasFocus() ? '1' : '0';
                    options.headers['X-Current-Path'] = window.location.pathname;
                });
            });
        </script>
        <x-loading></x-loading>
        @if(!request()->is('chat*') && \Illuminate\Support\Facades\Cache::get('setting_enable_ai_chat', \App\Models\Setting::where('key', 'enable_ai_chat')->value('value')) == '1')
        
        @endif
    </body>
</html>
