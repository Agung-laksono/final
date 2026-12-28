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
            } elseif (request()->routeIs('docs.*')) {
                $activeSection = 'DOKUMENTASI';
            } elseif (request()->routeIs('notifications.*')) {
                $activeSection = 'NOTIFIKASI';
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
                ['label' => 'Brands', 'route' => 'settings.brands', 'icon' => 'tag', 'role' => 'Super Admin', 'sub_group' => 'Sistem'],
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
                        'sub_group' => null,
                        'badge' => null,
                        'is_current' => request()->routeIs('workspaces.*'),
                    ];
                }
            } elseif ($activeSection === 'DOKUMENTASI') {
                if (\Illuminate\Support\Facades\Route::has('docs.index')) {
                    $headerSubmenus[] = [
                        'label' => 'Panduan Sistem',
                        'url' => route('docs.index'),
                        'icon' => 'book-open',
                        'icon_type' => 'flux',
                        'image_path' => null,
                        'sub_group' => null,
                        'badge' => null,
                        'is_current' => request()->routeIs('docs.*'),
                    ];
                }
            } elseif ($activeSection === 'NOTIFIKASI') {
                if (\Illuminate\Support\Facades\Route::has('notifications.index')) {
                    $headerSubmenus[] = [
                        'label' => 'Semua Notifikasi',
                        'url' => route('notifications.index'),
                        'icon' => 'bell',
                        'icon_type' => 'flux',
                        'image_path' => null,
                        'sub_group' => null,
                        'badge' => null,
                        'is_current' => request()->routeIs('notifications.*'),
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
                        'sub_group' => null,
                        'badge' => null,
                        'is_current' => request()->routeIs('dashboard'),
                    ];
                }
            } elseif (isset($moduleSubmenus[$activeSection])) {
                $headerSubmenus = $moduleSubmenus[$activeSection];
            }

            $sectionMetaMap = [
                'DASHBOARD' => [
                    'label' => 'Dashboard',
                    'icon' => 'home',
                    'pill' => 'bg-indigo-50/90 dark:bg-indigo-950/50 text-indigo-700 dark:text-indigo-300 border-indigo-200/80 dark:border-indigo-800/60',
                    'iconColor' => 'text-indigo-600 dark:text-indigo-400',
                ],
                'INVENTORY' => [
                    'label' => 'Inventory',
                    'icon' => 'archive-box',
                    'pill' => 'bg-amber-50/90 dark:bg-amber-950/50 text-amber-700 dark:text-amber-300 border-amber-200/80 dark:border-amber-800/60',
                    'iconColor' => 'text-amber-600 dark:text-amber-400',
                ],
                'PEMBELIAN' => [
                    'label' => 'Pembelian',
                    'icon' => 'shopping-cart',
                    'pill' => 'bg-sky-50/90 dark:bg-sky-950/50 text-sky-700 dark:text-sky-300 border-sky-200/80 dark:border-sky-800/60',
                    'iconColor' => 'text-sky-600 dark:text-sky-400',
                ],
                'PRODUKSI' => [
                    'label' => 'Produksi',
                    'icon' => 'wrench-screwdriver',
                    'pill' => 'bg-purple-50/90 dark:bg-purple-950/50 text-purple-700 dark:text-purple-300 border-purple-200/80 dark:border-purple-800/60',
                    'iconColor' => 'text-purple-600 dark:text-purple-400',
                ],
                'PENJUALAN' => [
                    'label' => 'Penjualan',
                    'icon' => 'calculator',
                    'pill' => 'bg-emerald-50/90 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 border-emerald-200/80 dark:border-emerald-800/60',
                    'iconColor' => 'text-emerald-600 dark:text-emerald-400',
                ],
                'KOMUNIKASI' => [
                    'label' => 'Komunikasi',
                    'icon' => 'chat-bubble-left-right',
                    'pill' => 'bg-teal-50/90 dark:bg-teal-950/50 text-teal-700 dark:text-teal-300 border-teal-200/80 dark:border-teal-800/60',
                    'iconColor' => 'text-teal-600 dark:text-teal-400',
                ],
                'KEUANGAN' => [
                    'label' => 'Keuangan',
                    'icon' => 'banknotes',
                    'pill' => 'bg-indigo-50/90 dark:bg-indigo-950/50 text-indigo-700 dark:text-indigo-300 border-indigo-200/80 dark:border-indigo-800/60',
                    'iconColor' => 'text-indigo-600 dark:text-indigo-400',
                ],
                'WORKSPACES' => [
                    'label' => 'Workspaces',
                    'icon' => 'rectangle-group',
                    'pill' => 'bg-pink-50/90 dark:bg-pink-950/50 text-pink-700 dark:text-pink-300 border-pink-200/80 dark:border-pink-800/60',
                    'iconColor' => 'text-pink-600 dark:text-pink-400',
                ],
                'DOKUMENTASI' => [
                    'label' => 'Dokumentasi',
                    'icon' => 'book-open',
                    'pill' => 'bg-sky-50/90 dark:bg-sky-950/50 text-sky-700 dark:text-sky-300 border-sky-200/80 dark:border-sky-800/60',
                    'iconColor' => 'text-sky-600 dark:text-sky-400',
                ],
                'NOTIFIKASI' => [
                    'label' => 'Notifikasi',
                    'icon' => 'bell',
                    'pill' => 'bg-rose-50/90 dark:bg-rose-950/50 text-rose-700 dark:text-rose-300 border-rose-200/80 dark:border-rose-800/60',
                    'iconColor' => 'text-rose-600 dark:text-rose-400',
                ],
                'LAINNYA' => [
                    'label' => request()->routeIs('cms.*') ? 'Artikel & CMS' : 'Pengaturan',
                    'icon' => request()->routeIs('cms.*') ? 'newspaper' : 'cog-6-tooth',
                    'pill' => 'bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-200 border-zinc-200/80 dark:border-zinc-700/80',
                    'iconColor' => 'text-zinc-600 dark:text-zinc-300',
                ],
            ];
            $activeMeta = $sectionMetaMap[$activeSection] ?? $sectionMetaMap['DASHBOARD'];
            $showInlineInactiveLabels = count($headerSubmenus) <= 4;

            // Command Palette searchable items (sesuai permission & mode usaha)
            $commandPaletteItems = [];
            if (\Illuminate\Support\Facades\Route::has('dashboard')) {
                $commandPaletteItems[] = ['label' => 'Dashboard Utama', 'section' => 'Dashboard', 'url' => route('dashboard'), 'keywords' => 'home beranda kokpit ringkasan'];
            }
            if (config('modules_statuses.Workspace', true) && \Illuminate\Support\Facades\Route::has('workspaces.index')) {
                $commandPaletteItems[] = ['label' => 'Workspaces / Boards', 'section' => 'Workspaces', 'url' => route('workspaces.index'), 'keywords' => 'board proyek tugas kanban'];
            }
            foreach ($mainModules as $mKey => $mod) {
                if ($mKey === 'PRODUKSI' && !is_production_enabled()) {
                    continue;
                }
                if ($mod['permission'] && !auth()->user()?->can($mod['permission'])) {
                    continue;
                }
                foreach (($navGroups[$mKey] ?? []) as $nItem) {
                    $routeName = $nItem['route_name'] ?? '';
                    $perm = $nItem['permission'] ?? null;
                    if ($routeName && \Illuminate\Support\Facades\Route::has($routeName)) {
                        $hasPerm = ! $perm || auth()->user()?->can($perm);
                        $visibleInMode = \App\Services\NavigationService::isRouteVisibleInCurrentMode($routeName);
                        if ($hasPerm && $visibleInMode) {
                            $commandPaletteItems[] = [
                                'label' => __($nItem['label'] ?? ''),
                                'section' => __($mod['label']) . (!empty($nItem['sub_group']) ? ' • ' . $nItem['sub_group'] : ''),
                                'url' => route($routeName),
                                'keywords' => strtolower(($nItem['label'] ?? '') . ' ' . $mod['label'] . ' ' . ($nItem['sub_group'] ?? '')),
                            ];
                        }
                    }
                }
            }
            foreach ($settingsTabs as $st) {
                if (\Illuminate\Support\Facades\Route::has($st['route'])) {
                    $canAccess = true;
                    if (! empty($st['perm']) && ! auth()->user()?->can($st['perm'])) $canAccess = false;
                    if (! empty($st['role']) && ! auth()->user()?->hasRole($st['role'])) $canAccess = false;
                    if ($canAccess) {
                        $commandPaletteItems[] = [
                            'label' => $st['label'],
                            'section' => 'Pengaturan • ' . ($st['sub_group'] ?? 'Sistem'),
                            'url' => route($st['route']),
                            'keywords' => strtolower($st['label'] . ' pengaturan settings ' . ($st['sub_group'] ?? '')),
                        ];
                    }
                }
            }
            if (\Illuminate\Support\Facades\Route::has('docs.index')) {
                $commandPaletteItems[] = ['label' => 'Dokumentasi Sistem', 'section' => 'Bantuan', 'url' => route('docs.index'), 'keywords' => 'docs panduan bantuan manual'];
            }
            if (\Illuminate\Support\Facades\Route::has('notifications.index')) {
                $commandPaletteItems[] = ['label' => 'Semua Notifikasi', 'section' => 'Notifikasi', 'url' => route('notifications.index'), 'keywords' => 'notifikasi pemberitahuan inbox'];
            }
        @endphp

        {{-- SIDEBAR: MENU UTAMA (Tablet Horisontal & Desktop >= 1024px) --}}
        <flux:sidebar sticky collapsible class="max-lg:hidden! border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 transition-all duration-300 ease-in-out z-30">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" :href="route('dashboard')" wire:navigate />
                <flux:sidebar.collapse />
            </flux:sidebar.header>

            {{-- Daftar Menu Utama --}}
            @php
                $primaryNavItemClass = 'h-11! px-2.5! my-0.5! rounded-xl! gap-3! text-zinc-700! dark:text-zinc-200! hover:bg-zinc-200/60! dark:hover:bg-white/[7%]! hover:text-zinc-950! dark:hover:text-white! data-current:bg-white! dark:data-current:bg-zinc-800/95! data-current:text-zinc-950! dark:data-current:text-white! data-current:border-zinc-200/90! dark:data-current:border-zinc-700/80! data-current:shadow-sm! [&_[data-content]]:text-[15px]! [&_[data-content]]:font-bold! [&_[data-content]]:tracking-[-0.01em]! in-data-flux-sidebar-collapsed-desktop:w-10! in-data-flux-sidebar-collapsed-desktop:h-10! in-data-flux-sidebar-collapsed-desktop:px-0! transition-all duration-200 hover:translate-x-0.5 in-data-flux-sidebar-collapsed-desktop:hover:translate-x-0';
                $primaryIconBaseClass = 'flex items-center justify-center size-8 rounded-lg bg-zinc-200/75 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-200 transition-colors duration-200 in-data-flux-sidebar-collapsed-desktop:size-7 [[data-flux-sidebar-item]:hover_&]:bg-zinc-200 dark:[[data-flux-sidebar-item]:hover_&]:bg-zinc-700 [[data-flux-sidebar-item][data-current]_&]:text-white!';
                $primaryIconActiveColorMap = [
                    'DASHBOARD' => '[[data-flux-sidebar-item][data-current]_&]:bg-indigo-600 [[data-flux-sidebar-item][data-current]:hover_&]:bg-indigo-600',
                    'INVENTORY' => '[[data-flux-sidebar-item][data-current]_&]:bg-amber-500 [[data-flux-sidebar-item][data-current]:hover_&]:bg-amber-500',
                    'PEMBELIAN' => '[[data-flux-sidebar-item][data-current]_&]:bg-sky-600 [[data-flux-sidebar-item][data-current]:hover_&]:bg-sky-600',
                    'PRODUKSI'  => '[[data-flux-sidebar-item][data-current]_&]:bg-purple-600 [[data-flux-sidebar-item][data-current]:hover_&]:bg-purple-600',
                    'PENJUALAN' => '[[data-flux-sidebar-item][data-current]_&]:bg-emerald-600 [[data-flux-sidebar-item][data-current]:hover_&]:bg-emerald-600',
                    'KEUANGAN'  => '[[data-flux-sidebar-item][data-current]_&]:bg-indigo-600 [[data-flux-sidebar-item][data-current]:hover_&]:bg-indigo-600',
                ];
                $secondaryNavItemClass = 'h-7! px-2.5! gap-2.5! rounded-lg! text-zinc-500! dark:text-zinc-400! hover:text-zinc-800! dark:hover:text-zinc-200! [&_[data-content]]:text-xs! [&_[data-content]]:font-normal! data-current:[&_[data-content]]:font-medium! in-data-flux-sidebar-collapsed-desktop:w-10! in-data-flux-sidebar-collapsed-desktop:h-9! in-data-flux-sidebar-collapsed-desktop:px-0!';
            @endphp

            <flux:sidebar.nav class="gap-0.5">
                <div class="px-2.5 pb-1 text-[10px] font-bold uppercase tracking-wider text-zinc-400 dark:text-zinc-500 in-data-flux-sidebar-collapsed-desktop:hidden">
                    {{ __('Menu Utama') }}
                </div>

                {{-- Dashboard --}}
                <flux:sidebar.item
                    :href="route('dashboard')"
                    :current="$activeSection === 'DASHBOARD'"
                    wire:navigate
                    class="{{ $primaryNavItemClass }}"
                >
                    <x-slot:icon>
                        <div class="{{ $primaryIconBaseClass }} {{ $primaryIconActiveColorMap['DASHBOARD'] }}">
                            <flux:icon icon="home" class="size-5 in-data-flux-sidebar-collapsed-desktop:size-4" />
                        </div>
                    </x-slot:icon>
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
                        class="{{ $primaryNavItemClass }}"
                    >
                        <x-slot:icon>
                            <div class="{{ $primaryIconBaseClass }} {{ $primaryIconActiveColorMap[$modKey] ?? $primaryIconActiveColorMap['DASHBOARD'] }}">
                                <flux:icon :icon="$mod['icon']" class="size-5 in-data-flux-sidebar-collapsed-desktop:size-4" />
                            </div>
                        </x-slot:icon>
                        {{ __($mod['label']) }}
                        @if(!empty($mod['badge']))
                            <x-slot:iconTrailing>
                                <livewire:layout.sidebar-badge
                                    :type="$mod['badge']"
                                    positionClass="not-in-data-flux-sidebar-collapsed-desktop:static! not-in-data-flux-sidebar-collapsed-desktop:ms-auto not-in-data-flux-sidebar-collapsed-desktop:border-0! not-in-data-flux-sidebar-collapsed-desktop:h-5! not-in-data-flux-sidebar-collapsed-desktop:min-w-5! not-in-data-flux-sidebar-collapsed-desktop:px-1.5! not-in-data-flux-sidebar-collapsed-desktop:text-[10px]! in-data-flux-sidebar-collapsed-desktop:-top-1 in-data-flux-sidebar-collapsed-desktop:-right-1"
                                />
                            </x-slot:iconTrailing>
                        @endif
                    </flux:sidebar.item>
                    @endif
                @endforeach
            </flux:sidebar.nav>

            <flux:spacer />

            {{-- Bottom Utilities (Compact Secondary Links + Action Dock) --}}
            <div class="pt-2 border-t border-zinc-200/80 dark:border-zinc-800 space-y-2">
                <flux:sidebar.nav class="gap-0">
                    <div class="px-2.5 pb-1 text-[10px] font-semibold uppercase tracking-wider text-zinc-400/90 dark:text-zinc-500 in-data-flux-sidebar-collapsed-desktop:hidden">
                        {{ __('Lainnya') }}
                    </div>

                    @if(config('modules_statuses.Workspace', true) && \Illuminate\Support\Facades\Route::has('workspaces.index'))
                    <flux:sidebar.item
                        :href="route('workspaces.index')"
                        :current="$activeSection === 'WORKSPACES'"
                        tooltip="Boards"
                        wire:navigate
                        class="{{ $secondaryNavItemClass }}"
                    >
                        <x-slot:icon>
                            <flux:icon.rectangle-group variant="outline" class="size-3.5 in-data-flux-sidebar-collapsed-desktop:size-4 [[data-flux-sidebar-item]:hover_&]:text-current!" />
                        </x-slot:icon>
                        <span>{{ __('Boards') }}</span>
                    </flux:sidebar.item>
                    @endif

                    @if(isset($mainModules['KOMUNIKASI']) && ($mainModules['KOMUNIKASI']['url'] ?? '#') !== '#')
                    <flux:sidebar.item
                        :href="$mainModules['KOMUNIKASI']['url']"
                        :current="$activeSection === 'KOMUNIKASI'"
                        tooltip="Komunikasi"
                        wire:navigate
                        class="{{ $secondaryNavItemClass }}"
                    >
                        <x-slot:icon>
                            <flux:icon.chat-bubble-left-right variant="outline" class="size-3.5 in-data-flux-sidebar-collapsed-desktop:size-4 [[data-flux-sidebar-item]:hover_&]:text-current!" />
                        </x-slot:icon>
                        <span>{{ __($mainModules['KOMUNIKASI']['label']) }}</span>
                    </flux:sidebar.item>
                    @endif

                    @if(\Illuminate\Support\Facades\Route::has('docs.index'))
                    <flux:sidebar.item
                        :href="route('docs.index')"
                        :current="request()->routeIs('docs.*')"
                        tooltip="Dokumentasi Sistem"
                        wire:navigate
                        class="{{ $secondaryNavItemClass }}"
                    >
                        <x-slot:icon>
                            <flux:icon.book-open variant="outline" class="size-3.5 in-data-flux-sidebar-collapsed-desktop:size-4 [[data-flux-sidebar-item]:hover_&]:text-current!" />
                        </x-slot:icon>
                        <span>{{ __('Dokumentasi') }}</span>
                    </flux:sidebar.item>
                    @endif

                    @can('cms.posts.view')
                    @if(\Illuminate\Support\Facades\Route::has('cms.posts.index'))
                    <flux:sidebar.item
                        :href="route('cms.posts.index')"
                        :current="request()->routeIs('cms.*')"
                        tooltip="Artikel & Pengumuman"
                        wire:navigate
                        class="{{ $secondaryNavItemClass }}"
                    >
                        <x-slot:icon>
                            <flux:icon.newspaper variant="outline" class="size-3.5 in-data-flux-sidebar-collapsed-desktop:size-4 [[data-flux-sidebar-item]:hover_&]:text-current!" />
                        </x-slot:icon>
                        <span>{{ __('Pengumuman') }}</span>
                    </flux:sidebar.item>
                    @endif
                    @endcan
                </flux:sidebar.nav>

                {{-- Quick Action Dock (1 baris horizontal saat expanded, vertikal saat collapsed) --}}
                @php
                    $dockTooltipClass = 'flex-1 flex in-data-flux-sidebar-collapsed-desktop:flex-none in-data-flux-sidebar-collapsed-desktop:w-full';
                    $dockBtnBaseClass = 'w-full h-7.5 flex items-center justify-center rounded-lg hover:bg-white dark:hover:bg-zinc-700/80 hover:shadow-xs transition-all cursor-pointer';
                @endphp
                <div class="flex items-center gap-1 p-1 rounded-xl bg-zinc-100/90 dark:bg-zinc-800/60 border border-zinc-200/70 dark:border-zinc-700/60 in-data-flux-sidebar-collapsed-desktop:flex-col">
                    <flux:tooltip
                        position="top"
                        class="{{ $dockTooltipClass }}"
                        x-data="{ deferredPrompt: null, showInstall: false }"
                        @beforeinstallprompt.window="
                            $event.preventDefault();
                            deferredPrompt = $event;
                            showInstall = true;
                        "
                        @appinstalled.window="showInstall = false"
                        x-show="showInstall"
                        x-cloak
                    >
                        <button
                            type="button"
                            class="{{ $dockBtnBaseClass }} text-indigo-600 dark:text-indigo-400"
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
                            aria-label="{{ __('Install Aplikasi') }}"
                        >
                            <flux:icon.arrow-down-tray class="size-4" />
                        </button>
                        <flux:tooltip.content>{{ __('Install Aplikasi') }}</flux:tooltip.content>
                    </flux:tooltip>

                    <flux:tooltip
                        position="top"
                        class="{{ $dockTooltipClass }}"
                        x-data="{ isFullscreen: false }"
                        x-on:fullscreenchange.document="isFullscreen = !!document.fullscreenElement"
                    >
                        <button
                            type="button"
                            class="{{ $dockBtnBaseClass }} text-zinc-500 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white"
                            x-on:click="document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen()"
                            aria-label="{{ __('Layar Penuh') }}"
                        >
                            <flux:icon.arrows-pointing-out x-show="!isFullscreen" variant="outline" class="size-4" />
                            <flux:icon.arrows-pointing-in x-cloak x-show="isFullscreen" variant="outline" class="size-4" />
                        </button>
                        <flux:tooltip.content>
                            <span x-show="!isFullscreen">{{ __('Layar Penuh') }}</span>
                            <span x-cloak x-show="isFullscreen">{{ __('Keluar Layar Penuh') }}</span>
                        </flux:tooltip.content>
                    </flux:tooltip>

                    <flux:tooltip position="top" class="{{ $dockTooltipClass }}">
                        <button
                            type="button"
                            class="{{ $dockBtnBaseClass }} text-zinc-500 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white"
                            x-on:click="
                                let newTheme = $flux.dark ? 'light' : 'dark';
                                if (document.startViewTransition) {
                                    document.startViewTransition(() => $flux.appearance = newTheme);
                                } else {
                                    $flux.appearance = newTheme;
                                }
                            "
                            aria-label="{{ __('Ganti Tema') }}"
                        >
                            <flux:icon.moon x-show="!$flux.dark" variant="outline" class="size-4" />
                            <flux:icon.sun x-cloak x-show="$flux.dark" variant="outline" class="size-4" />
                        </button>
                        <flux:tooltip.content>
                            <span x-show="!$flux.dark">{{ __('Mode Gelap') }}</span>
                            <span x-cloak x-show="$flux.dark">{{ __('Mode Terang') }}</span>
                        </flux:tooltip.content>
                    </flux:tooltip>
                </div>
            </div>

            <div class="hidden lg:block">
                <x-desktop-user-menu :name="auth()->user()->name" />
            </div>
        </flux:sidebar>

        {{-- HEADER: SUB-MENUS & TOP UTILITIES (Tablet Horisontal & Desktop >= 1024px) --}}
        <flux:header sticky class="max-lg:hidden! border-b border-zinc-200/80 dark:border-zinc-700/80 bg-white/95 dark:bg-zinc-900/95 backdrop-blur-md z-30 px-3 sm:px-5 h-14">
            <div
                id="header-submenu-wrapper"
                class="flex items-center w-full min-w-0 gap-1.5"
                x-data="{
                    canScrollLeft: false,
                    canScrollRight: false,
                    updateScrollButtons() {
                        const nav = this.$refs.submenuNav;
                        if (!nav) {
                            this.canScrollLeft = false;
                            this.canScrollRight = false;
                            return;
                        }
                        this.canScrollLeft = nav.scrollLeft > 4;
                        this.canScrollRight = (nav.scrollWidth - nav.clientWidth - nav.scrollLeft) > 4;
                    },
                    scrollSubmenu(dir) {
                        const nav = this.$refs.submenuNav;
                        if (!nav) return;
                        nav.scrollBy({ left: dir * 180, behavior: 'smooth' });
                    },
                    scrollActiveIntoView() {
                        const nav = this.$refs.submenuNav;
                        if (!nav) return;
                        const activeEl = nav.querySelector('[data-active-submenu]');
                        if (activeEl) {
                            activeEl.scrollIntoView({ inline: 'center', block: 'nearest', behavior: 'auto' });
                        }
                        this.updateScrollButtons();
                    },
                    syncHeaderMetrics() {
                        const wrapperEl = this.$el;
                        const badgeEl = this.$refs.moduleBadge;
                        const rightEl = this.$refs.rightActions;
                        if (rightEl) {
                            const rightOffset = Math.max(88, Math.ceil(window.innerWidth - rightEl.getBoundingClientRect().left + 10));
                            document.documentElement.style.setProperty('--header-right-offset', rightOffset + 'px');
                        }
                        if (wrapperEl && badgeEl && rightEl) {
                            const wrapperW = wrapperEl.getBoundingClientRect().width;
                            const badgeW = badgeEl.getBoundingClientRect().width;
                            const rightW = rightEl.getBoundingClientRect().width;
                            const minSubmenuReserve = window.innerWidth >= 1280 ? 150 : 105;
                            const maxToolbarW = Math.max(180, Math.floor(wrapperW - badgeW - rightW - minSubmenuReserve));
                            document.documentElement.style.setProperty('--header-toolbar-max-width', maxToolbarW + 'px');
                        }
                        window.updateHeaderToolbarSpace?.();
                        this.$nextTick(() => this.updateScrollButtons());
                    }
                }"
                x-init="
                    $nextTick(() => {
                        syncHeaderMetrics();
                        scrollActiveIntoView();
                    });
                    const ro = new ResizeObserver(() => syncHeaderMetrics());
                    ro.observe(this.$el);
                    if (this.$refs.moduleBadge) ro.observe(this.$refs.moduleBadge);
                    if (this.$refs.rightActions) ro.observe(this.$refs.rightActions);
                    if (this.$refs.submenuNav) ro.observe(this.$refs.submenuNav);
                    this._hdrResizeObserver = ro;
                    this._hdrWinResize = () => syncHeaderMetrics();
                    window.addEventListener('resize', this._hdrWinResize);
                "
                x-on:livewire:navigated.window="$nextTick(() => { syncHeaderMetrics(); scrollActiveIntoView(); })"
            >
                <style>
                    #header-submenu-nav [data-content] {
                        display: flex !important;
                        align-items: center !important;
                        justify-content: center !important;
                    }
                </style>

                {{-- Active Module Indicator Badge + Quick Submenu Dropdown --}}
                <div x-ref="moduleBadge" class="flex items-center gap-2 pr-2.5 border-r border-zinc-200 dark:border-zinc-700/80 shrink-0 min-w-0">
                    @if(count($headerSubmenus) > 1)
                        <flux:dropdown position="bottom" align="start">
                            <button type="button"
                                    title="Daftar lengkap menu {{ $activeMeta['label'] }}"
                                    class="inline-flex items-center gap-1.5 px-2.5 h-8 rounded-lg text-xs font-bold uppercase tracking-wider border transition-colors hover:brightness-95 dark:hover:brightness-110 {{ $activeMeta['pill'] }}">
                                <flux:icon :icon="$activeMeta['icon']" class="w-3.5 h-3.5 shrink-0 {{ $activeMeta['iconColor'] }}" />
                                <span class="truncate max-w-[120px] xl:max-w-none">{{ __($activeMeta['label']) }}</span>
                                <flux:icon.chevron-down class="w-3 h-3 opacity-60 shrink-0" />
                            </button>

                            <flux:menu class="w-64 max-h-[70vh] overflow-y-auto custom-scrollbar">
                                @php $ddGroup = null; @endphp
                                @foreach($headerSubmenus as $subItem)
                                    @if(!empty($subItem['sub_group']) && $ddGroup !== $subItem['sub_group'])
                                        @if($ddGroup !== null)
                                            <flux:menu.separator />
                                        @endif
                                        <div class="px-2.5 pt-1.5 pb-1 text-[10px] font-bold uppercase tracking-wider text-zinc-400 dark:text-zinc-500">
                                            {{ $subItem['sub_group'] }}
                                        </div>
                                        @php $ddGroup = $subItem['sub_group']; @endphp
                                    @endif
                                    <flux:menu.item
                                        :href="$subItem['url']"
                                        wire:navigate
                                        class="{{ !empty($subItem['is_current']) ? 'bg-sky-50! dark:bg-sky-950/40! text-sky-700! dark:text-sky-300! font-semibold' : '' }}"
                                    >
                                        <div class="flex items-center justify-between w-full gap-2">
                                            <div class="flex items-center gap-2 min-w-0">
                                                @if(($subItem['icon_type'] ?? 'flux') === 'image' && !empty($subItem['image_path']))
                                                    <img src="{{ Storage::url($subItem['image_path']) }}" class="object-contain w-4 h-4 shrink-0" />
                                                @elseif(!empty($subItem['icon']))
                                                    <flux:icon :icon="$subItem['icon']" class="w-4 h-4 shrink-0 {{ !empty($subItem['is_current']) ? 'text-sky-600 dark:text-sky-400' : 'text-zinc-500 dark:text-zinc-400' }}" />
                                                @endif
                                                <span class="truncate text-xs">{{ __($subItem['label']) }}</span>
                                            </div>
                                            @if(!empty($subItem['is_current']))
                                                <flux:icon.check class="w-3.5 h-3.5 text-sky-600 dark:text-sky-400 shrink-0" />
                                            @endif
                                        </div>
                                    </flux:menu.item>
                                @endforeach
                            </flux:menu>
                        </flux:dropdown>
                    @else
                        <span class="inline-flex items-center gap-1.5 px-2.5 h-8 rounded-lg text-xs font-bold uppercase tracking-wider border truncate {{ $activeMeta['pill'] }}">
                            <flux:icon :icon="$activeMeta['icon']" class="w-3.5 h-3.5 shrink-0 {{ $activeMeta['iconColor'] }}" />
                            <span class="truncate">{{ __($activeMeta['label']) }}</span>
                        </span>
                    @endif
                </div>

                {{-- SUB-MENU HORIZONTAL NAVBAR (Overflow-safe + Sub-group Divider + Scroll Controls) --}}
                @if(count($headerSubmenus) > 0)
                <div class="relative flex-1 min-w-0 flex items-center">
                    {{-- Left Scroll Button --}}
                    <button type="button"
                            x-show="canScrollLeft"
                            x-cloak
                            @click="scrollSubmenu(-1)"
                            aria-label="Geser menu ke kiri"
                            class="shrink-0 w-6 h-7 mr-0.5 flex items-center justify-center rounded-md bg-white/95 dark:bg-zinc-800/95 border border-zinc-200 dark:border-zinc-700 text-zinc-500 hover:text-zinc-900 dark:hover:text-white shadow-xs transition-colors z-10">
                        <flux:icon.chevron-left class="w-3.5 h-3.5" />
                    </button>

                    <div id="header-submenu-nav"
                         x-ref="submenuNav"
                         @scroll.passive="updateScrollButtons()"
                         @wheel.prevent="$el.scrollLeft += ($event.deltaY !== 0 ? $event.deltaY : $event.deltaX)"
                         class="flex-1 min-w-0 overflow-x-auto no-scrollbar py-2 px-1 scroll-smooth">
                        <flux:navbar class="gap-1 flex-nowrap min-w-max py-0 items-center">
                            @php $prevGroup = null; @endphp
                            @foreach($headerSubmenus as $subItem)
                                @php
                                    $isActiveSub = !empty($subItem['is_current']);
                                    $itemGroup = $subItem['sub_group'] ?? null;
                                @endphp
                                @if($loop->index > 0 && $itemGroup && $prevGroup !== $itemGroup)
                                    <span class="w-px h-4 bg-zinc-200 dark:bg-zinc-700/80 mx-0.5 shrink-0" aria-hidden="true"></span>
                                @endif
                                @php $prevGroup = $itemGroup; @endphp

                                @if($isActiveSub)
                                    <flux:navbar.item
                                        :href="$subItem['url']"
                                        :current="true"
                                        wire:navigate
                                        data-active-submenu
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
                                            <livewire:layout.sidebar-badge :type="$subItem['badge']" positionClass="-right-1 -top-1" wire:key="hdr-sub-{{ $loop->index }}" />
                                        @endif
                                    </flux:navbar.item>
                                @else
                                    <flux:tooltip position="bottom" :content="__($subItem['label'])">
                                        <flux:navbar.item
                                            :href="$subItem['url']"
                                            :current="false"
                                            wire:navigate
                                            aria-label="{{ __($subItem['label']) }}"
                                            class="shrink-0 {{ $showInlineInactiveLabels ? 'w-8.5! xl:w-auto! xl:px-2.5!' : 'w-8.5! px-0!' }} h-8! justify-center rounded-lg! border border-transparent text-zinc-500 dark:text-zinc-400 hover:bg-zinc-800/5! dark:hover:bg-white/[7%]! hover:text-zinc-800! dark:hover:text-white! transition-colors"
                                        >
                                            <span class="inline-flex items-center justify-center gap-1.5">
                                                @if(($subItem['icon_type'] ?? 'flux') === 'image' && !empty($subItem['image_path']))
                                                    <img src="{{ Storage::url($subItem['image_path']) }}" class="object-contain inline-block w-4 h-4 shrink-0" />
                                                @elseif(!empty($subItem['icon']))
                                                    <flux:icon :icon="$subItem['icon']" class="inline-block size-4 shrink-0" />
                                                @endif
                                                @if($showInlineInactiveLabels)
                                                    <span class="hidden xl:inline text-xs font-medium whitespace-nowrap">{{ __($subItem['label']) }}</span>
                                                @endif
                                            </span>
                                            @if(!empty($subItem['badge']))
                                                <livewire:layout.sidebar-badge :type="$subItem['badge']" positionClass="-right-1 -top-1" wire:key="hdr-sub-{{ $loop->index }}" />
                                            @endif
                                        </flux:navbar.item>
                                    </flux:tooltip>
                                @endif
                            @endforeach
                        </flux:navbar>
                    </div>

                    {{-- Right Scroll Button --}}
                    <button type="button"
                            x-show="canScrollRight"
                            x-cloak
                            @click="scrollSubmenu(1)"
                            aria-label="Geser menu ke kanan"
                            class="shrink-0 w-6 h-7 ml-0.5 flex items-center justify-center rounded-md bg-white/95 dark:bg-zinc-800/95 border border-zinc-200 dark:border-zinc-700 text-zinc-500 hover:text-zinc-900 dark:hover:text-white shadow-xs transition-colors z-10">
                        <flux:icon.chevron-right class="w-3.5 h-3.5" />
                    </button>
                </div>
                @else
                <div class="flex-1 min-w-0"></div>
                @endif

                {{-- Dynamic Spacer untuk Toolbar Halaman yang Menyatu ke Header (Mode Sidebar >= 1024px) --}}
                <div id="header-page-controls-spacer" class="shrink-0 transition-[width] duration-150" style="width: var(--page-toolbar-width, 0px);"></div>

                {{-- Header Right Actions (Ringkas: Quick Jump + Bell Icon) --}}
                <div x-ref="rightActions" class="flex items-center gap-1.5 ml-1.5 pl-2 border-l border-zinc-200/80 dark:border-zinc-700/80 shrink-0">
                    <button type="button"
                            @click="$dispatch('open-command-palette')"
                            title="Lompat Cepat ke Menu (Ctrl+K)"
                            aria-label="Lompat Cepat ke Menu"
                            class="inline-flex items-center justify-center gap-1.5 w-8 xl:w-auto h-8 xl:px-2 rounded-lg border border-zinc-200/80 dark:border-zinc-700/80 bg-zinc-50/80 dark:bg-zinc-800/80 text-zinc-500 dark:text-zinc-400 hover:bg-zinc-100 dark:hover:bg-zinc-700/80 hover:text-zinc-900 dark:hover:text-white transition-colors">
                        <flux:icon.command-line class="w-4 h-4 shrink-0" />
                        <kbd class="hidden xl:inline-flex items-center text-[10px] font-semibold text-zinc-400 dark:text-zinc-500">⌘K</kbd>
                    </button>
                    <livewire:layout.notification-bell />
                </div>
            </div>
        </flux:header>

        {{-- Command Palette (Lompat Cepat Menu via Ctrl+K / Cmd+K) --}}
        <div x-data="{
                open: false,
                query: '',
                selectedIndex: 0,
                items: @js($commandPaletteItems),
                get filtered() {
                    const q = this.query.trim().toLowerCase();
                    if (!q) return this.items.slice(0, 12);
                    return this.items.filter(i =>
                        i.label.toLowerCase().includes(q) ||
                        i.section.toLowerCase().includes(q) ||
                        (i.keywords && i.keywords.includes(q))
                    ).slice(0, 15);
                },
                show() {
                    this.open = true;
                    this.query = '';
                    this.selectedIndex = 0;
                    this.$nextTick(() => this.$refs.cmdInput?.focus());
                },
                close() {
                    this.open = false;
                },
                go(item) {
                    if (!item) return;
                    this.close();
                    if (window.Livewire) {
                        window.Livewire.navigate(item.url);
                    } else {
                        window.location.href = item.url;
                    }
                }
            }"
            @open-command-palette.window="show()"
            @keydown.window="
                if ((($event.metaKey || $event.ctrlKey) && $event.key.toLowerCase() === 'k')) {
                    $event.preventDefault();
                    open ? close() : show();
                } else if ($event.key === 'Escape' && open) {
                    $event.preventDefault();
                    close();
                }
            "
            x-show="open"
            x-cloak
            class="fixed inset-0 z-[1000] flex items-start justify-center pt-[12vh] px-4 print:hidden">
            <div class="fixed inset-0 bg-zinc-950/50 backdrop-blur-xs" @click="close()" x-transition.opacity></div>
            <div class="relative w-full max-w-lg bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 rounded-2xl shadow-2xl overflow-hidden"
                 x-transition.scale.95.opacity
                 @keydown.arrow-down.prevent="selectedIndex = Math.min(filtered.length - 1, selectedIndex + 1)"
                 @keydown.arrow-up.prevent="selectedIndex = Math.max(0, selectedIndex - 1)"
                 @keydown.enter.prevent="go(filtered[selectedIndex])">
                <div class="flex items-center gap-2.5 px-4 py-3 border-b border-zinc-200 dark:border-zinc-800">
                    <flux:icon.magnifying-glass class="w-4 h-4 text-zinc-400 shrink-0" />
                    <input x-ref="cmdInput"
                           x-model="query"
                           @input="selectedIndex = 0"
                           type="text"
                           placeholder="Ketik nama halaman atau modul... (contoh: Sales, Opname, PO)"
                           class="w-full bg-transparent text-sm text-zinc-900 dark:text-zinc-100 placeholder-zinc-400 focus:outline-none" />
                    <button type="button" @click="close()" class="text-[11px] font-semibold px-1.5 py-0.5 rounded bg-zinc-100 dark:bg-zinc-800 text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200">ESC</button>
                </div>
                <div class="max-h-80 overflow-y-auto custom-scrollbar p-2 space-y-0.5">
                    <template x-for="(item, idx) in filtered" :key="item.url">
                        <button type="button"
                                @click="go(item)"
                                @mouseenter="selectedIndex = idx"
                                :class="selectedIndex === idx ? 'bg-sky-50 dark:bg-sky-950/50 text-sky-700 dark:text-sky-300' : 'text-zinc-700 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800/60'"
                                class="w-full flex items-center justify-between gap-3 px-3 py-2 rounded-xl text-left transition-colors">
                            <span class="text-sm font-medium truncate" x-text="item.label"></span>
                            <span class="text-[11px] font-medium text-zinc-400 dark:text-zinc-500 shrink-0" x-text="item.section"></span>
                        </button>
                    </template>
                    <div x-show="filtered.length === 0" class="py-8 text-center text-xs text-zinc-500">
                        Menu tidak ditemukan untuk "<span x-text="query"></span>"
                    </div>
                </div>
            </div>
        </div>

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
