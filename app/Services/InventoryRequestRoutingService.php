<?php

namespace App\Services;

use App\Events\KanbanUpdated;
use App\Models\User;
use App\Notifications\PurchaseQueueCreatedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Inventory\Models\InventoryRequest;
use Modules\Inventory\Models\Item;
use Modules\Inventory\Models\Warehouse;
use Modules\Production\Models\ProductionOrder;
use Modules\Production\Models\ProductionRecipe;
use Modules\Purchase\Models\PurchaseQueue;

class InventoryRequestRoutingService
{
    /**
     * Alihkan permintaan barang ke Antrean Pembelian (PurchaseQueue).
     */
    public function routeToPurchase(int $requestId, ?int $actorId = null): ?PurchaseQueue
    {
        $req = InventoryRequest::with('item')->find($requestId);
        if (! $req || $req->status === 'routed') {
            return null;
        }

        $actorId = $actorId ?? auth()->id();

        $queue = PurchaseQueue::create([
            'item_id' => $req->item_id,
            'source_type' => 'inventory_request',
            'source_id' => $req->id,
            'requested_qty' => $req->requested_qty,
            'approved_qty' => $req->requested_qty,
            'status' => 'approved',
            'notes' => 'Dialihkan dari Kebutuhan Barang. Ref: '.$req->reference_number.'. Notes: '.$req->notes,
            'custom_attributes' => $req->custom_attributes,
            'custom_attachments' => $req->custom_attachments,
        ]);

        $queue->load('item.unit');
        $recipients = User::permission('purchase.queue.view')
            ->orWhereHas('roles', fn ($q) => $q->where('name', 'Super Admin'))
            ->get();

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new PurchaseQueueCreatedNotification($queue));
        }

        $req->status = 'routed';
        $req->routed_to = 'purchase';
        $req->routed_by = $actorId;
        $req->save();

        KanbanUpdated::safeDispatch('inventory_request');
        KanbanUpdated::safeDispatch('purchase_queue');

        return $queue;
    }

    /**
     * Periksa apakah permintaan barang memerlukan modal Custom BOM atau Resep terlebih dahulu.
     *
     * @return array{ready: bool, reason: string|null, request: InventoryRequest|null}
     */
    public function checkProductionReadiness(int $requestId): array
    {
        $req = InventoryRequest::with('item')->find($requestId);
        if (! $req || $req->status === 'routed') {
            return ['ready' => false, 'reason' => 'already_routed', 'request' => $req];
        }

        if (str_contains($req->notes ?? '', '[CUSTOM]')) {
            return ['ready' => false, 'reason' => 'custom_bom', 'request' => $req];
        }

        $recipeExists = ProductionRecipe::where('item_id', $req->item_id)
            ->where('is_active', true)
            ->exists();

        if (! $recipeExists) {
            return ['ready' => false, 'reason' => 'missing_recipe', 'request' => $req];
        }

        return ['ready' => true, 'reason' => null, 'request' => $req];
    }

    /**
     * Alihkan permintaan barang menjadi ProductionOrder (PROD-xxx) dengan BOM explosion.
     * Jika ada bahan baku yang requires_label = true, stok bahan TIDAK boleh dipotong otomatis.
     *
     * @return array{order: ProductionOrder|null, has_deficit: bool, has_labeled_materials: bool, auto_consumed: bool}
     */
    public function routeToProduction(
        int $requestId,
        ?int $targetQty = null,
        string $notes = '',
        bool $autoConsumeNonLabeled = false,
        ?int $actorId = null
    ): array {
        $result = DB::transaction(function () use ($requestId, $targetQty, $notes, $autoConsumeNonLabeled, $actorId) {
            $req = InventoryRequest::with('item')->lockForUpdate()->find($requestId);
            if (! $req || $req->status === 'routed') {
                return [
                    'order' => null,
                    'has_deficit' => false,
                    'has_labeled_materials' => false,
                    'auto_consumed' => false,
                ];
            }

            $qty = $targetQty ?: (int) $req->requested_qty;
            $actorId = $actorId ?? auth()->id() ?? 1;
            $orderNumber = CodeGenerator::generateNextCode(ProductionOrder::class, 'order_number', 'PROD-');

            $recipe = ProductionRecipe::where('item_id', $req->item_id)
                ->where('is_active', true)
                ->first();

            $hasDeficit = false;
            $hasLabeledMaterials = false;
            $recipeItems = collect();

            if ($recipe) {
                $recipeItems = DB::table('production_recipe_items')
                    ->join('items', 'production_recipe_items.item_id', '=', 'items.id')
                    ->where('production_recipe_id', $recipe->id)
                    ->select('production_recipe_items.*', 'items.name', 'items.requires_label')
                    ->get();

                foreach ($recipeItems as $ri) {
                    if ((bool) $ri->requires_label) {
                        $hasLabeledMaterials = true;
                    }

                    $needed = $ri->qty * $qty;
                    $stock = DB::table('item_warehouse')->where('item_id', $ri->item_id)->sum('stock') ?? 0;
                    $allocated = DB::table('item_warehouse')->where('item_id', $ri->item_id)->sum('allocated_qty') ?? 0;

                    $atp = $stock - $allocated;
                    $deficit = max(0, $needed - $atp);

                    $updated = DB::table('item_warehouse')
                        ->where('item_id', $ri->item_id)
                        ->orderBy('stock', 'desc')
                        ->limit(1)
                        ->update(['allocated_qty' => DB::raw('allocated_qty + '.$needed)]);

                    if (! $updated) {
                        $defaultWarehouseId = Warehouse::first()?->id;
                        if ($defaultWarehouseId) {
                            DB::table('item_warehouse')->insert([
                                'item_id' => $ri->item_id,
                                'warehouse_id' => $defaultWarehouseId,
                                'stock' => 0,
                                'allocated_qty' => $needed,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                        }
                    }

                    if ($deficit > 0) {
                        $hasDeficit = true;
                        InventoryRequest::create([
                            'item_id' => $ri->item_id,
                            'source_type' => 'production',
                            'reference_number' => $orderNumber,
                            'requested_qty' => $deficit,
                            'notes' => "Auto-Generated: Defisit bahan baku untuk {$orderNumber} (Produksi {$req->item->name}). Butuh: {$needed}, ATP: {$atp} (Fisik: {$stock}, Dipesan: {$allocated}).",
                            'status' => 'draft',
                            'created_by' => $actorId,
                        ]);
                    }
                }
            }

            $autoConsumed = false;
            $canAutoConsume = $autoConsumeNonLabeled
                && ! $hasDeficit
                && ! $hasLabeledMaterials
                && ! is_area_delegated('warehouse')
                && $recipeItems->isNotEmpty();

            if ($canAutoConsume) {
                $inventoryService = app(InventoryService::class);
                $consumedOk = true;
                foreach ($recipeItems as $ri) {
                    $needed = $ri->qty * $qty;
                    $warehouses = DB::table('item_warehouse')
                        ->where('item_id', $ri->item_id)
                        ->where('stock', '>', 0)
                        ->orderBy('stock', 'desc')
                        ->lockForUpdate()
                        ->get();

                    if ($warehouses->sum('stock') < $needed) {
                        $consumedOk = false;
                        break;
                    }

                    $remaining = $needed;
                    foreach ($warehouses as $wh) {
                        if ($remaining <= 0) {
                            break;
                        }
                        $deduct = min($wh->stock, $remaining);
                        $inventoryService->adjustStock(
                            (int) $ri->item_id,
                            (int) $wh->warehouse_id,
                            (float) $deduct,
                            'out',
                            $orderNumber,
                            'Pemakaian bahan otomatis Mode Solo.'
                        );

                        $decAlloc = min($wh->allocated_qty ?? 0, $deduct);
                        if ($decAlloc > 0) {
                            DB::table('item_warehouse')
                                ->where('id', $wh->id)
                                ->decrement('allocated_qty', $decAlloc);
                        }

                        $remaining -= $deduct;
                    }
                }

                $autoConsumed = $consumedOk;
            }

            if ($hasDeficit) {
                $prodStatus = 'waiting_material';
            } elseif ($autoConsumed) {
                $prodStatus = 'waiting_vendor';
            } elseif (requires_production_approval()) {
                $prodStatus = 'pending_approval';
            } else {
                $prodStatus = 'material_fulfillment';
            }

            $noteParts = array_filter([
                $notes !== '' ? 'Dialihkan ke Produksi. Notes: '.$notes : 'Dialihkan ke Produksi.',
                $req->notes ? 'Ref: '.$req->notes : null,
                $autoConsumed ? "[MaterialProgress: {$qty}]" : null,
            ]);

            $order = ProductionOrder::create([
                'order_number' => $orderNumber,
                'item_id' => $req->item_id,
                'requested_qty' => $qty,
                'reference_number' => $req->reference_number,
                'notes' => implode(' | ', $noteParts),
                'status' => $prodStatus,
                'created_by' => $actorId,
            ]);

            $req->status = 'routed';
            $req->routed_to = 'production';
            $req->routed_by = $actorId;
            $req->save();

            return [
                'order' => $order,
                'has_deficit' => $hasDeficit,
                'has_labeled_materials' => $hasLabeledMaterials,
                'auto_consumed' => $autoConsumed,
            ];
        });

        if ($result['order']) {
            KanbanUpdated::safeDispatch('inventory_request');
            KanbanUpdated::safeDispatch('production_order');
        }

        return $result;
    }

    /**
     * Hitung ringkasan visual BOM: stok fisik, ATP, estimasi HPP bahan, margin, dan kapasitas rakit.
     *
     * @param  array<int, array<string, mixed>>  $materialRows
     * @return array<string, mixed>
     */
    public function summarizeBomMetrics(array $materialRows, ?Item $productItem = null, int $multiplier = 1): array
    {
        $multiplier = max(1, $multiplier);
        $itemIds = collect($materialRows)->pluck('item_id')->filter()->unique()->values()->all();
        $itemModels = empty($itemIds)
            ? collect()
            : Item::with(['unit', 'category', 'warehouses'])->whereIn('id', $itemIds)->get()->keyBy('id');

        $enrichedItems = [];
        $totalCostUnit = 0.0;
        $maxBuildable = empty($materialRows) ? 0 : null;
        $bottleneckName = null;

        foreach ($materialRows as $index => $row) {
            $itemId = (int) ($row['item_id'] ?? 0);
            $qtyPerUnit = max(0.01, (float) ($row['qty'] ?? 1));
            $itemModel = $itemModels->get($itemId);

            $physical = $itemModel ? (float) $itemModel->warehouses->sum('pivot.stock') : 0.0;
            $atp = $itemModel ? (float) $itemModel->getATP() : 0.0;
            $unitCost = $itemModel ? (float) ($itemModel->purchase_price ?? 0) : 0.0;
            $lineCostUnit = $qtyPerUnit * $unitCost;
            $neededTotal = $qtyPerUnit * $multiplier;
            $deficitTotal = max(0.0, $neededTotal - $atp);
            $buildableUnits = (int) floor($atp / $qtyPerUnit);

            $totalCostUnit += $lineCostUnit;

            if ($maxBuildable === null || $buildableUnits < $maxBuildable) {
                $maxBuildable = $buildableUnits;
                $bottleneckName = $itemModel?->alias ?: ($itemModel?->name ?? ($row['name'] ?? null));
            }

            $status = $deficitTotal <= 0
                ? 'sufficient'
                : ($atp > 0 ? 'low' : 'empty');

            $enrichedItems[$index] = [
                'physical' => $physical,
                'atp' => $atp,
                'unit_cost' => $unitCost,
                'line_cost_unit' => $lineCostUnit,
                'line_cost_total' => $lineCostUnit * $multiplier,
                'needed_total' => $neededTotal,
                'deficit_total' => $deficitTotal,
                'buildable_units' => $buildableUnits,
                'requires_label' => (bool) ($itemModel?->requires_label ?? false),
                'category_name' => $itemModel?->category?->name,
                'unit_name' => $itemModel?->unit?->name ?? ($row['unit'] ?? 'pcs'),
                'alias' => $itemModel?->alias ?? ($row['alias'] ?? null),
                'code' => $itemModel?->code ?? ($row['code'] ?? '-'),
                'name' => $itemModel?->name ?? ($row['name'] ?? '-'),
                'image' => $itemModel?->image ?? ($row['image'] ?? null),
                'status' => $status,
            ];
        }

        $sellingPrice = $productItem ? (float) ($productItem->selling_price ?? 0) : 0.0;
        $totalCostBatch = $totalCostUnit * $multiplier;

        return [
            'items' => $enrichedItems,
            'total_components' => count($materialRows),
            'total_cost_unit' => $totalCostUnit,
            'total_cost_batch' => $totalCostBatch,
            'selling_price' => $sellingPrice,
            'estimated_margin' => $sellingPrice - $totalCostUnit,
            'cost_ratio_pct' => $sellingPrice > 0 ? min(100, round(($totalCostUnit / $sellingPrice) * 100, 1)) : 0.0,
            'max_buildable_units' => $maxBuildable ?? 0,
            'bottleneck_name' => $bottleneckName,
        ];
    }
}
