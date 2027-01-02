<?php

use Livewire\Volt\Component;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Sales\Models\SalesOrder;
use Modules\Sales\Models\SalesPayment;
use Modules\Finance\Models\FinanceAccount;
use Modules\Finance\Models\FinanceTransaction;

new class extends Component {
    use WithFileUploads;
    
    protected $listeners = [
        'echo:kanban,KanbanUpdated' => '$refresh'
    ];
    
    public $search = '';
    
    // Modal states
    public $showPaymentModal = false;
    public $showApprovalModal = false;
    public $rejectReason = '';
    public $isRejecting = false;
    
    public $selectedSoId = null;
    public $selectedSo = null;
    public $paymentAmount = '';
    public $paymentMethod = 'transfer';
    public $paymentDate = '';
    public $financeAccountId = '';
    public $paymentNotes = '';
    public $proof = null;
    
    public $columnLimits = [
        'pending_approval' => 10,
        'unpaid' => 10,
        'partial' => 10,
        'paid' => 10,
        'hold' => 10,
        'refund' => 10,
        'void' => 10,
    ];

    public function loadMoreColumn($status)
    {
        if (!isset($this->columnLimits[$status])) {
            $this->columnLimits[$status] = 10;
        }
        $this->columnLimits[$status] += 15;
    }
    
    public $columns = [
        'pending_approval' => ['title' => 'Menunggu ACC', 'color' => 'blue'],
        'unpaid' => ['title' => 'Belum Dibayar', 'color' => 'slate'],
        'partial' => ['title' => 'Dibayar Sebagian', 'color' => 'amber'],
        'paid' => ['title' => 'Lunas', 'color' => 'emerald'],
        'hold' => ['title' => 'Bermasalah / Ditahan', 'color' => 'red'],
        'refund' => ['title' => 'Menunggu Refund', 'color' => 'rose'],
        'void' => ['title' => 'Dibatalkan (Void)', 'color' => 'red'],
    ];

    public function with()
    {
        // Jangan eager load 'items' dulu untuk seluruh data, agar hemat memori
        $query = SalesOrder::with(['customer', 'payments'])
            ->whereNotIn('status', ['draft']); // Hanya yang sudah rilis
            
        if ($this->search) {
            $term = '%' . trim((string) $this->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('so_number', 'like', $term)
                    ->orWhereHas('customer', function ($q2) use ($term) {
                        $q2->where('name', 'like', $term);
                    });
            });
        }
        
        $allOrders = $query->latest()->get();
        $user = auth()->user();
        $isSuperAdmin = $user->hasRole('Super Admin');
        $isFinance    = $user->hasAnyRole(['Kepala Finance', 'Staf Finance']);
        
        $queryAcc = FinanceAccount::where('is_active', true);
        
        if (!$isSuperAdmin && !$isFinance) {
            if ($user->brand_id) {
                $brand = \App\Models\Brand::with('financeAccounts')->find($user->brand_id);
                if ($brand && $brand->financeAccounts->isNotEmpty()) {
                    $queryAcc->whereIn('id', $brand->financeAccounts->pluck('id'));
                } else {
                    $queryAcc->where('id', -1);
                }
            } else {
                $queryAcc->where('id', -1);
            }
        }
        
        $accounts = $queryAcc->get();

        $grouped = [
            'pending_approval' => collect(),
            'unpaid'           => collect(),
            'partial'          => collect(),
            'paid'             => collect(),
            'hold'             => collect(),
            'refund'           => collect(),
            'void'             => collect(),
        ];

        foreach ($allOrders as $so) {
            // Hitung SEKALI, simpan ke atribut sementara agar tidak di-loop ulang
            $paidAmount = $so->payments->where('status', 'verified')->sum('amount');
            $so->setAttribute('_paid_amount', $paidAmount);
            $isPaid = $paidAmount >= $so->total_amount && $so->total_amount > 0;

            if (in_array($so->status, ['cancelled', 'void', 'rejected'])) {
                $grouped['void']->push($so);
            } elseif ($so->status === 'pending_approval') {
                $grouped['pending_approval']->push($so);
            } elseif ($so->status === 'hold') {
                $grouped['hold']->push($so);
            } else {
                if ($isPaid) {
                    $grouped['paid']->push($so);
                } elseif ($paidAmount > 0) {
                    $grouped['partial']->push($so);
                } else {
                    $grouped['unpaid']->push($so);
                }
            }
        }

        $finalOrders = [];
        $neededIds   = [];
        $counts      = [];
        $totals      = [];

        foreach ($grouped as $key => $collection) {
            $counts[$key] = $collection->count();

            // Reuse nilai _paid_amount yang sudah dihitung â€” tidak ada loop payments lagi
            $sumTotal = $collection->sum('total_amount');
            $sumPaid  = $collection->sum('_paid_amount');

            if ($key === 'partial') {
                $sisa         = $sumTotal - $sumPaid;
                $totals[$key] = 'Rp ' . number_format($sumPaid, 0, ',', '.') . ' / Rp ' . number_format($sumTotal, 0, ',', '.') . ' <span class="text-red-500 font-bold ml-1">(-Rp ' . number_format(max(0, $sisa), 0, ',', '.') . ')</span>';
            } elseif (in_array($key, ['paid', 'void'])) {
                $totals[$key] = 'Rp ' . number_format($sumTotal, 0, ',', '.');
            } else {
                $sisa         = $sumTotal - $sumPaid;
                $totals[$key] = 'Rp ' . number_format(max(0, $sisa), 0, ',', '.');
            }

            $limited      = $collection->take($this->columnLimits[$key] ?? 10);
            $finalOrders[$key] = $limited;
            $neededIds    = array_merge($neededIds, $limited->pluck('id')->toArray());
        }

        if (!empty($neededIds)) {
            $itemsEager = SalesOrder::with('items.item')->whereIn('id', $neededIds)->get()->keyBy('id');
            foreach ($finalOrders as $key => $collection) {
                $finalOrders[$key] = $collection->map(function ($so) use ($itemsEager) {
                    $so->setRelation('items', $itemsEager[$so->id]->items ?? collect());
                    return $so;
                });
            }
        }

        return [
            'orders' => $finalOrders,
            'counts' => $counts,
            'totals' => $totals,
            'accounts' => $accounts,
        ];
    }

    public function openApprovalModal($soId)
    {
        $this->resetValidation();
        $so = SalesOrder::with(['customer', 'items.item', 'creator'])->find($soId);
        
        if ($so) {
            $this->selectedSoId = $so->id;
            $this->selectedSo = $so;
            $this->rejectReason = '';
            $this->isRejecting = false;
            $this->showApprovalModal = true;
        }
    }

    public function openPaymentModal($soId)
    {
        $this->resetValidation();
        $so = SalesOrder::with('payments')->find($soId);
        
        if ($so) {
            $this->selectedSoId = $so->id;
            $this->selectedSo = $so;
            
            // Hitung sisa tagihan
            $paid = $so->payments->where('status', 'verified')->sum('amount');
            $sisa = $so->total_amount - $paid;
            
            $this->paymentAmount = ''; // Kosongkan agar user isi sendiri sesuai SO
            $this->paymentMethod = 'transfer';
            $this->paymentDate = date('Y-m-d');
            $this->paymentNotes = '';
            $this->financeAccountId = ''; // Harus dipilih manual
            $this->proof = null;
            
            $this->showPaymentModal = true;
        }
    }
    
    public function updatedPaymentAmount($value)
    {
        if (!$this->selectedSo) return;
        
        $paid = $this->selectedSo->payments->where('status', 'verified')->sum('amount');
        $sisa = $this->selectedSo->total_amount - $paid;
        
        $this->validate([
            'paymentAmount' => 'numeric|max:' . max(0, $sisa)
        ], [
            'paymentAmount.max' => 'Nominal tidak boleh melebihi sisa tagihan (Maks: Rp ' . number_format(max(0, $sisa), 0, ',', '.') . ').'
        ]);
    }

    public function processPayment()
    {
        $paid = $this->selectedSo->payments->where('status', 'verified')->sum('amount');
        $sisa = $this->selectedSo->total_amount - $paid;

        $this->validate([
            'paymentAmount' => 'required|numeric|min:1|max:' . max(0, $sisa),
            'paymentMethod' => 'required|in:transfer,cash,edc',
            'paymentDate' => 'required|date',
            'financeAccountId' => [
                'required',
                'exists:finance_accounts,id'
            ],
            'paymentNotes' => 'nullable|string',
        ], [
            'paymentAmount.max' => 'Nominal tidak boleh melebihi sisa tagihan (Maks: Rp ' . number_format(max(0, $sisa), 0, ',', '.') . ').'
        ]);
        
        if ($this->proof && !is_string($this->proof)) {
            $this->validate(['proof' => 'image|max:2048']);
        }

        DB::beginTransaction();
        try {
            $proofPath = null;
            if ($this->proof) {
                if (is_string($this->proof) && str_starts_with($this->proof, 'data:image')) {
                    list($type, $data) = explode(';', $this->proof);
                    list(, $data)      = explode(',', $data);
                    $data = base64_decode($data);
                    
                    $filename = 'sales_payments/' . uniqid() . '.webp';
                    Storage::disk('public')->put($filename, $data);
                    $proofPath = $filename;
                } else {
                    $proofPath = $this->proof->store('sales_payments', 'public');
                }
            }

            $payment = SalesPayment::create([
                'sales_order_id' => $this->selectedSoId,
                'amount' => $this->paymentAmount,
                'payment_method' => $this->paymentMethod ?: 'transfer',
                'payment_date' => $this->paymentDate,
                'notes' => $this->paymentNotes,
                'finance_account_id' => $this->financeAccountId,
                'proof_path' => $proofPath,
                'created_by' => auth()->id(),
                'status' => 'verified', // Langsung verified
                'verified_by' => auth()->id(),
                'verified_at' => now(),
            ]);

            $financeService = app(\Modules\Finance\Services\FinanceService::class);
            $category = \Modules\Finance\Models\FinanceCategory::where('name', 'Pendapatan Penjualan')->first();
            $financeService->recordTransaction(
                accountId: $this->financeAccountId,
                type: 'income',
                amount: $this->paymentAmount,
                date: $this->paymentDate,
                description: 'Penerimaan Pembayaran SO: ' . $this->selectedSo->so_number . ($this->paymentNotes ? ' - ' . $this->paymentNotes : ''),
                reference: $payment,
                categoryId: $category?->id,
                createdBy: auth()->id()
            );

            $totalVerified = $this->selectedSo->payments()->where('status', 'verified')->sum('amount');
            if ($totalVerified >= $this->selectedSo->total_amount) {
                $this->selectedSo->update(['payment_status' => 'paid']);
            } elseif ($totalVerified > 0) {
                $this->selectedSo->update(['payment_status' => 'partial']);
            }

            DB::commit();
            
            $this->selectedSo = SalesOrder::with('payments')->find($this->selectedSoId); // reload SO
            $this->paymentAmount = '';
            $this->paymentMethod = 'transfer';
            $this->paymentDate = date('Y-m-d');
            $this->paymentNotes = '';
            $this->financeAccountId = '';
            $this->proof = null;
            
            // Tetap di modal, ganti tab lewat event browser jika diperlukan, atau tidak perlu (opsional)
            $this->dispatch('payment-saved');
            $this->dispatch('reset-cropper');
            \App\Events\KanbanUpdated::safeDispatch('sales_order');
            \App\Events\KanbanUpdated::safeDispatch('finance_receivables');
            \Flux::toast('Pembayaran berhasil diproses dan dicatat ke buku besar!', variant: 'success');
            
        } catch (\Exception $e) {
            DB::rollBack();
            \Flux::toast('Terjadi kesalahan: ' . $e->getMessage(), variant: 'danger');
        }
    }
    
    public function toggleHold($soId)
    {
        $so = SalesOrder::find($soId);
        if ($so) {
            if ($so->status === 'hold') {
                $so->status = 'processing'; // Or back to whatever, but processing is safe
                \Flux::toast('Status tahan (Hold) dicabut.', variant: 'success');
            } else {
                $so->status = 'hold';
                \Flux::toast('Sales Order ditandai Bermasalah (Hold).', variant: 'warning');
            }
            $so->save();
        }
    }

    public function approveSpk()
    {
        $so = SalesOrder::find($this->selectedSoId);
        if ($so && $so->status === 'pending_approval') {
            DB::beginTransaction();
            try {
                $so->status = 'processing';
                $so->save();
                
                // Update related ProductionOrders
                \Modules\Production\Models\ProductionOrder::where('purchase_order_id', $so->id)
                    ->update(['status' => 'in_production']);
                    
                DB::commit();
                
                \App\Events\KanbanUpdated::safeDispatch('production_order');
                \App\Events\KanbanUpdated::safeDispatch('finance_payables');
                
                $notification = app(\App\Notifications\SalesOrderStatusChangedNotification::class, ['order' => $so, 'action' => 'disetujui', 'actorName' => auth()->user()->name]);
                \Illuminate\Support\Facades\Notification::send($so->creator, $notification);
                
                $this->showApprovalModal = false;
                \Flux::toast('SPK Maklon berhasil disetujui (ACC).', variant: 'success');
            } catch (\Exception $e) {
                DB::rollBack();
                \Flux::toast('Gagal menyetujui SPK: ' . $e->getMessage(), variant: 'danger');
            }
        }
    }
    
    public function submitRejectSpk()
    {
        $this->validate([
            'rejectReason' => 'required|min:5'
        ], [
            'rejectReason.required' => 'Alasan penolakan wajib diisi.',
            'rejectReason.min' => 'Alasan penolakan minimal 5 karakter.'
        ]);
        
        $so = SalesOrder::find($this->selectedSoId);
        if ($so && $so->status === 'pending_approval') {
            DB::beginTransaction();
            try {
                $so->status = 'rejected';
                $so->notes = $so->notes ? $so->notes . "\n[DITOLAK]: " . $this->rejectReason : "[DITOLAK]: " . $this->rejectReason;
                $so->save();
                
                \Modules\Production\Models\ProductionOrder::where('purchase_order_id', $so->id)
                    ->update([
                        'status' => 'waiting_customer',
                        'purchase_order_id' => null,
                        'customer_cost' => 0,
                        'phase_type' => null
                    ]);
                    
                DB::commit();
                
                \App\Events\KanbanUpdated::safeDispatch('production_order');
                \App\Events\KanbanUpdated::safeDispatch('finance_payables');
                
                $notification = app(\App\Notifications\SalesOrderStatusChangedNotification::class, ['order' => $so, 'action' => 'ditolak', 'actorName' => auth()->user()->name]);
                \Illuminate\Support\Facades\Notification::send($so->creator, $notification);
                
                $this->showApprovalModal = false;
                \Flux::toast('Pengajuan SPK Maklon ditolak.', variant: 'warning');
            } catch (\Exception $e) {
                DB::rollBack();
                \Flux::toast('Gagal menolak SPK: ' . $e->getMessage(), variant: 'danger');
            }
        }
    }
};
?>

