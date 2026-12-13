<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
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
                    'fallback' => 'inventory',
                ],
                'PEMBELIAN' => [
                    'label' => 'Pembelian',
                    'icon' => 'shopping-cart',
                    'permission' => 'purchase.dashboard.view',
                    'badge' => 'module_purchase',
                    'fallback' => 'purchase.index',
                ],
                'PRODUKSI' => [
                    'label' => 'Produksi',
                    'icon' => 'wrench-screwdriver',
                    'permission' => 'production.dashboard.view',
                    'badge' => 'module_production',
                    'fallback' => 'production.orders',
                ],
                'PENJUALAN' => [
                    'label' => 'Penjualan',
                    'icon' => 'calculator',
                    'permission' => 'sales.dashboard.view',
                    'badge' => 'module_sales',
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
                'LAINNYA' => [
                    'label' => 'Pengaturan',
                    'icon' => 'cog-6-tooth',
                    'permission' => null,
                    'badge' => null,
                    'fallback' => 'settings.index',
                ],
            ];

            // Resolve dynamic URL for each main module to first accessible & mode-visible route
            foreach ($mainModules as $mKey => &$mod) {
                $targetUrl = '#';
                if (isset($navGroups[$mKey])) {
                    foreach ($navGroups[$mKey] as $nItem) {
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
                        if ($routeName && (request()->routeIs($routeName . '*') || request()->routeIs($routeName))) {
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

            $moduleSubmenus = [];
            foreach ($mainModules as $mKey => $mod) {
                $itemsList = [];
                if ($mKey === 'LAINNYA') {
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
                                $itemsList[] = [
                                    'label' => $st['label'],
                                    'url' => route($st['route']),
                                    'icon' => $st['icon'],
                                    'icon_type' => 'flux',
                                    'image_path' => null,
                                    'sub_group' => $st['sub_group'] ?? null,
                                    'badge' => null,
                                    'is_current' => request()->routeIs($st['route'].'*') || request()->routeIs($st['route']),
                                ];
                            }
                        }
                    }
                } elseif (isset($navGroups[$mKey])) {
                    foreach ($navGroups[$mKey] as $item) {
                        $routeName = $item['route_name'] ?? '';
                        $perm = $item['permission'] ?? null;
                        if ($routeName && \Illuminate\Support\Facades\Route::has($routeName)) {
                            $hasPerm = ! $perm || auth()->user()?->can($perm);
                            $visibleInMode = \App\Services\NavigationService::isRouteVisibleInCurrentMode($routeName);
                            if ($hasPerm && $visibleInMode) {
                                $itemsList[] = [
                                    'label' => $item['label'] ?? '',
                                    'url' => route($routeName),
                                    'icon' => $item['icon'] ?? null,
                                    'icon_type' => $item['icon_type'] ?? 'flux',
                                    'image_path' => $item['image_path'] ?? null,
                                    'sub_group' => $item['sub_group'] ?? null,
                                    'badge' => $badgeItems[$routeName] ?? null,
                                    'is_current' => request()->routeIs($routeName . '*') || request()->routeIs($routeName),
                                ];
                            }
                        }
                    }
                }
                $moduleSubmenus[$mKey] = $itemsList;
            }

            // Build Sub-menu items for Desktop Header
            $headerSubmenus = [];
            if ($activeSection === 'WORKSPACES') {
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

                {{-- Workspaces --}}
                @if(config('modules_statuses.Workspace', true))
                <flux:sidebar.item
                    :href="route('workspaces.index')"
                    :current="$activeSection === 'WORKSPACES'"
                    icon="rectangle-group"
                    wire:navigate
                    class="transition-transform duration-200 hover:translate-x-1"
                >
                    Boards
                </flux:sidebar.item>
                @endif

                {{-- Modul Utama ERP --}}
                @foreach($mainModules as $modKey => $mod)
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
            {{-- Active Module Indicator Badge --}}
            <div class="flex items-center gap-2 pr-3 border-r border-zinc-200 dark:border-zinc-700/80 shrink-0 min-w-0">
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-bold uppercase tracking-wider bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-300 border border-zinc-200/80 dark:border-zinc-700/80 truncate">
                    @if(isset($mainModules[$activeSection]))
                        <flux:icon :icon="$mainModules[$activeSection]['icon']" class="w-3.5 h-3.5 text-indigo-500 shrink-0" />
                        <span class="truncate">{{ __($mainModules[$activeSection]['label']) }}</span>
                    @elseif($activeSection === 'WORKSPACES')
                        <flux:icon icon="rectangle-group" class="w-3.5 h-3.5 text-pink-500 shrink-0" />
                        <span>Workspaces</span>
                    @else
                        <flux:icon icon="home" class="w-3.5 h-3.5 text-indigo-500 shrink-0" />
                        <span>Dashboard</span>
                    @endif
                </span>
            </div>

            {{-- SUB-MENU HORIZONTAL NAVBAR --}}
            @if(count($headerSubmenus) > 0)
            <div class="flex-1 overflow-x-auto no-scrollbar py-1 px-2">
                <flux:navbar class="gap-1 flex-nowrap min-w-max py-0">
                    @foreach($headerSubmenus as $subItem)
                        <flux:navbar.item
                            :href="$subItem['url']"
                            :current="$subItem['is_current']"
                            wire:navigate
                            class="shrink-0 text-xs font-medium"
                        >
                            @if(($subItem['icon_type'] ?? 'flux') === 'image' && !empty($subItem['image_path']))
                                <img src="{{ Storage::url($subItem['image_path']) }}" class="w-3.5 h-3.5 object-contain inline-block mr-1.5" />
                            @elseif(!empty($subItem['icon']))
                                <flux:icon :icon="$subItem['icon']" class="size-3.5 inline-block mr-1.5" />
                            @endif
                            {{ __($subItem['label']) }}
                            @if(!empty($subItem['badge']))
                                <livewire:layout.sidebar-badge :type="$subItem['badge']" wire:key="hdr-sub-{{ $loop->index }}" />
                            @endif
                        </flux:navbar.item>
                    @endforeach
                </flux:navbar>
            </div>
            @else
            <div class="flex-1"></div>
            @endif

            {{-- Header Right Actions --}}
            <div class="flex items-center gap-2 ml-auto shrink-0">
                <livewire:layout.notification-bell />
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
