<?php
use Illuminate\Support\Facades\Storage;
use function Livewire\Volt\{state, on};
use Modules\Sales\Models\SalesOrder;

state([
    'show' => false,
    'showRejectConfirm' => false,
    'orderId' => null,
    'order' => null,
    'notes' => '',
]);

on(['open-approval-modal' => function ($orderId) {
    $this->orderId = $orderId;
    $this->order = SalesOrder::with([
        'customer',
        'creator',
        'brand',
        'courierVendor',
        'payments.financeAccount',
        'payments.verifier',
        'payments.creator',
        'items.item.unit',
        'items.item.warehouses',
    ])->find($orderId);
    $this->notes = '';
    $this->showRejectConfirm = false;
    $this->show = true;
}]);

$appendDecisionNote = function (string $label): void {
    $trimmedNotes = trim((string) $this->notes);
    if ($trimmedNotes === '' || ! $this->order) {
        return;
    }

    $stamp = '[' . auth()->user()->name . ' - ' . now()->format('d/m/Y H:i') . " ({$label})]: " . $trimmedNotes;
    $this->order->notes = trim((string) $this->order->notes) !== ''
        ? $this->order->notes . "\n" . $stamp
        : $stamp;
};

$notifyCreator = function (): void {
    if (! $this->order?->created_by) {
        return;
    }

    $creator = \App\Models\User::find($this->order->created_by);
    if ($creator && $creator->id !== auth()->id()) {
        $creator->notify(new \App\Notifications\SalesOrderStatusChangedNotification($this->order, auth()->user()));
    }
};

$approve = function () {
    abort_unless(auth()->user()->can('sales.approve.update'), 403);

    if ($this->order) {
        $hasDeficit = $this->order->checkStockAndCreateInventoryRequests();

        $this->order->status = 'processing';
        $this->appendDecisionNote('Disetujui');
        $this->order->save();

        $this->notifyCreator();

        $this->dispatch('status-updated');
        \App\Events\KanbanUpdated::safeDispatch('sales_order');
        if ($hasDeficit) {
            \App\Events\KanbanUpdated::safeDispatch('inventory_request');
        }
        $this->showRejectConfirm = false;
        $this->show = false;
        \Flux::toast('Pesanan disetujui, lanjut ke pemrosesan gudang.', variant: 'success');
    }
};

$reject = function () {
    abort_unless(auth()->user()->can('sales.approve.update'), 403);

    if ($this->order) {
        $this->order->status = 'rejected';
        $this->appendDecisionNote('Ditolak');
        $this->order->save();

        $this->notifyCreator();

        $this->dispatch('status-updated');
        \App\Events\KanbanUpdated::safeDispatch('sales_order');
        $this->showRejectConfirm = false;
        $this->show = false;
        \Flux::toast('Pesanan ditolak dan dipindahkan ke kolom Dibatalkan.', variant: 'danger');
    }
};

$redirectToEdit = function ($orderId) {
    session()->flash('allow_edit_so_' . $orderId, true);
    $this->redirect(route('sales.orders.create', $orderId), navigate: true);
};

?>