<div>
<x-kanban.board class="bg-pattern-finance" title="Piutang Penjualan" componentId="finance-receivables" searchModel="search" searchPlaceholder="Cari No SO atau pelanggan...">
    @foreach($columns as $colKey => $column)
        @php
            $defaultCollapsed = false;
        @endphp
        <x-kanban.column 
            :statusKey="$colKey" 
            :column="$column" 
            :componentId="'receivables'" 
            :count="$counts[$colKey] ?? 0"
            :defaultCollapsed="$defaultCollapsed"
        >
            <x-slot name="headerSubtitle">
                @if(($totals[$colKey] ?? '') !== 'Rp 0' && !str_starts_with($totals[$colKey] ?? '', 'Rp 0 / Rp 0'))
                    {!! $totals[$colKey] ?? '' !!}
                @endif
            </x-slot>
                        @forelse($orders[$colKey] as $so)
                            @php
                                $paidAmount = $so->payments->where('status', 'verified')->sum('amount');
                                $balance = $so->total_amount - $paidAmount;
                                $progress = $so->total_amount > 0 ? min(100, round(($paidAmount / $so->total_amount) * 100)) : 0;
                                
                                $totalQty = $so->items->sum('quantity');
                                $receivedQty = $so->items->sum('received_quantity');
                                $receivePercent = $totalQty > 0 ? min(100, round(($receivedQty / $totalQty) * 100)) : 0;
                                
                                $deadlineStr = '';
                                $deadlineColor = 'text-zinc-500';
                                if ($so->expected_delivery_date) {
                                    $expected = \Carbon\Carbon::parse($so->expected_delivery_date)->startOfDay();
                                    $today = \Carbon\Carbon::now()->startOfDay();
                                    $diff = $today->diffInDays($expected, false);
                                    
                                    if ($progress == 100) {
                                        $deadlineStr = 'Selesai';
                                        $deadlineColor = 'text-emerald-500';
                                    } else {
                                        if ($diff < 0) {
                                            $deadlineStr = 'Telat ' . abs(intval($diff)) . ' Hari';
                                            $deadlineColor = 'text-red-600 font-bold';
                                        } elseif ($diff == 0) {
                                            $deadlineStr = 'Hari Ini';
                                            $deadlineColor = 'text-amber-600 font-bold';
                                        } else {
                                            $deadlineStr = 'Sisa ' . intval($diff) . ' Hari';
                                        }
                                    }
                                }
                            @endphp
                            
                            <div x-data="{ showFooter: false }"
                                 @click="
                                     if (window.matchMedia('(hover: hover)').matches) {
                                         {{ $colKey === 'pending_approval' ? '$wire.openApprovalModal('.$so->id.')' : '$wire.openPaymentModal('.$so->id.')' }}
                                     } else {
                                         if (!showFooter) showFooter = true;
                                         else {{ $colKey === 'pending_approval' ? '$wire.openApprovalModal('.$so->id.')' : '$wire.openPaymentModal('.$so->id.')' }}
                                     }
                                 "
                                 @click.outside="showFooter = false"
                                 class="bg-white dark:bg-zinc-800 p-2 rounded-lg shadow-sm border-l-4 border-l-emerald-500 border-y border-r border-zinc-200 dark:border-zinc-700 hover:shadow-lg hover:-translate-y-1 hover:border-r-emerald-300 dark:hover:border-r-emerald-500/50 active:scale-[0.98] transition-all duration-200 cursor-pointer group relative flex flex-col gap-1" wire:key="po-{{ $so->id }}">
                                
                                {{-- Row 1: PO, customer & Dates --}}
                                <div class="flex justify-between items-center">
                                    <div class="flex items-center gap-1.5">
                                        <span class="text-[10px] sm:text-[11px] font-bold font-mono text-zinc-500 dark:text-zinc-400 bg-zinc-100 dark:bg-zinc-800 px-1.5 py-0.5 rounded shrink-0">{{ $so->so_number }}</span>
                                        <span class="text-[10px] font-bold text-zinc-800 dark:text-zinc-200 truncate max-w-[80px] sm:max-w-[100px]" title="{{ $so->customer?->name }}">{{ $so->customer?->name ?? 'customer Terhapus' }}</span>
                                    </div>
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <div class="flex items-center gap-1.5 text-[9px] font-medium text-zinc-500">
                                            <span title="Dibuat: {{ $so->created_at->format('d M Y') }}">{{ $so->created_at->format('d M') }}</span>
                                            @if($deadlineStr)
                                                <span class="{{ $deadlineColor }} flex items-center gap-0.5"><flux:icon.clock class="w-2.5 h-2.5" /> {{ $deadlineStr }}</span>
                                            @endif
                                        </div>
                                        <flux:dropdown>
                                            <button @click.stop class="text-zinc-400 hover:text-zinc-600 dark:hover:text-zinc-300 ml-1"><flux:icon.ellipsis-vertical class="w-3.5 h-3.5" /></button>
                                            <flux:menu>
                                                <flux:menu.item icon="exclamation-triangle" wire:click="toggleHold({{ $so->id }})">
                                                    {{ $so->status === 'hold' ? 'Cabut Status Hold' : 'Tandai Bermasalah' }}
                                                </flux:menu.item>
                                            </flux:menu>
                                        </flux:dropdown>
                                    </div>
                                </div>
                                
                                @if($colKey === 'pending_approval' && $so->items->isNotEmpty())
                                    <div class="mt-1 mb-1 p-1.5 bg-zinc-50 dark:bg-zinc-800/50 border border-dashed border-zinc-200 dark:border-zinc-700 rounded text-[10px] sm:text-xs">
                                        <div class="text-zinc-500 font-semibold mb-1 border-b border-zinc-200 dark:border-zinc-700 pb-0.5">Detail Produksi:</div>
                                        <ul class="space-y-0.5">
                                            @foreach($so->items->take(3) as $soItem)
                                                <li class="flex justify-between items-center text-zinc-700 dark:text-zinc-300">
                                                    <span class="truncate pr-2">- {{ $soItem->item->name ?? $soItem->item_name ?? 'Item Terhapus' }}</span>
                                                    <span class="font-mono bg-zinc-200 dark:bg-zinc-700 px-1 rounded text-zinc-800 dark:text-zinc-200">{{ $soItem->quantity }}</span>
                                                </li>
                                            @endforeach
                                            @if($so->items->count() > 3)
                                                <li class="text-zinc-400 italic text-[9px] pt-0.5">+ {{ $so->items->count() - 3 }} item lainnya</li>
                                            @endif
                                        </ul>
                                    </div>
                                @endif
                                
                                {{-- Row 2: Progress Stats & Balance --}}
                                <div class="flex justify-between items-center bg-zinc-50 dark:bg-zinc-900/50 border border-zinc-100 dark:border-zinc-700/50 rounded px-2 py-1 mt-0.5">
                                    <div class="flex flex-row items-center gap-2 shrink-0">
                                        <span class="{{ $receivePercent == 100 ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-500' }} flex items-center gap-1 text-[9px] font-semibold" title="Barang Diterima">
                                            <flux:icon.archive-box class="w-3 h-3" /> {{ $receivePercent }}%
                                        </span>
                                        <span class="{{ $progress == 100 ? 'text-emerald-600 dark:text-emerald-400' : 'text-blue-600 dark:text-blue-400' }} flex items-center gap-1 text-[9px] font-semibold" title="Sudah Dibayar">
                                            <flux:icon.banknotes class="w-3 h-3" /> {{ $progress }}%
                                        </span>
                                    </div>
                                    <div class="flex flex-row items-center gap-2 shrink-0">
                                        @if($paidAmount > 0)
                                            <span class="font-black text-[10px] sm:text-[11px] text-emerald-700 dark:text-emerald-400" title="Total Tagihan">Rp {{ number_format($so->total_amount, 0, ',', '.') }}</span>
                                        @endif
                                        
                                        @if($balance > 0)
                                            <span class="font-bold text-rose-600 dark:text-rose-400 {{ $paidAmount > 0 ? 'text-[9px]' : 'text-[11px] sm:text-xs' }}" title="Sisa Piutang">-Rp {{ number_format($balance, 0, ',', '.') }}</span>
                                        @else
                                            <span class="font-bold text-emerald-600 dark:text-emerald-400 text-[11px] sm:text-xs">LUNAS</span>
                                        @endif
                                    </div>
                                </div>
                                
                                {{-- Row 3: Action --}}
                                <div class="flex justify-end max-h-0 opacity-0 group-hover:max-h-12 group-hover:opacity-100 group-hover:pt-1 transition-all duration-300 ease-in-out overflow-hidden" :class="showFooter ? '!max-h-12 !opacity-100 !pt-1' : ''">
                                    @if($colKey === 'refund')
                                        <span class="text-[8px] font-black text-white bg-rose-500 px-1.5 py-0.5 rounded shadow-sm">REFUND!</span>
                                    @elseif($colKey === 'hold')
                                        <span class="text-[8px] font-black text-white bg-red-500 px-1.5 py-0.5 rounded shadow-sm">DITAHAN</span>
                                    @elseif($colKey === 'pending_approval')
                                        <button class="bg-blue-600 hover:bg-blue-500 text-white text-[10px] font-bold px-2.5 py-1 rounded shadow-sm flex items-center gap-1 transition-colors" @click.stop="$wire.openApprovalModal({{ $so->id }})">
                                            <flux:icon.eye class="w-3 h-3" />
                                            <span>Review SPK</span>
                                        </button>
                                    @elseif($progress < 100)
                                        <button class="bg-emerald-600 hover:bg-emerald-500 text-white text-[10px] font-bold px-2.5 py-1 rounded shadow-sm flex items-center gap-1 transition-colors" @click.stop="$wire.openPaymentModal({{ $so->id }})">
                                            <span>Bayar</span>
                                            <flux:icon.chevron-right class="w-2.5 h-2.5 stroke-[3]" />
                                        </button>
                                    @endif
                                </div>
                                
                            </div>
                        @empty
                            <div class="h-24 flex flex-col items-center justify-center border-2 border-dashed border-zinc-200 dark:border-zinc-700/50 rounded-xl text-zinc-400 dark:text-zinc-500">
                                <span class="text-sm font-medium">Kosong</span>
                            </div>
                        @endforelse
                        
                        @if(($counts[$colKey] ?? 0) > ($columnLimits[$colKey] ?? 10))
                            <x-kanban.load-more 
                                :statusKey="$colKey" 
                            />
                        @endif
        </x-kanban.column>
        @endforeach
