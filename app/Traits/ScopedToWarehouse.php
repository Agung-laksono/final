<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Production\Models\ProductionOrder;

trait ScopedToWarehouse
{
    /**
     * Boot the ScopedToWarehouse trait for a model.
     *
     * @return void
     */
    protected static function bootScopedToWarehouse()
    {
        static::addGlobalScope('warehouse_scope', function (Builder $builder) {
            // Ensure we are in a web context with an authenticated user
            if (auth()->check()) {
                $user = auth()->user();

                // Roles that bypass the warehouse filter
                if ($user->hasAnyRole(['Super Admin', 'Manager'])) {
                    return;
                }

                // Production staff see production orders (which often have target_warehouse_id = null during production)
                if ($builder->getModel() instanceof ProductionOrder
                    && $user->hasAnyRole(['Kepala Produksi', 'Staf Produksi', 'Staf Gudang PPIC'])) {
                    return;
                }

                // Get the warehouse IDs assigned to this user using DB::table to prevent infinite loop
                // (if we use Eloquent, it triggers this global scope again on Warehouse model)
                $allowedWarehouseIds = DB::table('user_warehouse')
                    ->where('user_id', $user->id)
                    ->pluck('warehouse_id')
                    ->toArray();

                // If business only operates 1 warehouse and staff hasn't been explicitly scoped yet, allow that sole warehouse
                if (empty($allowedWarehouseIds) && DB::table('warehouses')->count() === 1) {
                    $allowedWarehouseIds = DB::table('warehouses')->pluck('id')->toArray();
                }

                // Determine which column to filter by. Defaults to 'warehouse_id'.
                // A model can override this by defining a WAREHOUSE_SCOPE_COLUMN constant.
                $column = defined('static::WAREHOUSE_SCOPE_COLUMN') ? static::WAREHOUSE_SCOPE_COLUMN : 'warehouse_id';
                $qualifiedColumn = $builder->getModel()->getTable().'.'.$column;

                if (defined('static::ALLOW_NULL_WAREHOUSE_SCOPE') && static::ALLOW_NULL_WAREHOUSE_SCOPE) {
                    $builder->where(function ($q) use ($qualifiedColumn, $allowedWarehouseIds) {
                        $q->whereNull($qualifiedColumn);
                        if (! empty($allowedWarehouseIds)) {
                            $q->orWhereIn($qualifiedColumn, $allowedWarehouseIds);
                        }
                    });

                    return;
                }

                // Apply the whereIn filter
                $builder->whereIn($qualifiedColumn, $allowedWarehouseIds);
            }
        });
    }
}
