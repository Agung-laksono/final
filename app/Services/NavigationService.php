<?php

namespace App\Services;

use App\Models\NavigationItem;
use Illuminate\Support\Facades\Cache;

class NavigationService
{
    /**
     * Rute handoff antar-divisi yang disembunyikan ketika area gudang belum didelegasikan.
     */
    protected const WAREHOUSE_HANDOFF_ROUTES = [
        'inventory.dispatch',
        'inventory.production-receipts',
        'inventory.fulfillments',
        'inventory.sales-deliveries',
    ];

    /**
     * Rute handoff keuangan yang disembunyikan ketika area finance belum didelegasikan.
     */
    protected const FINANCE_HANDOFF_ROUTES = [
        'finance.inbox',
        'finance.transfers',
    ];

    /**
     * Ambil semua item navigasi aktif, dikelompokkan per section.
     * Hasilnya di-cache untuk performa.
     */
    public static function getGrouped(): array
    {
        return Cache::remember('navigation_items_grouped', 60 * 60, function () {
            return NavigationItem::active()
                ->orderBy('sort_order')
                ->get()
                ->groupBy('section')
                ->toArray();
        });
    }

    /**
     * Cek apakah suatu route menu perlu ditampilkan pada mode operasional saat ini.
     */
    public static function isRouteVisibleInCurrentMode(string $routeName): bool
    {
        if (in_array($routeName, self::WAREHOUSE_HANDOFF_ROUTES, true) && ! is_area_delegated('warehouse')) {
            return false;
        }

        if (in_array($routeName, self::FINANCE_HANDOFF_ROUTES, true) && ! is_area_delegated('finance')) {
            return false;
        }

        if (str_starts_with($routeName, 'production.') && ! is_production_enabled()) {
            return false;
        }

        return true;
    }
}