</x-kanban.board>

{{-- Payment Modal --}}
<flux:modal wire:model="showPaymentModal" class="w-full sm:w-[95%] md:w-[32rem] md:max-w-xl !p-0">
    @if($selectedSo)
    @php
        $terbayar = $selectedSo->payments()->whereIn('status', ['verified', 'pending'])->sum('amount');
        $sisa = $selectedSo->total_amount - $terbayar;
    @endphp
    <div class="p-4 sm:p-6" x-data="{ showPreviewModal: false, previewImage: '', tab: 'history' }" x-effect="if ($wire.showPaymentModal) { tab = 'history' }" @payment-saved.window="tab = 'history'">
        <div class="flex items-start gap-3 sm:gap-4">
            <div class="flex-shrink-0 w-8 h-8 sm:w-10 sm:h-10 bg-emerald-100 text-emerald-600 rounded-full flex items-center justify-center">
                <flux:icon.banknotes class="w-4 h-4 sm:w-5 sm:h-5" />
            </div>
            <div class="flex-1">
                <flux:heading size="lg" class="text-base sm:text-lg leading-tight sm:leading-normal">Pembayaran SO <strong>{{ $selectedSo->so_number }}</strong></flux:heading>
                <div class="mt-1.5 sm:mt-2 flex flex-wrap items-center gap-3 sm:gap-4">
                    <flux:subheading class="!mt-0 text-xs sm:text-sm">
                        Tagihan: <strong>Rp {{ number_format($selectedSo->total_amount, 0, ',', '.') }}</strong>
                    </flux:subheading>
                    
                    @if($selectedSo->customer)
                    <div class="flex items-center gap-2 sm:gap-2.5">
                        @if($selectedSo->customer->image)
                            <button type="button" @click="$dispatch('open-lightbox', { url: '{{ Storage::url($selectedSo->customer->image) }}' })" class="shrink-0 hover:opacity-80 transition-opacity focus:outline-none" title="Lihat Foto Profil">
                                <img src="{{ Storage::url($selectedSo->customer->image) }}" alt="{{ $selectedSo->customer->name }}" class="w-7 h-7 sm:w-8 sm:h-8 rounded-full object-cover border border-zinc-200 dark:border-zinc-700 shadow-sm" />
                            </button>
                        @else
                            <div class="w-7 h-7 sm:w-8 sm:h-8 rounded-full bg-emerald-100 dark:bg-emerald-900/50 flex items-center justify-center text-[10px] sm:text-xs font-bold text-emerald-700 dark:text-emerald-400 shrink-0 uppercase shadow-sm border border-emerald-200 dark:border-emerald-800/50">
                                {{ substr($selectedSo->customer->name, 0, 2) }}
                            </div>
                        @endif
                        <div class="flex flex-col leading-tight">
                            <span class="text-xs sm:text-sm font-semibold text-zinc-700 dark:text-zinc-300">{{ $selectedSo->customer->name }}</span>
                            @if($selectedSo->customer->phone)
                                <span class="text-[10px] sm:text-xs text-zinc-500">{{ $selectedSo->customer->phone }}</span>
                            @endif
                        </div>
                    </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="mt-4 sm:mt-6" x-cloak>
            <div class="flex gap-2 border-b border-zinc-200 dark:border-zinc-700 pb-px mb-4 sm:mb-6 overflow-x-auto no-scrollbar">
                <button type="button" @click="tab = 'history'" :class="tab === 'history' ? 'border-emerald-600 text-emerald-600 dark:border-emerald-400 dark:text-emerald-400' : 'border-transparent text-zinc-500 hover:text-zinc-700 dark:hover:text-zinc-300'" class="whitespace-nowrap px-2 sm:px-4 py-2 border-b-2 font-bold text-xs sm:text-sm transition-colors flex items-center gap-1.5 sm:gap-2">
                    <flux:icon.clock class="w-3.5 h-3.5 sm:w-4 sm:h-4" />
                    <span class="sm:hidden">Riwayat</span>
                    <span class="hidden sm:inline">Riwayat Pembayaran</span>
                </button>
                @if($sisa > 0)
                <button type="button" @click="tab = 'form'" :class="tab === 'form' ? 'border-emerald-600 text-emerald-600 dark:border-emerald-400 dark:text-emerald-400' : 'border-transparent text-zinc-500 hover:text-zinc-700 dark:hover:text-zinc-300'" class="whitespace-nowrap px-2 sm:px-4 py-2 border-b-2 font-bold text-xs sm:text-sm transition-colors flex items-center gap-1.5 sm:gap-2">
                    <flux:icon.plus-circle class="w-3.5 h-3.5 sm:w-4 sm:h-4" />
                    <span class="sm:hidden">Catat</span>
                    <span class="hidden sm:inline">Catat Pembayaran</span>
                </button>
                @endif
            </div>

            @if($sisa > 0)
                {{-- TAB: FORM INPUT --}}
                <div x-show="tab === 'form'" style="display: none;" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-2" x-transition:enter-end="opacity-100 translate-y-0" class="space-y-4">
                    <!-- Baris 1: Nominal dan Rekening -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <div class="flex justify-between items-end mb-1 sm:mb-2">
                                <flux:label class="!mb-0 text-sm">Nominal Bayar <span class="text-red-500">*</span></flux:label>
                                <span class="text-[10px] font-bold text-rose-500">-{{ number_format($sisa, 0, ',', '.') }}</span>
                            </div>
                            <x-rupiah-input wire:model.live.debounce.300ms="paymentAmount" max="{{ max(0, $sisa) }}" placeholder="Contoh: 5.000.000" required />
                            <flux:error name="paymentAmount" />
                        </div>
                        <div>
                            <flux:select wire:model.live="financeAccountId" label="Rekening Tujuan (Penerimaan)" placeholder="Pilih rekening kas/bank..." required>
                                @foreach($accounts as $acc)
                                    <option value="{{ $acc->id }}">
                                        {{ $acc->name }} • Rp {{ number_format($acc->current_balance, 0, ',', '.') }}
                                    </option>
                                @endforeach
                            </flux:select>
                            <flux:error name="financeAccountId" />
                        </div>
                    </div>
                    
                    <!-- Baris 2: Metode, Tanggal/Catatan dan Gambar -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="space-y-4">
                            <flux:select wire:model="paymentMethod" label="Metode Pembayaran" required>
                                <flux:select.option value="transfer">Transfer Bank</flux:select.option>
                                <flux:select.option value="cash">Tunai / Cash</flux:select.option>
                                <flux:select.option value="edc">EDC / QRIS</flux:select.option>
                            </flux:select>
                            <flux:input type="date" wire:model="paymentDate" label="Tanggal" required />
                            <div>
                                <flux:textarea wire:model="paymentNotes" label="Catatan Jurnal / Referensi" placeholder="Keterangan tambahan..." />
                                <div class="mt-2 flex flex-wrap gap-1.5">
                                    <button type="button" wire:click="$set('paymentNotes', 'Pelunasan tagihan {{ $selectedSo->so_number }}')" class="px-2 py-1 bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-900/30 dark:hover:bg-emerald-800/50 text-emerald-700 dark:text-emerald-400 text-[10px] rounded transition-colors border border-emerald-200 dark:border-emerald-800/50">Pelunasan tagihan {{ $selectedSo->so_number }}</button>
                                    <button type="button" wire:click="$set('paymentNotes', 'DP tagihan {{ $selectedSo->so_number }}')" class="px-2 py-1 bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-900/30 dark:hover:bg-emerald-800/50 text-emerald-700 dark:text-emerald-400 text-[10px] rounded transition-colors border border-emerald-200 dark:border-emerald-800/50">DP tagihan {{ $selectedSo->so_number }}</button>
                                    <button type="button" wire:click="$set('paymentNotes', 'DP tambahan {{ $selectedSo->so_number }}')" class="px-2 py-1 bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-900/30 dark:hover:bg-emerald-800/50 text-emerald-700 dark:text-emerald-400 text-[10px] rounded transition-colors border border-emerald-200 dark:border-emerald-800/50">DP tambahan {{ $selectedSo->so_number }}</button>
                                </div>
                            </div>
                        </div>
                        <div>
                            <flux:label class="mb-1 sm:mb-2 text-sm">Bukti Transfer / Pembayaran (Opsional)</flux:label>
                            <x-image-cropper id="payment-cropper" wire:model="proof" :image="$proof && is_string($proof) && !str_starts_with($proof, 'data:image') ? $proof : null" accept="image/*" />
                            <flux:error name="proof" />
                        </div>
                    </div>
                    <flux:button wire:click="processPayment" wire:target="processPayment" wire:loading.attr="disabled" icon="arrow-up-tray" class="w-full mt-2 !bg-emerald-600 hover:!bg-emerald-700 !text-white !border-emerald-600">Proses & Catat Jurnal</flux:button>
                </div>
            @endif

            {{-- TAB: RIWAYAT PEMBAYARAN --}}
            <div x-show="tab === 'history'" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-2" x-transition:enter-end="opacity-100 translate-y-0">
                <div class="space-y-2 sm:space-y-3 max-h-[60vh] sm:max-h-[400px] overflow-y-auto custom-scrollbar pr-1 sm:pr-2">
                    @forelse($selectedSo->payments()->latest()->get() as $payment)
                        <div class="bg-white dark:bg-zinc-900 p-2.5 sm:p-3 rounded-lg border border-zinc-100 dark:border-zinc-800 text-xs sm:text-sm flex gap-2 sm:gap-3 relative overflow-hidden">
                            <div class="absolute top-0 right-0 bg-emerald-500 text-white text-[8px] sm:text-[9px] px-1.5 sm:px-2 py-0.5 rounded-bl-lg font-bold tracking-wide">TERCATAT</div>

                            <div class="flex-1 mt-2.5 sm:mt-3">
                                <div class="flex justify-between items-start mb-0.5 sm:mb-1">
                                    <span class="font-bold text-zinc-900 dark:text-zinc-100 text-sm sm:text-base">Rp {{ number_format($payment->amount, 0, ',', '.') }}</span>
                                    <span class="text-[9px] sm:text-[10px] text-zinc-400">{{ \Carbon\Carbon::parse($payment->payment_date)->format('d M Y') }}</span>
                                </div>
                                <div class="flex flex-wrap gap-1 sm:gap-2 text-[10px] sm:text-xs text-zinc-500">
                                    <span class="uppercase font-medium text-emerald-600 dark:text-emerald-400">VIA {{ $payment->financeAccount->name ?? 'KAS' }}</span>
                                    <span class="hidden sm:inline">â€¢</span>
                                    <span class="truncate w-full sm:w-auto">{{ $payment->notes ?: 'Tanpa catatan' }}</span>
                                </div>
                            </div>
                            @if($payment->proof_path)
                                <button type="button" @click="$dispatch('open-lightbox', { url: '{{ Storage::url($payment->proof_path) }}' })" class="shrink-0 w-12 h-12 sm:w-16 sm:h-16 mt-2 sm:mt-2 bg-zinc-100 dark:bg-zinc-800 rounded-md overflow-hidden hover:opacity-80 transition-opacity border border-zinc-200 dark:border-zinc-700 focus:outline-none" title="Lihat Bukti">
                                    <img src="{{ Storage::url($payment->proof_path) }}" class="w-full h-full object-cover" />
                                </button>
                            @endif
                        </div>
                    @empty
                        <div class="text-center text-zinc-500 text-xs py-4 italic">Belum ada pembayaran</div>
                    @endforelse
                </div>
                
                @php
                    $terbayarHistory = $selectedSo->payments()->where('status', 'verified')->sum('amount');
                    $sisaHistory = $selectedSo->total_amount - $terbayarHistory;
                @endphp
                <div class="mt-3 sm:mt-4 pt-2 sm:pt-3 border-t border-zinc-200 dark:border-zinc-700 text-xs sm:text-sm">
                    <div class="flex justify-between text-zinc-600 dark:text-zinc-400">
                        <span>Telah Dibayar:</span>
                        <span class="font-medium text-emerald-600 dark:text-emerald-400">Rp {{ number_format($terbayarHistory, 0, ',', '.') }}</span>
                    </div>
                    <div class="flex justify-between mt-0.5 sm:mt-1 font-bold">
                        <span class="text-zinc-800 dark:text-zinc-200">Sisa Piutang:</span>
                        <span class="{{ $sisaHistory <= 0 ? 'text-zinc-400' : 'text-red-600 dark:text-red-400' }}">Rp {{ number_format(max(0, $sisaHistory), 0, ',', '.') }}</span>
                    </div>
                </div>
            </div>
        </div>

    </div>
    @endif
