<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BusinessModeService
{
    public const MODE_SOLO = 'solo';

    public const MODE_GRADUAL = 'gradual';

    public const MODE_TEAM = 'team';

    public const AREAS = ['sales', 'warehouse', 'production', 'purchase', 'finance'];

    /**
     * Get the active operational mode ('solo', 'gradual', or 'team').
     */
    public function getMode(): string
    {
        return Cache::remember('business_mode_active', 86400, function () {
            try {
                if (! Schema::hasTable('settings')) {
                    return self::MODE_SOLO;
                }

                $mode = Setting::where('key', 'business_mode')->value('value');

                return in_array($mode, [self::MODE_SOLO, self::MODE_GRADUAL, self::MODE_TEAM], true)
                    ? $mode
                    : self::MODE_SOLO;
            } catch (\Throwable) {
                return self::MODE_SOLO;
            }
        });
    }

    /**
     * Persist operational mode and clear cached workflow/navigation state.
     */
    public function setMode(string $mode): void
    {
        if (! in_array($mode, [self::MODE_SOLO, self::MODE_GRADUAL, self::MODE_TEAM], true)) {
            $mode = self::MODE_SOLO;
        }

        Setting::updateOrCreate(['key' => 'business_mode'], ['value' => $mode]);
        $this->clearCache();
    }

    public function isSoloMode(): bool
    {
        return $this->getMode() === self::MODE_SOLO;
    }

    public function isGradualMode(): bool
    {
        return $this->getMode() === self::MODE_GRADUAL;
    }

    public function isTeamMode(): bool
    {
        return $this->getMode() === self::MODE_TEAM;
    }

    /**
     * Determine whether a specific operational area is delegated to dedicated staff.
     */
    public function isAreaDelegated(string $area): bool
    {
        $mode = $this->getMode();

        if ($mode === self::MODE_SOLO) {
            return false;
        }

        if ($mode === self::MODE_TEAM) {
            return true;
        }

        if (! in_array($area, self::AREAS, true)) {
            return false;
        }

        return Cache::remember("business_mode_delegated_{$area}", 86400, function () use ($area) {
            try {
                if (! Schema::hasTable('settings')) {
                    return false;
                }

                $value = Setting::where('key', "delegated_{$area}")->value('value');

                return filter_var($value, FILTER_VALIDATE_BOOLEAN);
            } catch (\Throwable) {
                return false;
            }
        });
    }

    /**
     * Update delegation flag for a specific area in gradual mode.
     */
    public function setAreaDelegated(string $area, bool $delegated): void
    {
        if (! in_array($area, self::AREAS, true)) {
            return;
        }

        Setting::updateOrCreate(
            ['key' => "delegated_{$area}"],
            ['value' => $delegated ? '1' : '0']
        );

        Cache::forget("business_mode_delegated_{$area}");
        Cache::forget('navigation_items_grouped');
    }

    /**
     * Whether production tracking is enabled (always enabled if delegated or team mode).
     */
    public function isProductionEnabled(): bool
    {
        if ($this->isTeamMode() || $this->isAreaDelegated('production')) {
            return true;
        }

        return Cache::remember('business_mode_solo_enable_production', 86400, function () {
            try {
                if (! Schema::hasTable('settings')) {
                    return true;
                }

                $val = Setting::where('key', 'solo_enable_production')->value('value');

                return $val === null ? true : filter_var($val, FILTER_VALIDATE_BOOLEAN);
            } catch (\Throwable) {
                return true;
            }
        });
    }

    /**
     * Clear all mode and navigation caches.
     */
    public function clearCache(): void
    {
        Cache::forget('business_mode_active');
        Cache::forget('business_mode_solo_enable_production');
        Cache::forget('navigation_items_grouped');

        foreach (self::AREAS as $area) {
            Cache::forget("business_mode_delegated_{$area}");
        }
    }

    /**
     * Ensure minimal default master records exist for Solo Mode so new businesses can start immediately.
     *
     * @return array<string, int|null>
     */
    public function ensureSoloDefaults(?int $userId = null): array
    {
        $created = [
            'warehouse_id' => null,
            'brand_id' => null,
            'finance_account_id' => null,
            'unit_id' => null,
            'category_id' => null,
            'type_id' => null,
        ];

        $actorId = $userId ?? auth()->id();

        try {
            if (Schema::hasTable('warehouses')) {
                $warehouseId = DB::table('warehouses')->value('id');
                if (! $warehouseId) {
                    $warehouseId = DB::table('warehouses')->insertGetId([
                        'code' => 'WH-MAIN',
                        'name' => 'Gudang Utama',
                        'address' => 'Lokasi Utama Usaha',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                $created['warehouse_id'] = (int) $warehouseId;
            }

            if (Schema::hasTable('brands')) {
                $brandId = Brand::query()->value('id');
                if (! $brandId) {
                    $brandName = Setting::get('pwa_name', 'Usaha Saya') ?: 'Usaha Saya';
                    $brand = Brand::create([
                        'name' => $brandName,
                        'tagline' => 'Profil Utama Usaha',
                    ]);
                    $brandId = $brand->id;
                }
                $created['brand_id'] = (int) $brandId;
            }

            if (Schema::hasTable('finance_accounts')) {
                $accountId = DB::table('finance_accounts')->where('is_active', true)->value('id')
                    ?? DB::table('finance_accounts')->value('id');
                if (! $accountId) {
                    $accountId = DB::table('finance_accounts')->insertGetId([
                        'name' => 'Kas Utama',
                        'type' => 'cash',
                        'current_balance' => 0,
                        'user_id' => $actorId,
                        'is_active' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                $created['finance_account_id'] = (int) $accountId;
            }

            if (Schema::hasTable('units')) {
                $unitId = DB::table('units')->value('id');
                if (! $unitId) {
                    $unitId = DB::table('units')->insertGetId([
                        'name' => 'Pcs',
                        'symbol' => 'pcs',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                $created['unit_id'] = (int) $unitId;
            }

            if (Schema::hasTable('categories')) {
                $categoryId = DB::table('categories')->value('id');
                if (! $categoryId) {
                    $categoryId = DB::table('categories')->insertGetId([
                        'name' => 'Umum',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                $created['category_id'] = (int) $categoryId;
            }

            if (Schema::hasTable('types')) {
                $typeId = DB::table('types')->value('id');
                if (! $typeId) {
                    $typeId = DB::table('types')->insertGetId([
                        'name' => 'Produk Jadi',
                        'description' => 'Tipe produk default',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                $created['type_id'] = (int) $typeId;
            }
        } catch (\Throwable) {
            // Safe fallback if database is not yet migrated
        }

        return $created;
    }

    /**
     * Return the default warehouse ID when there is only one warehouse or fallback is requested.
     */
    public function getDefaultWarehouseId(bool $fallbackToFirst = true): ?int
    {
        if (! Schema::hasTable('warehouses')) {
            return null;
        }

        $count = DB::table('warehouses')->count();
        if ($count === 1 || ($count > 1 && $fallbackToFirst)) {
            $id = DB::table('warehouses')->orderBy('id')->value('id');

            return $id ? (int) $id : null;
        }

        return null;
    }

    /**
     * Return the single warehouse ID only if the business operates with exactly 1 warehouse.
     */
    public function getSingleWarehouseId(): ?int
    {
        if (! Schema::hasTable('warehouses')) {
            return null;
        }

        if (DB::table('warehouses')->count() === 1) {
            $id = DB::table('warehouses')->value('id');

            return $id ? (int) $id : null;
        }

        return null;
    }

    /**
     * Return the default active finance account ID when there is only one or fallback is requested.
     */
    public function getDefaultAccountId(bool $fallbackToFirst = true): ?int
    {
        if (! Schema::hasTable('finance_accounts')) {
            return null;
        }

        $query = DB::table('finance_accounts')->where('is_active', true);
        $count = (clone $query)->count();

        if ($count === 1 || ($count > 1 && $fallbackToFirst)) {
            $id = $query->orderBy('id')->value('id');

            return $id ? (int) $id : null;
        }

        return null;
    }
}