<div>
<flux:modal wire:model="show" class="w-full md:w-[46rem] md:max-w-3xl">
    @if($order)
        @php
            $paymentSummary = $order->getPaymentSummary();
            $verifiedPayment = (float) $paymentSummary['verified'];
            $pendingPayment = (float) $paymentSummary['pending'];
            $rejectedPayment = (float) $paymentSummary['rejected'];
            $sisaTervalidasi = (float) $paymentSummary['remaining_verified'];
            $estimasiSisa = (float) $paymentSummary['remaining_after_pending'];
            $effectivePayStatus = $paymentSummary['effective_status'];
            $itemsSubtotal = (float) $order->items->sum('subtotal');

            $payTheme = match ($effectivePayStatus) {
                'paid' => [
                    'box' => 'bg-emerald-50 dark:bg-emerald-950/30 border-emerald-200 dark:border-emerald-900/60',
                    'label' => 'text-emerald-800/80 dark:text-emerald-300/80',
                    'amount' => 'text-emerald-700 dark:text-emerald-400',
                    'badgeColor' => 'green',
                    'badgeText' => 'LUNAS',
                ],
                'partial' => [
                    'box' => 'bg-amber-50 dark:bg-amber-950/30 border-amber-200 dark:border-amber-900/60',
                    'label' => 'text-amber-800/80 dark:text-amber-300/80',
                    'amount' => 'text-amber-700 dark:text-amber-400',
                    'badgeColor' => 'amber',
                    'badgeText' => 'DP / SEBAGIAN',
                ],
                default => [
                    'box' => $pendingPayment > 0
                        ? 'bg-amber-50/70 dark:bg-amber-950/20 border-amber-200 dark:border-amber-900/60'
                        : 'bg-red-50 dark:bg-red-950/30 border-red-200 dark:border-red-900/60',
                    'label' => $pendingPayment > 0
                        ? 'text-amber-800/80 dark:text-amber-300/80'
                        : 'text-red-800/80 dark:text-red-300/80',
                    'amount' => $pendingPayment > 0
                        ? 'text-amber-700 dark:text-amber-400'
                        : 'text-red-700 dark:text-red-400',
                    'badgeColor' => 'red',
                    'badgeText' => 'BELUM BAYAR',
                ],
            };

            $deadlineMeta = null;
            if ($order->deadline) {
                $deadlineDate = \Carbon\Carbon::parse($order->deadline)->startOfDay();
                $today = \Carbon\Carbon::now()->startOfDay();
                $diffDays = (int) $today->diffInDays($deadlineDate, false);

                if ($diffDays < 0) {
                    $deadlineMeta = [
                        'date' => $deadlineDate->translatedFormat('d M Y'),
                        'note' => 'Terlewat ' . abs($diffDays) . ' hari',
                        'class' => 'bg-red-50 text-red-700 border-red-200 dark:bg-red-950/40 dark:text-red-300 dark:border-red-800',
                    ];
                } elseif ($diffDays === 0) {
                    $deadlineMeta = [
                        'date' => $deadlineDate->translatedFormat('d M Y'),
                        'note' => 'Hari ini',
                        'class' => 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800',
                    ];
                } elseif ($diffDays <= 3) {
                    $deadlineMeta = [
                        'date' => $deadlineDate->translatedFormat('d M Y'),
                        'note' => 'Sisa ' . $diffDays . ' hari',
                        'class' => 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800',
                    ];
                } else {
                    $deadlineMeta = [
                        'date' => $deadlineDate->translatedFormat('d M Y'),
                        'note' => 'Sisa ' . $diffDays . ' hari',
                        'class' => 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800',
                    ];
                }
            }

            $courierName = $order->courierVendor?->name ?: $order->courier_vendor;
            $hasCustomAddress = !empty($order->shipping_address) || !empty($order->recipient_name) || !empty($order->recipient_phone);

            $totalDeficitItems = 0;
            $itemStockSummaries = [];
            foreach ($order->items as $soItem) {
                $physicalStock = (float) ($soItem->item?->warehouses?->sum('pivot.stock') ?? 0);
                $atpStock = (float) ($soItem->item ? $soItem->item->getATP($order->id) : 0);
                $deficitQty = max(0, (float) $soItem->qty - $atpStock);
                if ($deficitQty > 0) {
                    $totalDeficitItems++;
                }
                $itemStockSummaries[$soItem->id] = [
                    'physical' => $physicalStock,
                    'atp' => $atpStock,
                    'deficit' => $deficitQty,
                ];
            }
        @endphp

        <div class="p-4 sm:p-6">
            {{-- Header --}}
            <div class="flex items-start gap-3 pb-4 border-b border-zinc-200 dark:border-zinc-700">
                <div class="shrink-0 w-10 h-10 bg-amber-100 dark:bg-amber-900/40 text-amber-600 dark:text-amber-400 rounded-full flex items-center justify-center">
                    <flux:icon.clipboard-document-check class="w-5 h-5" />
                </div>
                <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <flux:heading size="lg">Persetujuan Pesanan</flux:heading>
                        <span class="font-mono text-xs font-bold px-2 py-0.5 rounded bg-zinc-100 dark:bg-zinc-800 text-zinc-800 dark:text-zinc-200 border border-zinc-200 dark:border-zinc-700">
                            {{ $order->so_number }}
                        </span>
                        @if($order->brand)
                            <span class="text-[11px] font-semibold px-2 py-0.5 rounded bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">
                                {{ $order->brand->name }}
                            </span>
                        @endif
                        @if($order->pajak || (float) $order->tax > 0)
                            <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800">
                                PPN
                            </span>
                        @endif
                    </div>

                    <div class="mt-2 flex items-center gap-2 flex-wrap text-xs">
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300 border border-zinc-200 dark:border-zinc-700">
                            <flux:icon.calendar class="w-3.5 h-3.5 text-zinc-400" />
                            Order: {{ \Carbon\Carbon::parse($order->order_date)->translatedFormat('d M Y') }}
                        </span>

                        @if($deadlineMeta)
                            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md border font-semibold {{ $deadlineMeta['class'] }}">
                                <flux:icon.clock class="w-3.5 h-3.5" />
                                Deadline: {{ $deadlineMeta['date'] }} ({{ $deadlineMeta['note'] }})
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-zinc-50 dark:bg-zinc-800/60 text-zinc-400 border border-zinc-200 dark:border-zinc-700 italic">
                                <flux:icon.clock class="w-3.5 h-3.5" />
                                Deadline: Tidak ditentukan
                            </span>
                        @endif

                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300 border border-zinc-200 dark:border-zinc-700">
                            <flux:icon.user class="w-3.5 h-3.5 text-zinc-400" />
                            Sales: {{ $order->creator?->name ?? 'Sistem' }}
                        </span>

                        @if($courierName)
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800">
                                <flux:icon.truck class="w-3.5 h-3.5" />
                                {{ $courierName }}
                            </span>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Body (Scrollable) --}}
            <div class="mt-4 max-h-[65vh] overflow-y-auto pr-1 space-y-4 custom-scrollbar">
                {{-- Pelanggan & Ringkasan Biaya --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    {{-- Info Pelanggan & Alamat Kirim --}}
                    <div class="bg-zinc-50 dark:bg-zinc-800/50 rounded-xl p-3.5 border border-zinc-200 dark:border-zinc-700 space-y-2">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="text-[10px] font-bold text-zinc-500 uppercase tracking-wider">Pelanggan & Tujuan Kirim</div>
                                <div class="font-bold text-sm text-zinc-900 dark:text-zinc-100 mt-0.5">
                                    {{ $order->customer?->name ?? 'Pelanggan Terhapus' }}
                                </div>
                            </div>
                            @if($order->customer?->type)
                                <span class="text-[10px] font-semibold px-1.5 py-0.5 rounded bg-zinc-200/80 dark:bg-zinc-700 text-zinc-700 dark:text-zinc-200 shrink-0">
                                    {{ $order->customer->type }}
                                </span>
                            @endif
                        </div>

                        <div class="space-y-1 text-xs text-zinc-600 dark:text-zinc-300">
                            @if($order->customer?->phone)
                                <div class="flex items-center gap-1.5">
                                    <flux:icon.phone class="w-3.5 h-3.5 text-zinc-400 shrink-0" />
                                    <span>{{ $order->customer->phone }}</span>
                                </div>
                            @endif
                            <div class="flex items-start gap-1.5">
                                <flux:icon.map-pin class="w-3.5 h-3.5 text-zinc-400 shrink-0 mt-0.5" />
                                <span class="leading-snug">{{ $order->full_shipping_address }}</span>
                            </div>
                        </div>

                        @if($hasCustomAddress)
                            <div class="pt-2 border-t border-zinc-200 dark:border-zinc-700 text-xs">
                                <div class="text-[10px] font-bold text-amber-700 dark:text-amber-400 uppercase tracking-wider">
                                    Penerima Khusus
                                </div>
                                <div class="font-semibold text-zinc-800 dark:text-zinc-200 mt-0.5">
                                    {{ $order->shipping_recipient_name }} ({{ $order->shipping_recipient_phone }})
                                </div>
                            </div>
                        @endif
                    </div>

                    {{-- Ringkasan Pembayaran & Rincian Biaya --}}
                    <div class="{{ $payTheme['box'] }} rounded-xl p-3.5 border flex flex-col justify-between gap-2">
                        <div class="flex justify-between items-start gap-2">
                            <div>
                                <span class="text-[10px] {{ $payTheme['label'] }} font-bold uppercase tracking-wider">Total Nilai Tagihan</span>
                                <div class="text-xl font-black {{ $payTheme['amount'] }} leading-tight mt-0.5">
                                    Rp {{ number_format($order->total_amount, 0, ',', '.') }}
                                </div>
                            </div>
                            <div class="flex flex-col items-end gap-1 shrink-0">
                                <flux:badge size="sm" class="!px-2 !py-0.5" color="{{ $payTheme['badgeColor'] }}">
                                    {{ $payTheme['badgeText'] }}
                                </flux:badge>
                                @if($pendingPayment > 0)
                                    <flux:badge size="sm" class="!px-2 !py-0.5 !text-[10px]" color="amber">
                                        PENDING VERIFIKASI
                                    </flux:badge>
                                @endif
                            </div>
                        </div>

                        <div class="pt-2 border-t border-black/10 dark:border-white/10 space-y-1 text-xs">
                            <div class="flex justify-between text-zinc-600 dark:text-zinc-300">
                                <span>Subtotal Item</span>
                                <span class="font-medium">Rp {{ number_format($itemsSubtotal, 0, ',', '.') }}</span>
                            </div>
                            @if((float) $order->packing_fee > 0)
                                <div class="flex justify-between text-zinc-600 dark:text-zinc-300">
                                    <span>Biaya Packing</span>
                                    <span class="font-medium">Rp {{ number_format($order->packing_fee, 0, ',', '.') }}</span>
                                </div>
                            @endif
                            @if((float) $order->shipping_fee > 0)
                                <div class="flex justify-between text-zinc-600 dark:text-zinc-300">
                                    <span>Ongkos Kirim</span>
                                    <span class="font-medium">Rp {{ number_format($order->shipping_fee, 0, ',', '.') }}</span>
                                </div>
                            @endif
                            @if((float) $order->tax > 0)
                                <div class="flex justify-between text-zinc-600 dark:text-zinc-300">
                                    <span>Pajak / PPN</span>
                                    <span class="font-medium">Rp {{ number_format($order->tax, 0, ',', '.') }}</span>
                                </div>
                            @endif
                            @if((float) $order->discount > 0)
                                <div class="flex justify-between text-red-600 dark:text-red-400">
                                    <span>Diskon</span>
                                    <span class="font-medium">-Rp {{ number_format($order->discount, 0, ',', '.') }}</span>
                                </div>
                            @endif

                            <div class="pt-1 border-t border-black/10 dark:border-white/10 space-y-1">
                                <div class="flex justify-between font-semibold {{ $verifiedPayment > 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-zinc-500 dark:text-zinc-400' }}">
                                    <span>Telah Dibayar (Tervalidasi)</span>
                                    <span>Rp {{ number_format($verifiedPayment, 0, ',', '.') }}</span>
                                </div>
                                @if($pendingPayment > 0)
                                    <div class="flex justify-between font-semibold text-amber-700 dark:text-amber-400">
                                        <span>Menunggu Verifikasi Finance</span>
                                        <span>Rp {{ number_format($pendingPayment, 0, ',', '.') }}</span>
                                    </div>
                                @endif
                                @if($rejectedPayment > 0)
                                    <div class="flex justify-between text-[11px] text-red-600 dark:text-red-400">
                                        <span>Ditolak</span>
                                        <span>Rp {{ number_format($rejectedPayment, 0, ',', '.') }}</span>
                                    </div>
                                @endif
                                <div class="flex justify-between font-bold {{ $sisaTervalidasi <= 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-600 dark:text-red-400' }}">
                                    <span>Sisa Tagihan (Belum Tervalidasi)</span>
                                    <span>Rp {{ number_format($sisaTervalidasi, 0, ',', '.') }}</span>
                                </div>
                                @if($pendingPayment > 0)
                                    <div class="flex justify-between text-[11px] text-zinc-500 dark:text-zinc-400">
                                        <span>Estimasi Sisa Jika Diverifikasi</span>
                                        <span>Rp {{ number_format($estimasiSisa, 0, ',', '.') }}</span>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Rincian Transaksi Pembayaran --}}
                @if($order->payments->isNotEmpty())
                    <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50/70 dark:bg-zinc-800/40 p-3">
                        <div class="text-[11px] font-bold text-zinc-600 dark:text-zinc-300 uppercase tracking-wider mb-2">
                            Riwayat & Status Verifikasi Pembayaran ({{ $order->payments->count() }})
                        </div>
                        <div class="space-y-2">
                            @foreach($order->payments->sortByDesc('id') as $pmt)
                                @php
                                    $pmtStatus = $pmt->status ?? 'pending';
                                @endphp
                                <div class="flex items-start justify-between gap-3 bg-white dark:bg-zinc-900/70 rounded-lg p-2.5 border {{ $pmtStatus === 'pending' ? 'border-amber-300 dark:border-amber-700' : ($pmtStatus === 'rejected' ? 'border-red-200 dark:border-red-800/70' : 'border-emerald-200 dark:border-emerald-800/60') }} text-xs">
                                    <div class="min-w-0 flex-1 space-y-0.5">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span class="font-bold text-zinc-900 dark:text-zinc-100">
                                                Rp {{ number_format($pmt->amount, 0, ',', '.') }}
                                            </span>
                                            <span class="uppercase text-[10px] font-semibold text-zinc-500">
                                                {{ $pmt->payment_method }}
                                            </span>
                                            @if($pmt->financeAccount)
                                                <span class="text-[10px] text-zinc-500">
                                                    &bull; {{ $pmt->financeAccount->name }}
                                                </span>
                                            @endif
                                            @if($pmtStatus === 'verified')
                                                <flux:badge size="sm" color="green" class="!text-[9px] !py-0 !px-1.5">Tervalidasi</flux:badge>
                                            @elseif($pmtStatus === 'pending')
                                                <flux:badge size="sm" color="amber" class="!text-[9px] !py-0 !px-1.5">Pending Verifikasi</flux:badge>
                                            @else
                                                <flux:badge size="sm" color="red" class="!text-[9px] !py-0 !px-1.5">Ditolak</flux:badge>
                                            @endif
                                        </div>
                                        <div class="text-[11px] text-zinc-500 dark:text-zinc-400">
                                            {{ \Carbon\Carbon::parse($pmt->payment_date)->translatedFormat('d M Y') }}
                                            @if($pmtStatus === 'verified' && $pmt->verifier)
                                                &bull; Diverifikasi oleh {{ $pmt->verifier->name }}
                                            @elseif($pmtStatus === 'pending')
                                                &bull; <span class="italic text-amber-600 dark:text-amber-400">Menunggu pengecekan Finance</span>
                                            @elseif($pmtStatus === 'rejected' && $pmt->rejection_reason)
                                                &bull; <span class="text-red-600 dark:text-red-400">Alasan: {{ $pmt->rejection_reason }}</span>
                                            @endif
                                            @if($pmt->notes)
                                                &bull; {{ $pmt->notes }}
                                            @endif
                                        </div>
                                    </div>
                                    @if($pmt->proof_path)
                                        <button type="button"
                                                @click.stop="$dispatch('open-lightbox', { url: '{{ Storage::url($pmt->proof_path) }}' })"
                                                class="shrink-0 w-10 h-10 rounded overflow-hidden border border-zinc-200 dark:border-zinc-700 hover:opacity-80 transition"
                                                title="Lihat Bukti Pembayaran">
                                            <img src="{{ Storage::url($pmt->proof_path) }}" class="w-full h-full object-cover" />
                                        </button>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                {{-- Catatan Pesanan dari Sales --}}
                @if(!empty(trim((string) $order->notes)))
                    <div class="rounded-xl border border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/20 p-3">
                        <div class="text-[11px] font-bold text-amber-800 dark:text-amber-300 uppercase tracking-wider mb-1">
                            Catatan Pesanan / Instruksi Sales
                        </div>
                        <div class="text-xs text-zinc-700 dark:text-zinc-200 leading-relaxed whitespace-pre-line">
                            {{ $order->notes }}
                        </div>
                    </div>
                @endif

                {{-- Daftar Item Pesanan + Ketersediaan Stok --}}
                <div class="bg-zinc-50 dark:bg-zinc-800/50 rounded-xl p-3.5 border border-zinc-200 dark:border-zinc-700">
                    <div class="flex items-center justify-between gap-2 flex-wrap mb-3">
                        <h4 class="text-xs font-bold text-zinc-600 dark:text-zinc-300 uppercase tracking-wider">
                            Rincian Item Pesanan ({{ $order->items->count() }})
                        </h4>
                        @if($totalDeficitItems > 0)
                            <span class="text-[11px] font-semibold px-2 py-0.5 rounded bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300 border border-amber-200 dark:border-amber-800">
                                {{ $totalDeficitItems }} item kurang stok (akan masuk antrean gudang saat disetujui)
                            </span>
                        @else
                            <span class="text-[11px] font-semibold px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">
                                Semua stok siap (ATP cukup)
                            </span>
                        @endif
                    </div>

                    <div class="space-y-2.5">
                        @foreach($order->items as $soItem)
                            @php
                                $stockInfo = $itemStockSummaries[$soItem->id] ?? ['physical' => 0, 'atp' => 0, 'deficit' => (float) $soItem->qty];
                                $unitName = $soItem->item?->unit?->name ?? 'Pcs';
                                $isCustomItem = !empty($soItem->custom_attributes) || !empty($soItem->custom_attachments) || str_contains(strtoupper($soItem->notes ?? ''), '[CUSTOM]');

                                $thumbPath = null;
                                $attachmentPaths = [];
                                if (!empty($soItem->custom_attachments) && is_array($soItem->custom_attachments)) {
                                    foreach ($soItem->custom_attachments as $att) {
                                        $path = is_array($att) ? ($att['path'] ?? null) : $att;
                                        if (is_string($path) && $path !== '') {
                                            $attachmentPaths[] = $path;
                                        }
                                    }
                                }
                                $thumbPath = $attachmentPaths[0] ?? $soItem->item?->image;
                            @endphp

                            <div class="bg-white dark:bg-zinc-900/70 rounded-lg p-3 border border-zinc-200/80 dark:border-zinc-700/70">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="flex items-start gap-3 min-w-0 flex-1">
                                        @if($thumbPath)
                                            <div class="shrink-0 w-11 h-11 rounded-lg overflow-hidden border border-zinc-200 dark:border-zinc-700 bg-zinc-100 cursor-zoom-in hover:opacity-85 transition-opacity"
                                                 @click.stop="$dispatch('open-lightbox', { url: '{{ Storage::url($thumbPath) }}' })"
                                                 title="Lihat Gambar">
                                                <img src="{{ Storage::url($thumbPath) }}" class="w-full h-full object-cover">
                                            </div>
                                        @else
                                            <div class="shrink-0 w-11 h-11 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 flex items-center justify-center">
                                                <flux:icon.photo class="w-5 h-5 text-zinc-400" />
                                            </div>
                                        @endif

                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                <span class="font-bold text-xs text-zinc-900 dark:text-zinc-100 leading-snug">
                                                    @if($soItem->item?->alias)
                                                        {{ $soItem->item->alias }}
                                                        <span class="font-normal text-zinc-500">- {{ $soItem->item->name }}</span>
                                                    @else
                                                        {{ $soItem->item?->name ?? 'Item Terhapus' }}
                                                    @endif
                                                </span>
                                                @if($isCustomItem)
                                                    <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300 border border-amber-200 dark:border-amber-800">
                                                        CUSTOM
                                                    </span>
                                                @endif
                                            </div>

                                            <div class="flex items-center gap-2 flex-wrap mt-1 text-[11px] text-zinc-500 dark:text-zinc-400">
                                                <span class="font-mono">{{ $soItem->item?->code ?? '-' }}</span>
                                                <span>&bull;</span>
                                                <span class="font-semibold text-zinc-700 dark:text-zinc-200">
                                                    {{ number_format($soItem->qty, 0, ',', '.') }} {{ $unitName }}
                                                </span>
                                                <span>&times;</span>
                                                <span>Rp {{ number_format($soItem->unit_price, 0, ',', '.') }}</span>
                                            </div>

                                            {{-- Ketersediaan Stok --}}
                                            <div class="flex items-center gap-2 flex-wrap mt-1.5 text-[10px]">
                                                <span class="px-1.5 py-0.5 rounded bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300 border border-zinc-200 dark:border-zinc-700">
                                                    Stok Fisik: <strong>{{ number_format($stockInfo['physical'], 0, ',', '.') }}</strong> {{ $unitName }}
                                                </span>
                                                <span class="px-1.5 py-0.5 rounded bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300 border border-zinc-200 dark:border-zinc-700">
                                                    ATP: <strong>{{ number_format($stockInfo['atp'], 0, ',', '.') }}</strong> {{ $unitName }}
                                                </span>
                                                @if($stockInfo['deficit'] <= 0)
                                                    <span class="px-1.5 py-0.5 rounded font-semibold bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">
                                                        Stok Cukup
                                                    </span>
                                                @else
                                                    <span class="px-1.5 py-0.5 rounded font-semibold bg-red-50 text-red-700 dark:bg-red-950/40 dark:text-red-300 border border-red-200 dark:border-red-800">
                                                        Defisit {{ number_format($stockInfo['deficit'], 0, ',', '.') }} {{ $unitName }}
                                                    </span>
                                                @endif
                                            </div>

                                            {{-- Spesifikasi Custom MTO --}}
                                            @if(!empty($soItem->custom_attributes) && is_array($soItem->custom_attributes))
                                                <div class="mt-2 flex flex-wrap gap-1.5">
                                                    @foreach($soItem->custom_attributes as $attr)
                                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-amber-50 dark:bg-amber-950/30 text-[10px] text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-800/60">
                                                            <span class="font-semibold">{{ $attr['key'] ?? '-' }}:</span>
                                                            <span>{{ $attr['value'] ?? '-' }}</span>
                                                        </span>
                                                    @endforeach
                                                </div>
                                            @endif

                                            {{-- Lampiran Custom --}}
                                            @if(count($attachmentPaths) > 0)
                                                <div class="mt-2 flex items-center gap-1.5 flex-wrap">
                                                    @foreach($attachmentPaths as $attPath)
                                                        <button type="button"
                                                                @click.stop="$dispatch('open-lightbox', { url: '{{ Storage::url($attPath) }}' })"
                                                                class="w-8 h-8 rounded overflow-hidden border border-amber-300 dark:border-amber-700 hover:opacity-80 transition"
                                                                title="Lihat Lampiran Custom">
                                                            <img src="{{ Storage::url($attPath) }}" class="w-full h-full object-cover">
                                                        </button>
                                                    @endforeach
                                                </div>
                                            @endif

                                            {{-- Catatan per Item --}}
                                            @if(!empty($soItem->notes))
                                                <div class="mt-1.5 text-[11px] text-zinc-600 dark:text-zinc-400 flex items-start gap-1">
                                                    <span class="text-emerald-600 dark:text-emerald-400 font-bold">↳</span>
                                                    <div class="prose prose-xs prose-p:my-0 leading-snug flex-1">{!! $soItem->notes !!}</div>
                                                </div>
                                            @endif
                                        </div>
                                    </div>

                                    <div class="text-right shrink-0">
                                        <div class="text-xs font-bold text-zinc-900 dark:text-zinc-100">
                                            Rp {{ number_format($soItem->subtotal, 0, ',', '.') }}
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                {{-- Catatan Kepala Penjualan --}}
                <div>
                    <flux:textarea
                        wire:model="notes"
                        rows="2"
                        label="Catatan Persetujuan / Penolakan (Opsional)"
                        placeholder="Tambahkan alasan penolakan, catatan harga/deadline, atau instruksi untuk gudang..." />
                </div>
            </div>

            <div class="mt-5 pt-4 border-t border-zinc-200 dark:border-zinc-700 flex flex-wrap justify-end gap-2.5">
                <flux:button variant="danger" wire:click="$set('showRejectConfirm', true)" wire:loading.attr="disabled" icon="x-mark">
                    Tolak
                </flux:button>
                @can('sales.order.create')
                    <flux:button variant="outline" icon="pencil" wire:click="redirectToEdit({{ $order->id }})">
                        Sesuaikan
                    </flux:button>
                @endcan
                <flux:button variant="primary" class="!bg-emerald-600 hover:!bg-emerald-700 !text-white" wire:click="approve" wire:loading.attr="disabled" icon="check">
                    Setujui Pesanan
                </flux:button>
            </div>
        </div>
    @endif
