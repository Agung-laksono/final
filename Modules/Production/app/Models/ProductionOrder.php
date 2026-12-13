<?php

namespace Modules\Production\Models;

use App\Models\User;
use App\Traits\ScopedToWarehouse;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Inventory\Models\Item;
use Modules\Inventory\Models\Warehouse;
use Modules\Purchase\Models\PurchaseOrder;

// use Modules\Production\Database\Factories\ProductionOrderFactory;

class ProductionOrder extends Model
{
    use \App\Traits\SearchableAiKnowledge, \App\Traits\UpdatesMenuBadges, HasFactory, ScopedToWarehouse;

    public const WAREHOUSE_SCOPE_COLUMN = 'target_warehouse_id';

    public const ALLOW_NULL_WAREHOUSE_SCOPE = true;

    protected $guarded = ['id'];

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function histories()
    {
        return $this->hasMany(ProductionOrderHistory::class);
    }

    public function targetWarehouse()
    {
        return $this->belongsTo(Warehouse::class, 'target_warehouse_id');
    }

    public function getCompletedPhasesAttribute()
    {
        $completedPhases = [];

        if ($this->notes) {
            if (preg_match_all('/\[History:\s*(.*?)\s*\|\s*(.*?)\]/', $this->notes, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    $completedPhases[] = [
                        'phase' => $match[1],
                        'vendor' => $match[2],
                    ];
                }
            }
            if (preg_match_all('/\[Ex:\s*(.*?)\]/', $this->notes, $matchesEx)) {
                foreach ($matchesEx[1] as $phase) {
                    $completedPhases[] = [
                        'phase' => $phase,
                        'vendor' => 'Unknown',
                    ];
                }
            }
        }

        return $completedPhases;
    }

    public function getPhaseColorAttribute()
    {
        if (! $this->phase_type) {
            return 'zinc';
        }

        return match ($this->phase_type) {
            'finishing' => 'purple',
            'jok' => 'blue',
            'rakit' => 'amber',
            default => 'zinc'
        };
    }

    // protected static function newFactory(): ProductionOrderFactory
    // {
    //     // return ProductionOrderFactory::new();
    // }
}
