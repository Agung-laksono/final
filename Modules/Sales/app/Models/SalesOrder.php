<?php

namespace Modules\Sales\Models;

use App\Models\Brand;
use App\Models\User;
use App\Traits\SearchableAiKnowledge;
use App\Traits\UpdatesMenuBadges;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Modules\Inventory\Models\InventoryRequest;
use Modules\Inventory\Models\Item;
use Modules\Production\Models\ProductionOrder;
use Modules\Purchase\Models\Vendor;

class SalesOrder extends Model
{
    use HasFactory, SearchableAiKnowledge, UpdatesMenuBadges;

    protected $guarded = ['id'];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function items()
    {
        return $this->hasMany(SalesOrderItem::class);
    }

    public function fulfillments()
    {
        return $this->hasMany(SalesOrderFulfillment::class);
    }

    public function payments()
    {
        return $this->hasMany(SalesPayment::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function brand()
    {
        return $this->belongsTo(Brand::class);
    }

    public function courierVendor()
    {
        return $this->belongsTo(Vendor::class, 'courier_vendor_id');
    }

    public function mergedInto()
    {
        return $this->belongsTo(SalesOrder::class, 'merged_into_so_id');
    }

    public function mergedOrders()
    {
        return $this->hasMany(SalesOrder::class, 'merged_into_so_id');
    }

    public function inventoryRequests()
    {
        return $this->hasMany(InventoryRequest::class, 'reference_number', 'so_number');
    }

    public function productionOrders()
    {
        return $this->hasMany(ProductionOrder::class, 'reference_number', 'so_number');
    }

    /**
     * Ringkasan progres ujung-ke-ujung (Order -> Produksi/Pengadaan -> Pengiriman -> Selesai).
     *
     * @return array<string, mixed>
     */
    public function getTrackingSummary(): array
    {
        $pendingRequests = $this->inventoryRequests()->whereIn('status', ['draft', 'review'])->count();
        $productions = $this->productionOrders()->where('status', '!=', 'archived')->get();
        $activeProductions = $productions->where('status', '!=', 'completed')->count();
        $completedProductions = $productions->where('status', 'completed')->count();

        $step = match ($this->status) {
            'draft', 'pending_approval' => 1,
            'processing' => ($activeProductions > 0 || $pendingRequests > 0) ? 2 : 2,
            'packing', 'ready_to_ship', 'pending_outbound' => 3,
            'shipping', 'arrived', 'completed' => 4,
            default => 1,
        };

        return [
            'step' => $step,
            'pending_requests' => $pendingRequests,
            'total_productions' => $productions->count(),
            'active_productions' => $activeProductions,
            'completed_productions' => $completedProductions,
        ];
    }

    public function recalculateTotal(): void
    {
        $itemsTotal = $this->items()->sum(\DB::raw('unit_price * qty'));
        $this->total_amount = $itemsTotal + $this->shipping_fee + $this->packing_fee + $this->tax - $this->discount;
        $this->save();
    }

    /**
     * Ringkasan status pembayaran berdasarkan verifikasi Finance.
     *
     * @return array<string, float|string>
     */
    public function getPaymentSummary(): array
    {
        $payments = $this->relationLoaded('payments')
            ? $this->payments
            : $this->payments()->get();

        $verified = (float) $payments->where('status', 'verified')->sum('amount');
        $pending = (float) $payments->where('status', 'pending')->sum('amount');
        $rejected = (float) $payments->where('status', 'rejected')->sum('amount');

        $totalAmount = (float) $this->total_amount;

        return [
            'total_amount' => $totalAmount,
            'verified' => $verified,
            'pending' => $pending,
            'rejected' => $rejected,
            'remaining_verified' => max(0.0, $totalAmount - $verified),
            'remaining_after_pending' => max(0.0, $totalAmount - ($verified + $pending)),
            'effective_status' => $verified <= 0 ? 'unpaid' : ($verified >= $totalAmount ? 'paid' : 'partial'),
        ];
    }

    public function recalculatePaymentStatus(): void
    {
        $totalPaid = (float) $this->payments()->where('status', 'verified')->sum('amount');
        if ($totalPaid <= 0) {
            $this->payment_status = 'unpaid';
        } elseif ($totalPaid >= $this->total_amount) {
            $this->payment_status = 'paid';
        } else {
            $this->payment_status = 'partial';
        }
        $this->save();
    }

    public function getShippingRecipientNameAttribute()
    {
        return ! empty($this->recipient_name) ? $this->recipient_name : ($this->customer?->name ?? 'Pelanggan');
    }

    public function getShippingRecipientPhoneAttribute()
    {
        return ! empty($this->recipient_phone) ? $this->recipient_phone : ($this->customer?->phone ?? '-');
    }

    public function getFullShippingAddressAttribute()
    {
        if (! empty($this->shipping_address)) {
            return $this->shipping_address;
        }

        if (! $this->customer) {
            return '-';
        }

        $parts = array_filter([
            $this->customer->address,
            $this->customer->village,
            $this->customer->district,
            $this->customer->city,
            $this->customer->province,
        ]);

        return ! empty($parts) ? implode(', ', $parts) : '-';
    }

    /**
     * Memeriksa ketersediaan stok (ATP) untuk semua item di SO ini.
     * Jika terjadi defisit, sistem akan otomatis membuat InventoryRequest.
     * Mengembalikan boolean true jika ada defisit yang memicu pembuatan request baru.
     */
    public function checkStockAndCreateInventoryRequests(): bool
    {
        $hasDeficit = false;

        Log::info("checkStockAndCreateInventoryRequests dimulai untuk SO: {$this->so_number}");

        // Selalu paksa load dari database untuk memastikan kita mendapat item terbaru (baru saja diinsert)
        $this->load('items');

        foreach ($this->items as $item) {
            $itemModel = Item::find($item->item_id);

            // Kita pass $this->id ke getATP agar SO yang saat ini sedang diproses
            // TIDAK dihitung sebagai beban (karena kita sedang mengecek defisit untuk memenuhinya).
            $actualAtp = $itemModel ? $itemModel->getATP($this->id) : 0;

            Log::info("Item: {$item->item_id}, QTY Req: {$item->qty}, Actual ATP (tanpa SO ini): {$actualAtp}");

            if ($item->qty > $actualAtp) {
                $deficit = $item->qty - $actualAtp;

                // Pastikan belum ada antrean untuk item ini dari SO ini
                $existingRequest = InventoryRequest::where('item_id', $item->item_id)
                    ->where('source_type', 'sales')
                    ->where('reference_number', $this->so_number)
                    ->exists();

                Log::info("Deficit: {$deficit}, Existing: ".($existingRequest ? 'true' : 'false'));

                if (! $existingRequest) {
                    InventoryRequest::create([
                        'item_id' => $item->item_id,
                        'source_type' => 'sales',
                        'reference_number' => $this->so_number,
                        'requested_qty' => $deficit,
                        'notes' => 'Defisit stok untuk pesanan pelanggan (ATP: '.$actualAtp.', Dipesan: '.$item->qty.')'.
                                   (! empty($item->custom_attributes) || ! empty($item->custom_attachments) ? ' [CUSTOM]' : ''),
                        'status' => 'draft',
                    ]);
                    $hasDeficit = true;
                    Log::info("Created InventoryRequest for {$deficit} qty.");
                }
            }
        }

        return $hasDeficit;
    }

    /**
     * Menandai Sales Order selesai, menutup tiket permintaan barang yang menggantung,
     * dan melepaskan label barcode yang sempat ter-booking bila ditutup secara paksa.
     *
     * @return array{closed_requests: int, released_labels: int}
     */
    public function completeOrder(string $notes = '', bool $isForce = false, ?string $actorName = null): array
    {
        return \Illuminate\Support\Facades\DB::transaction(function () use ($notes, $isForce, $actorName) {
            $trimmedNotes = trim($notes);
            if ($isForce) {
                $who = $actorName ?: (auth()->user()?->name ?? 'Super Admin');
                $stamp = "[Paksa Selesai oleh {$who} - ".now()->format('d/m/Y H:i').']';
                $line = $trimmedNotes !== '' ? "{$stamp}: {$trimmedNotes}" : $stamp;
                $this->notes = trim((string) $this->notes) !== '' ? $this->notes."\n".$line : $line;
            } elseif ($trimmedNotes !== '') {
                $line = '[Catatan Penutupan]: '.$trimmedNotes;
                $this->notes = trim((string) $this->notes) !== '' ? $this->notes."\n".$line : $line;
            }

            $this->status = 'completed';
            $this->save();

            $closedRequests = 0;
            $pendingRequests = InventoryRequest::where('reference_number', $this->so_number)
                ->whereIn('status', ['draft', 'review'])
                ->get();

            foreach ($pendingRequests as $req) {
                $req->status = 'archived';
                $reqNote = $isForce ? '[Ditutup otomatis: SO Paksa Selesai]' : '[Ditutup otomatis: SO Selesai]';
                $req->notes = trim((string) $req->notes) !== '' ? $req->notes."\n".$reqNote : $reqNote;
                $req->save();
                $closedRequests++;
            }

            $releasedLabels = 0;
            if ($isForce) {
                $labelIds = SalesOrderFulfillment::where('sales_order_id', $this->id)
                    ->whereNotNull('item_label_id')
                    ->pluck('item_label_id');

                if ($labelIds->isNotEmpty()) {
                    $releasedLabels = \Modules\Inventory\Models\ItemLabel::whereIn('id', $labelIds)
                        ->where('status', 'booked')
                        ->update(['status' => 'in_stock']);
                }
            }

            return [
                'closed_requests' => $closedRequests,
                'released_labels' => $releasedLabels,
            ];
        });
    }
}