</flux:modal>

<flux:modal wire:model="showRejectConfirm" class="w-full md:w-[28rem] md:max-w-md">
    @if($order)
        <div class="p-5 sm:p-6">
            <div class="flex items-start gap-3">
                <div class="shrink-0 w-10 h-10 bg-red-100 dark:bg-red-900/40 text-red-600 dark:text-red-400 rounded-full flex items-center justify-center">
                    <flux:icon.exclamation-triangle class="w-5 h-5" />
                </div>
                <div class="flex-1">
                    <flux:heading size="lg">Konfirmasi Penolakan Pesanan</flux:heading>
                    <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-300">
                        Anda yakin ingin menolak / membatalkan SO <strong>{{ $order->so_number }}</strong> untuk pelanggan <strong>{{ $order->customer?->name ?? '-' }}</strong>?
                    </p>
                </div>
            </div>

            <div class="mt-4">
                <flux:textarea
                    wire:model="notes"
                    rows="3"
                    label="Alasan Penolakan (Opsional)"
                    placeholder="Tuliskan alasan penolakan agar tim Sales mengetahuinya..." />
            </div>

            <div class="mt-5 flex justify-end gap-2">
                <flux:button variant="ghost" wire:click="$set('showRejectConfirm', false)">
                    Kembali
                </flux:button>
                <flux:button variant="danger" icon="x-mark" wire:click="reject" wire:loading.attr="disabled">
                    Ya, Tolak Pesanan
                </flux:button>
            </div>
        </div>
    @endif
</flux:modal>
</div>
