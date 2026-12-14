<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Route;

class LoginRedirectService
{
    /**
     * Peta role ke kelompok divisi agar multi-role dalam satu divisi tetap
     * mendarat di ruang kerja divisinya, sedangkan lintas divisi ke dashboard.
     *
     * @var array<string, string>
     */
    private const ROLE_TO_DIVISION = [
        'Kepala Sales' => 'sales',
        'Staf Sales' => 'sales',
        'Kepala Purchasing' => 'purchase',
        'Staf Purchasing' => 'purchase',
        'Kepala Gudang' => 'warehouse',
        'Staf Gudang' => 'warehouse',
        'Staf Gudang PPIC' => 'warehouse',
        'Staf Gudang Fulfillment' => 'warehouse',
        'Kepala Produksi' => 'production',
        'Staf Produksi' => 'production',
        'Kepala Finance' => 'finance',
        'Staf Finance' => 'finance',
        'Kepala Marketing' => 'marketing',
        'Staf Marketing' => 'marketing',
    ];

    /**
     * Kandidat rute tujuan utama per divisi beserta permission yang disyaratkan.
     *
     * @var array<string, array<int, array{route: string, permission: string|null}>>
     */
    private const DIVISION_LANDING_CANDIDATES = [
        'sales' => [
            ['route' => 'sales.orders.index', 'permission' => 'sales.order.view'],
        ],
        'purchase' => [
            ['route' => 'purchase.orders.kanban', 'permission' => 'purchase.order.view'],
        ],
        'warehouse' => [
            ['route' => 'inventory.items', 'permission' => 'inventory.item.view'],
        ],
        'production' => [
            ['route' => 'production.orders', 'permission' => 'production.order.view'],
        ],
        'finance' => [
            ['route' => 'finance.inbox', 'permission' => 'finance.inbox.view'],
            ['route' => 'finance.dashboard', 'permission' => 'finance.dashboard.view'],
        ],
        'marketing' => [
            ['route' => 'dashboard', 'permission' => null],
        ],
    ];

    /**
     * Tentukan URL tujuan setelah user berhasil login berdasarkan mode usaha dan role.
     */
    public static function resolveUrl(?User $user): string
    {
        $dashboardUrl = Route::has('dashboard') ? route('dashboard') : '/dashboard';

        if (! $user || is_solo_mode() || $user->hasAnyRole(['Super Admin', 'Manager'])) {
            return $dashboardUrl;
        }

        $roles = $user->getRoleNames();
        if ($roles->isEmpty()) {
            return $dashboardUrl;
        }

        $divisions = [];
        foreach ($roles as $roleName) {
            $division = self::ROLE_TO_DIVISION[$roleName] ?? null;
            if (! $division) {
                return $dashboardUrl;
            }
            $divisions[$division] = true;
        }

        // User dengan lebih dari satu kelompok divisi diarahkan ke Dashboard / Staff Workbench
        if (count($divisions) !== 1) {
            return $dashboardUrl;
        }

        $singleDivision = array_key_first($divisions);
        foreach (self::DIVISION_LANDING_CANDIDATES[$singleDivision] ?? [] as $candidate) {
            $routeName = $candidate['route'];
            $permission = $candidate['permission'];

            if (
                Route::has($routeName)
                && (! $permission || $user->can($permission))
                && NavigationService::isRouteVisibleInCurrentMode($routeName)
            ) {
                return route($routeName);
            }
        }

        return $dashboardUrl;
    }
}