</flux:modal>

{{-- Approval Modal --}}
<flux:modal wire:model="showApprovalModal" class="w-full sm:w-[95%] md:w-[32rem] md:max-w-xl">
    @if($selectedSo)
    <div class="space-y-4">
        <div class="flex justify-between items-center border-b border-zinc-200 dark:border-zinc-700 pb-3">
            <flux:heading size="lg">Review SPK Maklon</flux:heading>
        </div>
        
        <div class="bg-zinc-50 dark:bg-zinc-800/50 p-4 rounded-lg border border-zinc-200 dark:border-zinc-700 text-sm shadow-inner">
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <span class="text-zinc-500 text-xs">No PO/SPK:</span>
                    <div class="font-bold text-zinc-900 dark:text-zinc-100">{{ $selectedSo->so_number }}</div>
                </div>
                <div class="col-span-2 sm:col-span-1">
                    <span class="text-zinc-500 text-xs">customer Maklon:</span>
                    <div class="flex items-center gap-2 mt-1">
                        @if($selectedSo->customer && $selectedSo->customer->image)
                            <button type="button" @click="$dispatch('open-lightbox', { url: '{{ Storage::url($selectedSo->customer->image) }}' })" class="shrink-0 hover:opacity-80 transition-opacity">
                                <img src="{{ Storage::url($selectedSo->customer->image) }}" class="w-8 h-8 rounded-full object-cover border border-zinc-200">
                            </button>
                        @elseif($selectedSo->customer)
                            <div class="w-8 h-8 rounded-full bg-emerald-100 flex items-center justify-center text-[10px] font-bold text-emerald-700 shrink-0 uppercase">
                                {{ substr($selectedSo->customer->name, 0, 2) }}
                            </div>
                        @endif
                        <div class="flex flex-col">
                            <div class="font-bold text-zinc-900 dark:text-zinc-100 text-sm leading-tight">{{ $selectedSo->customer->name ?? '-' }}</div>
                            @if($selectedSo->customer && $selectedSo->customer->phone)
                                <div class="text-[10px] text-zinc-500">{{ $selectedSo->customer->phone }}</div>
                            @endif
                            @if($selectedSo->customer && ($selectedSo->customer->district || $selectedSo->customer->city))
                                <div class="text-[10px] text-zinc-500 line-clamp-1" title="{{ $selectedSo->customer->district }}, {{ $selectedSo->customer->city }}">{{ $selectedSo->customer->district }}, {{ $selectedSo->customer->city }}</div>
                            @endif
                        </div>
                    </div>
                </div>
                <div>
                    <span class="text-zinc-500 text-xs">Total Biaya Jasa:</span>
                    <div class="font-bold text-emerald-600 dark:text-emerald-400 text-lg">Rp {{ number_format($selectedSo->total_amount, 0, ',', '.') }}</div>
                </div>
                <div>
                    <span class="text-zinc-500 text-xs">Diajukan Oleh:</span>
                    <div class="font-semibold text-zinc-800 dark:text-zinc-200">{{ $selectedSo->creator->name ?? 'Sistem' }}</div>
                </div>
            </div>
            
            <div class="mt-4 pt-4 border-t border-zinc-200 dark:border-zinc-700">
                <span class="text-zinc-500 text-xs font-bold mb-2 block uppercase tracking-wider">Detail Item Produksi:</span>
                <ul class="space-y-2">
                    @foreach($selectedSo->items as $item)
                        <li class="flex justify-between items-center text-sm p-2 bg-white dark:bg-zinc-800 rounded border border-zinc-100 dark:border-zinc-700 gap-3">
                            <div class="flex items-center gap-3">
                                @if($item->item && $item->item->image)
                                    <button type="button" @click="$dispatch('open-lightbox', { url: '{{ Storage::url($item->item->image) }}' })" class="w-10 h-10 shrink-0 rounded bg-zinc-100 overflow-hidden border border-zinc-200 hover:opacity-80 transition-opacity" title="Lihat Foto Barang">
                                        <img src="{{ Storage::url($item->item->image) }}" class="w-full h-full object-cover">
                                    </button>
                                @else
                                    <div class="w-10 h-10 shrink-0 rounded bg-zinc-100 flex items-center justify-center text-zinc-400 border border-zinc-200">
                                        <flux:icon.photo class="w-5 h-5" />
                                    </div>
                                @endif
                                <div class="flex flex-col">
                                    <span class="font-medium text-zinc-700 dark:text-zinc-300 leading-tight">{{ $item->item->name ?? $item->item_name }}</span>
                                    <span class="text-[10px] text-zinc-500">{{ $item->item->code ?? '' }}</span>
                                </div>
                            </div>
                            <span class="font-bold text-zinc-900 dark:text-zinc-100 bg-zinc-100 dark:bg-zinc-700 px-2 py-0.5 rounded shrink-0">{{ $item->quantity }} pcs</span>
                        </li>
                    @endforeach
                </ul>
            </div>
            
            @if($selectedSo->notes)
            <div class="mt-4 pt-4 border-t border-zinc-200 dark:border-zinc-700">
                <span class="text-zinc-500 text-xs font-bold mb-1 block uppercase tracking-wider">Catatan Pengajuan:</span>
                <div class="text-zinc-700 dark:text-zinc-300 italic">{{ $selectedSo->notes }}</div>
            </div>
            @endif
        </div>
        
        <div x-show="$wire.isRejecting" x-collapse>
            <div class="pt-2">
                <flux:textarea wire:model="rejectReason" label="Alasan Penolakan" placeholder="Harap sebutkan alasan kenapa SPK ditolak..." class="mb-2" rows="3" />
            </div>
        </div>
        
        <div class="flex gap-3 justify-end pt-2 border-t border-zinc-200 dark:border-zinc-700 mt-4">
            <template x-if="!$wire.isRejecting">
                <flux:button variant="danger" wire:click="$set('isRejecting', true)" class="w-1/2">Tolak SPK</flux:button>
            </template>
            <template x-if="$wire.isRejecting">
                <div class="flex gap-3 w-full">
                    <flux:button wire:click="$set('isRejecting', false)" class="w-1/3">Batal</flux:button>
                    <flux:button variant="danger" wire:click="submitRejectSpk" class="w-2/3">Konfirmasi Tolak</flux:button>
                </div>
            </template>
            <template x-if="!$wire.isRejecting">
                <flux:button variant="primary" wire:click="approveSpk" class="w-1/2 bg-emerald-600 hover:bg-emerald-700 border-emerald-600 text-white">Setujui SPK</flux:button>
            </template>
        </div>
    </div>
    @endif
</flux:modal>
</div>
