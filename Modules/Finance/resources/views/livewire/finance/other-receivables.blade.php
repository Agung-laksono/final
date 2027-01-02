<?php

use function Livewire\Volt\{state, layout, title, computed, updated};
use Illuminate\Support\Facades\Storage;
use Modules\Finance\Models\FinanceAccount;
use Modules\Finance\Models\FinanceCategory;
use Modules\Finance\Models\FinanceReceivable;
use Modules\Finance\Services\FinanceService;
use App\Models\User;

layout('layouts.app');
title('Piutang Lainnya');

state([
    'search' => '',
    'typeFilter' => 'all',
    'statusFilter' => 'active', // active (unpaid+partial), overdue, unpaid, partial, paid, closed (written_off+void), all

    // Create Modal
    'showCreateModal' => false,
    'type' => 'employee_loan',
    'user_id' => '',
    'debtor_name' => '',
    'debtor_contact' => '',
    'amount' => '',
    'receivable_date' => date('Y-m-d'),
    'due_date' => '',
    'disburse_from_account' => true,
    'finance_account_id' => '',
    'finance_category_id' => '',
    'description' => '',
    'proof' => null,

    // Detail & Payment Modal
    'showDetailModal' => false,
    'selectedReceivableId' => null,
    'paymentAmount' => '',
    'paymentDate' => date('Y-m-d'),
    'paymentAccountId' => '',
    'paymentCategoryId' => '',
    'paymentNotes' => '',
    'paymentProof' => null,

    // Close / Write-off Modal
    'showCloseModal' => false,
    'closeTargetStatus' => 'written_off',
    'closeReason' => '',
]);

updated([
    'user_id' => function ($value) {
        if ($value) {
            $user = User::find($value);
            if ($user) {
                $this->debtor_name = $user->name;
                $this->debtor_contact = $user->email ?? '';
            }
        }
    },
]);

$accounts = computed(function () {
    return FinanceAccount::where('is_active', true)
        ->whereNotIn('type', ['vendor_deposit', 'customer_deposit'])
        ->accessibleBy()
        ->orderBy('name')
        ->get();
});

$expenseCategories = computed(function () {
    return FinanceCategory::where('is_active', true)
        ->where('type', 'expense')
        ->orderBy('name')
        ->get();
});

$incomeCategories = computed(function () {
    return FinanceCategory::where('is_active', true)
        ->where('type', 'income')
        ->orderBy('name')
        ->get();
});

$users = computed(function () {
    return User::orderBy('name')->get(['id', 'name', 'email']);
});

$selectedReceivable = computed(function () {
    if (! $this->selectedReceivableId) {
        return null;
    }

    return FinanceReceivable::with(['account', 'category', 'user', 'creator', 'payments.account', 'payments.creator'])
        ->find($this->selectedReceivableId);
});

$summary = computed(function () {
    $all = FinanceReceivable::all();
    $active = $all->whereIn('status', ['unpaid', 'partial']);
    $overdue = $active->filter(fn ($r) => $r->is_overdue);

    return [
        'active_total' => $active->sum(fn ($r) => $r->remaining_amount),
        'active_count' => $active->count(),
        'overdue_total' => $overdue->sum(fn ($r) => $r->remaining_amount),
        'overdue_count' => $overdue->count(),
        'collected_total' => $all->whereNotIn('status', ['void'])->sum('paid_amount'),
        'paid_count' => $all->where('status', 'paid')->count(),
    ];
});

$receivables = computed(function () {
    $query = FinanceReceivable::with(['account', 'user', 'creator']);

    if ($this->search) {
        $term = '%' . trim((string) $this->search) . '%';
        $query->where(function ($q) use ($term) {
            $q->where('receivable_number', 'like', $term)
                ->orWhere('debtor_name', 'like', $term)
                ->orWhere('debtor_contact', 'like', $term)
                ->orWhere('description', 'like', $term);
        });
    }

    if ($this->typeFilter !== 'all') {
        $query->where('type', $this->typeFilter);
    }

    if ($this->statusFilter === 'active') {
        $query->whereIn('status', ['unpaid', 'partial']);
    } elseif ($this->statusFilter === 'overdue') {
        $query->whereIn('status', ['unpaid', 'partial'])
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', now()->toDateString());
    } elseif ($this->statusFilter === 'closed') {
        $query->whereIn('status', ['written_off', 'void']);
    } elseif ($this->statusFilter !== 'all') {
        $query->where('status', $this->statusFilter);
    }

    return $query->orderByRaw("CASE WHEN status IN ('unpaid', 'partial') THEN 0 ELSE 1 END")
        ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
        ->orderBy('due_date', 'asc')
        ->latest('id')
        ->get();
});

$openCreateModal = function () {
    abort_unless(auth()->user()->can('finance.receivables.create'), 403, 'Anda tidak memiliki izin mencatat piutang baru.');

    $this->resetValidation();
    $this->reset([
        'user_id', 'debtor_name', 'debtor_contact', 'amount',
        'due_date', 'finance_account_id', 'finance_category_id', 'description', 'proof',
    ]);
    $this->type = 'employee_loan';
    $this->receivable_date = date('Y-m-d');
    $this->disburse_from_account = true;
    $this->showCreateModal = true;
};

$saveReceivable = function () {
    abort_unless(auth()->user()->can('finance.receivables.create'), 403, 'Anda tidak memiliki izin mencatat piutang baru.');

    $rules = [
        'type' => 'required|in:employee_loan,third_party,vendor_claim,other',
        'debtor_name' => 'required|string|max:255',
        'debtor_contact' => 'nullable|string|max:255',
        'user_id' => 'nullable|exists:users,id',
        'amount' => 'required|numeric|min:1',
        'receivable_date' => 'required|date',
        'due_date' => 'nullable|date|after_or_equal:receivable_date',
        'disburse_from_account' => 'boolean',
        'finance_category_id' => 'nullable|exists:finance_categories,id',
        'description' => 'nullable|string|max:500',
    ];

    if ($this->disburse_from_account) {
        $rules['finance_account_id'] = 'required|exists:finance_accounts,id';
    }

    $this->validate($rules, [
        'debtor_name.required' => 'Nama pihak / peminjam wajib diisi.',
        'amount.required' => 'Nominal piutang wajib diisi.',
        'amount.min' => 'Nominal piutang minimal Rp 1.',
        'finance_account_id.required' => 'Pilih rekening sumber kas/bank untuk pencairan.',
        'due_date.after_or_equal' => 'Tanggal jatuh tempo tidak boleh sebelum tanggal piutang.',
    ]);

    try {
        $proofPath = null;
        if ($this->proof && is_string($this->proof) && str_starts_with($this->proof, 'data:image')) {
            $base64 = preg_replace('/^data:image\/\w+;base64,/', '', $this->proof);
            $decoded = base64_decode($base64);
            $filename = 'finance_receivables/' . uniqid('rcv_') . '.webp';
            Storage::disk('public')->put($filename, $decoded);
            $proofPath = $filename;
        }

        app(FinanceService::class)->createOtherReceivable([
            'type' => $this->type,
            'user_id' => $this->user_id ?: null,
            'debtor_name' => trim($this->debtor_name),
            'debtor_contact' => $this->debtor_contact ?: null,
            'finance_account_id' => $this->disburse_from_account ? $this->finance_account_id : null,
            'finance_category_id' => $this->finance_category_id ?: null,
            'amount' => $this->amount,
            'receivable_date' => $this->receivable_date,
            'due_date' => $this->due_date ?: null,
            'disburse_from_account' => $this->disburse_from_account,
            'description' => $this->description ?: null,
            'proof_path' => $proofPath,
        ], auth()->id());

        $this->showCreateModal = false;
        $this->dispatch('reset-cropper');
        \Flux::toast('Catatan piutang berhasil disimpan.', variant: 'success');
    } catch (\Exception $e) {
        \Flux::toast($e->getMessage(), variant: 'danger');
    }
};

$openDetailModal = function (int $id) {
    $this->resetValidation();
    $this->selectedReceivableId = $id;
    $this->paymentAmount = '';
    $this->paymentDate = date('Y-m-d');
    $this->paymentAccountId = '';
    $this->paymentCategoryId = '';
    $this->paymentNotes = '';
    $this->paymentProof = null;
    $this->showDetailModal = true;
};

$fillFullRemaining = function () {
    $receivable = $this->selectedReceivable;
    if ($receivable) {
        $this->paymentAmount = (int) round($receivable->remaining_amount);
    }
};

$recordPayment = function () {
    abort_unless(auth()->user()->can('finance.receivables.update'), 403, 'Anda tidak memiliki izin mencatat pelunasan piutang.');

    $receivable = $this->selectedReceivable;
    if (! $receivable) {
        return;
    }

    $remaining = $receivable->remaining_amount;

    $this->validate([
        'paymentAmount' => 'required|numeric|min:1|max:' . max(1, $remaining),
        'paymentDate' => 'required|date',
        'paymentAccountId' => 'required|exists:finance_accounts,id',
        'paymentCategoryId' => 'nullable|exists:finance_categories,id',
        'paymentNotes' => 'nullable|string|max:500',
    ], [
        'paymentAmount.required' => 'Nominal pelunasan wajib diisi.',
        'paymentAmount.max' => 'Nominal tidak boleh melebihi sisa tagihan (Rp ' . number_format($remaining, 0, ',', '.') . ').',
        'paymentAccountId.required' => 'Pilih rekening kas/bank penerima dana.',
    ]);

    try {
        $proofPath = null;
        if ($this->paymentProof && is_string($this->paymentProof) && str_starts_with($this->paymentProof, 'data:image')) {
            $base64 = preg_replace('/^data:image\/\w+;base64,/', '', $this->paymentProof);
            $decoded = base64_decode($base64);
            $filename = 'finance_receivables/' . uniqid('pay_') . '.webp';
            Storage::disk('public')->put($filename, $decoded);
            $proofPath = $filename;
        }

        app(FinanceService::class)->recordOtherReceivablePayment($receivable, [
            'finance_account_id' => $this->paymentAccountId,
            'finance_category_id' => $this->paymentCategoryId ?: null,
            'amount' => $this->paymentAmount,
            'payment_date' => $this->paymentDate,
            'notes' => $this->paymentNotes ?: null,
            'proof_path' => $proofPath,
        ], auth()->id());

        $this->paymentAmount = '';
        $this->paymentDate = date('Y-m-d');
        $this->paymentAccountId = '';
        $this->paymentCategoryId = '';
        $this->paymentNotes = '';
        $this->paymentProof = null;
        $this->dispatch('payment-saved');
        $this->dispatch('reset-cropper');
        \Flux::toast('Pelunasan piutang berhasil dicatat ke buku besar.', variant: 'success');
    } catch (\Exception $e) {
        \Flux::toast($e->getMessage(), variant: 'danger');
    }
};

$openCloseModal = function (int $id) {
    abort_unless(auth()->user()->can('finance.receivables.delete'), 403, 'Anda tidak memiliki izin menutup/menghapus buku piutang.');

    $receivable = FinanceReceivable::find($id);
    if (! $receivable) {
        return;
    }

    $this->selectedReceivableId = $id;
    $this->closeTargetStatus = (float) $receivable->paid_amount > 0 ? 'written_off' : 'written_off';
    $this->closeReason = '';
    $this->resetValidation();
    $this->showCloseModal = true;
};

$submitCloseReceivable = function () {
    abort_unless(auth()->user()->can('finance.receivables.delete'), 403, 'Anda tidak memiliki izin menutup/menghapus buku piutang.');

    $receivable = FinanceReceivable::find($this->selectedReceivableId);
    if (! $receivable) {
        return;
    }

    $this->validate([
        'closeTargetStatus' => 'required|in:written_off,void',
        'closeReason' => 'required|string|min:5|max:300',
    ], [
        'closeReason.required' => 'Alasan penutupan piutang wajib diisi.',
        'closeReason.min' => 'Alasan minimal 5 karakter.',
    ]);

    try {
        app(FinanceService::class)->closeOtherReceivable($receivable, $this->closeTargetStatus, trim($this->closeReason));
        $this->showCloseModal = false;
        \Flux::toast('Status piutang berhasil diperbarui.', variant: 'warning');
    } catch (\Exception $e) {
        \Flux::toast($e->getMessage(), variant: 'danger');
    }
};

?>

@php
    $typeOptions = \Modules\Finance\Models\FinanceReceivable::TYPES;
    $statusFilterLabels = [
        'active' => 'Aktif (Belum Lunas)',
        'overdue' => 'Jatuh Tempo / Telat',
        'unpaid' => 'Belum Dibayar',
        'partial' => 'Dibayar Sebagian',
        'paid' => 'Lunas',
        'closed' => 'Hapus Buku / Batal',
        'all' => 'Semua Status',
    ];
    $hasActiveFilter = $typeFilter !== 'all' || $statusFilter !== 'active';
@endphp

<div class="space-y-6">
    <x-table.header searchModel="search" searchPlaceholder="Cari no piutang, nama pihak, keterangan...">
        <flux:dropdown position="bottom" align="end" class="shrink-0">
            <button type="button"
                    title="Filter Piutang"
                    aria-label="Filter Piutang"
                    class="relative inline-flex items-center justify-center w-8 h-8 rounded-lg border transition-colors {{ $hasActiveFilter ? 'border-sky-300 dark:border-sky-700 bg-sky-50 dark:bg-sky-950/40 text-sky-600 dark:text-sky-400' : 'border-zinc-200/80 dark:border-zinc-700/80 bg-zinc-50/80 dark:bg-zinc-800/80 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-700/80 hover:text-zinc-900 dark:hover:text-white' }}">
                <flux:icon.funnel class="w-4 h-4 shrink-0" />
                @if($hasActiveFilter)
                    <span class="absolute -top-1 -right-1 w-2.5 h-2.5 rounded-full bg-sky-500 border-2 border-white dark:border-zinc-900"></span>
                @endif
            </button>

            <flux:menu class="!p-0 !border-0 !bg-transparent !shadow-none !w-[max-content] !min-w-0">
                <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 shadow-2xl rounded-2xl w-64 p-4 space-y-3">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-zinc-500 border-b border-zinc-100 dark:border-zinc-800 pb-1.5">
                        Filter Piutang
                    </div>

                    <flux:select wire:model.live="statusFilter" label="Status">
                        @foreach($statusFilterLabels as $key => $label)
                            <flux:select.option value="{{ $key }}">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:select wire:model.live="typeFilter" label="Jenis Piutang">
                        <flux:select.option value="all">Semua Jenis</flux:select.option>
                        @foreach($typeOptions as $key => $label)
                            <flux:select.option value="{{ $key }}">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
            </flux:menu>
        </flux:dropdown>

        @can('finance.receivables.create')
            <flux:button variant="primary" size="sm" icon="plus" wire:click="openCreateModal" class="shrink-0">
                Catat Piutang
            </flux:button>
        @endcan
    </x-table.header>

    {{-- Header Title --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
        <div>
            <flux:heading size="xl">Piutang Lainnya</flux:heading>
            <flux:subheading>Lacak kasbon karyawan, pinjaman pihak ketiga, klaim vendor, dan piutang di luar Sales Order.</flux:subheading>
        </div>
        <a href="{{ route('finance.receivables') }}" wire:navigate class="inline-flex items-center gap-1.5 text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">
            <flux:icon.arrow-right class="w-3.5 h-3.5" />
            <span>Lihat Piutang Penjualan (SO)</span>
        </a>
    </div>

    {{-- Summary Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white dark:bg-zinc-900 border border-blue-200 dark:border-blue-900/50 rounded-2xl p-5 shadow-sm flex flex-col justify-between">
            <div>
                <div class="text-xs font-semibold text-zinc-500 dark:text-zinc-400 flex items-center gap-1.5 mb-1">
                    <flux:icon.clock class="w-4 h-4 text-blue-500" />
                    <span>Sisa Piutang Aktif</span>
                </div>
                <div class="text-2xl font-black text-blue-600 dark:text-blue-400">
                    Rp {{ number_format($this->summary['active_total'], 0, ',', '.') }}
                </div>
            </div>
            <div class="text-[11px] text-zinc-400 mt-2">
                {{ $this->summary['active_count'] }} catatan belum lunas
            </div>
        </div>

        <div class="bg-white dark:bg-zinc-900 border border-rose-200 dark:border-rose-900/50 rounded-2xl p-5 shadow-sm flex flex-col justify-between">
            <div>
                <div class="text-xs font-semibold text-zinc-500 dark:text-zinc-400 flex items-center gap-1.5 mb-1">
                    <flux:icon.exclamation-triangle class="w-4 h-4 text-rose-500" />
                    <span>Melewati Jatuh Tempo</span>
                </div>
                <div class="text-2xl font-black text-rose-600 dark:text-rose-400">
                    Rp {{ number_format($this->summary['overdue_total'], 0, ',', '.') }}
                </div>
            </div>
            <div class="text-[11px] text-zinc-400 mt-2">
                {{ $this->summary['overdue_count'] }} piutang terlambat
            </div>
        </div>

        <div class="bg-white dark:bg-zinc-900 border border-emerald-200 dark:border-emerald-900/50 rounded-2xl p-5 shadow-sm flex flex-col justify-between">
            <div>
                <div class="text-xs font-semibold text-zinc-500 dark:text-zinc-400 flex items-center gap-1.5 mb-1">
                    <flux:icon.check-circle class="w-4 h-4 text-emerald-500" />
                    <span>Total Sudah Tertagih</span>
                </div>
                <div class="text-2xl font-black text-emerald-600 dark:text-emerald-400">
                    Rp {{ number_format($this->summary['collected_total'], 0, ',', '.') }}
                </div>
            </div>
            <div class="text-[11px] text-zinc-400 mt-2">
                {{ $this->summary['paid_count'] }} piutang telah lunas
            </div>
        </div>
    </div>

    {{-- Table List --}}
    <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-2xl shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-zinc-50 dark:bg-zinc-800/80 text-zinc-500 uppercase text-[10px] font-bold tracking-wider">
                    <tr>
                        <th class="px-4 py-3">No. Piutang & Tanggal</th>
                        <th class="px-4 py-3">Pihak / Debitur</th>
                        <th class="px-4 py-3">Jenis & Keterangan</th>
                        <th class="px-4 py-3">Jatuh Tempo</th>
                        <th class="px-4 py-3 text-right">Total & Progres</th>
                        <th class="px-4 py-3 text-right">Sisa Tagihan</th>
                        <th class="px-4 py-3 text-center">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                    @forelse($this->receivables as $item)
                        @php
                            $remaining = $item->remaining_amount;
                            $progress = $item->progress_percent;
                            $statusBadgeColor = match($item->status) {
                                'paid' => 'emerald',
                                'partial' => 'amber',
                                'unpaid' => 'zinc',
                                'written_off' => 'rose',
                                'void' => 'red',
                                default => 'zinc',
                            };
                            $dueText = '-';
                            $dueClass = 'text-zinc-500';
                            if ($item->due_date) {
                                $dueText = $item->due_date->format('d M Y');
                                if (in_array($item->status, ['unpaid', 'partial'], true)) {
                                    $diff = now()->startOfDay()->diffInDays($item->due_date->copy()->startOfDay(), false);
                                    if ($diff < 0) {
                                        $dueClass = 'text-rose-600 dark:text-rose-400 font-bold';
                                        $dueText .= ' (Telat ' . abs((int) $diff) . 'h)';
                                    } elseif ($diff === 0) {
                                        $dueClass = 'text-amber-600 dark:text-amber-400 font-bold';
                                        $dueText .= ' (Hari ini)';
                                    } else {
                                        $dueText .= ' (Sisa ' . (int) $diff . 'h)';
                                    }
                                }
                            }
                        @endphp
                        <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-800/50 transition-colors">
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="font-mono font-bold text-zinc-900 dark:text-zinc-100">{{ $item->receivable_number }}</div>
                                <div class="text-[11px] text-zinc-400">{{ $item->receivable_date->format('d M Y') }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-bold text-zinc-900 dark:text-zinc-100">{{ $item->debtor_name }}</div>
                                @if($item->debtor_contact)
                                    <div class="text-[11px] text-zinc-400">{{ $item->debtor_contact }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 max-w-xs">
                                <flux:badge size="sm" color="indigo" class="mb-1">{{ $item->type_label }}</flux:badge>
                                @if($item->description)
                                    <div class="text-zinc-600 dark:text-zinc-400 line-clamp-2" title="{{ $item->description }}">{{ $item->description }}</div>
                                @endif
                                @if($item->disburse_from_account && $item->account)
                                    <div class="text-[10px] text-zinc-400 mt-0.5">Sumber: {{ $item->account->name }}</div>
                                @elseif(!$item->disburse_from_account)
                                    <div class="text-[10px] text-zinc-400 mt-0.5 italic">Saldo awal / Non-kas</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap {{ $dueClass }}">
                                {{ $dueText }}
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <div class="font-mono font-bold text-zinc-900 dark:text-zinc-100">Rp {{ number_format($item->amount, 0, ',', '.') }}</div>
                                <div class="text-[10px] text-emerald-600 dark:text-emerald-400">Terbayar: Rp {{ number_format($item->paid_amount, 0, ',', '.') }} ({{ $progress }}%)</div>
                                <div class="w-24 ml-auto h-1.5 bg-zinc-200 dark:bg-zinc-700 rounded-full overflow-hidden mt-1">
                                    <div class="h-full bg-emerald-500 rounded-full" style="width: {{ $progress }}%"></div>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap font-mono font-black {{ $remaining > 0 && in_array($item->status, ['unpaid', 'partial'], true) ? 'text-rose-600 dark:text-rose-400' : 'text-zinc-400' }}">
                                {{ in_array($item->status, ['written_off', 'void'], true) ? '-' : 'Rp ' . number_format($remaining, 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3 text-center whitespace-nowrap">
                                <flux:badge size="sm" :color="$statusBadgeColor">{{ $item->status_label }}</flux:badge>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    @if(in_array($item->status, ['unpaid', 'partial'], true) && auth()->user()->can('finance.receivables.update'))
                                        <flux:button size="xs" variant="primary" icon="banknotes" wire:click="openDetailModal({{ $item->id }})">
                                            Terima Bayar
                                        </flux:button>
                                    @else
                                        <flux:button size="xs" variant="ghost" icon="eye" wire:click="openDetailModal({{ $item->id }})">
                                            Detail
                                        </flux:button>
                                    @endif

                                    @if(in_array($item->status, ['unpaid', 'partial'], true) && auth()->user()->can('finance.receivables.delete'))
                                        <flux:button size="xs" variant="ghost" icon="x-circle" wire:click="openCloseModal({{ $item->id }})" title="Hapus Buku / Batalkan" class="text-rose-500 hover:text-rose-600" />
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-6 py-12 text-center text-zinc-400 italic">
                                Belum ada catatan piutang sesuai filter ini. Klik <strong>Catat Piutang</strong> untuk menambahkan.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Modal: Catat Piutang Baru --}}
    <flux:modal wire:model="showCreateModal" class="w-full sm:w-[95vw] max-w-2xl">
        <form wire:submit="saveReceivable" class="space-y-5">
            <div>
                <flux:heading size="lg">Catat Piutang Lainnya</flux:heading>
                <flux:subheading>Catat kasbon karyawan, pinjaman pihak ketiga, klaim vendor, atau piutang di luar Sales Order.</flux:subheading>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <flux:select wire:model.live="type" label="Jenis Piutang" required>
                    @foreach($typeOptions as $key => $label)
                        <flux:select.option value="{{ $key }}">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:select wire:model.live="user_id" label="Karyawan Terkait (Opsional)">
                    <flux:select.option value="">-- Bukan Karyawan / Isi Manual --</flux:select.option>
                    @foreach($this->users as $usr)
                        <flux:select.option value="{{ $usr->id }}">{{ $usr->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <flux:input wire:model="debtor_name" label="Nama Pihak / Debitur" placeholder="Contoh: Budi Santoso / CV Mitra" required />
                <flux:input wire:model="debtor_contact" label="Kontak (HP / Email)" placeholder="Opsional: 0812..." />
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <flux:label class="mb-1 text-sm">Nominal Piutang <span class="text-red-500">*</span></flux:label>
                    <x-rupiah-input wire:model="amount" placeholder="Contoh: 1.000.000" required />
                    <flux:error name="amount" />
                </div>
                <flux:input type="date" wire:model="receivable_date" label="Tanggal Piutang" required />
                <flux:input type="date" wire:model="due_date" label="Jatuh Tempo (Opsional)" />
            </div>

            <div class="p-4 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800/50 space-y-4">
                <flux:checkbox wire:model.live="disburse_from_account" label="Cairkan dana langsung dari rekening Kas/Bank" description="Jika aktif, saldo rekening sumber akan langsung berkurang dan tercatat di Buku Besar sebagai pengeluaran. Matikan jika hanya mencatat saldo piutang historis/non-kas." />

                @if($disburse_from_account)
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <flux:select wire:model="finance_account_id" label="Rekening Sumber Dana" required>
                            <flux:select.option value="">Pilih rekening kas/bank...</flux:select.option>
                            @foreach($this->accounts as $acc)
                                <flux:select.option value="{{ $acc->id }}">{{ $acc->name }} (Rp {{ number_format($acc->current_balance, 0, ',', '.') }})</flux:select.option>
                            @endforeach
                        </flux:select>

                        <flux:select wire:model="finance_category_id" label="Kategori Pengeluaran (Opsional)">
                            <flux:select.option value="">Tanpa Kategori</flux:select.option>
                            @foreach($this->expenseCategories as $cat)
                                <flux:select.option value="{{ $cat->id }}">{{ $cat->name }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>
                @endif
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <flux:textarea wire:model="description" label="Keterangan / Keperluan" placeholder="Catatan perjanjian, termin cicilan, atau keperluan..." rows="4" />
                <div>
                    <flux:label class="mb-1 text-sm">Bukti / Dokumen (Opsional)</flux:label>
                    <x-image-cropper id="create-receivable-cropper" wire:model="proof" accept="image/*" />
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-2 border-t border-zinc-200 dark:border-zinc-700">
                <flux:button type="button" variant="ghost" wire:click="$set('showCreateModal', false)">Batal</flux:button>
                <flux:button type="submit" variant="primary" icon="check">Simpan Piutang</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Modal: Detail & Terima Pembayaran --}}
    <flux:modal wire:model="showDetailModal" class="w-full sm:w-[95vw] max-w-2xl !p-0">
        @if($this->selectedReceivable)
            @php
                $rcv = $this->selectedReceivable;
                $remainingRcv = $rcv->remaining_amount;
                $canPay = in_array($rcv->status, ['unpaid', 'partial'], true) && $remainingRcv > 0 && auth()->user()->can('finance.receivables.update');
            @endphp
            <div class="p-6" x-data="{ tab: 'history' }" x-effect="if ($wire.showDetailModal) { tab = 'history' }" @payment-saved.window="tab = 'history'">
                <div class="flex items-start justify-between gap-4 pb-4 border-b border-zinc-200 dark:border-zinc-700">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="font-mono text-xs font-bold px-2 py-0.5 rounded bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-300">{{ $rcv->receivable_number }}</span>
                            <flux:badge size="sm" color="indigo">{{ $rcv->type_label }}</flux:badge>
                        </div>
                        <h3 class="text-lg font-bold text-zinc-900 dark:text-zinc-100 mt-1">{{ $rcv->debtor_name }}</h3>
                        <div class="text-xs text-zinc-500">
                            Tagihan: <strong class="text-zinc-900 dark:text-zinc-100">Rp {{ number_format($rcv->amount, 0, ',', '.') }}</strong>
                            • Sisa: <strong class="text-rose-600 dark:text-rose-400">Rp {{ number_format($remainingRcv, 0, ',', '.') }}</strong>
                        </div>
                    </div>
                    @if($rcv->proof_path)
                        <button type="button" @click="$dispatch('open-lightbox', { url: '{{ Storage::url($rcv->proof_path) }}' })" class="w-14 h-14 rounded-lg overflow-hidden border border-zinc-200 dark:border-zinc-700 shrink-0 hover:opacity-80" title="Lihat Bukti Awal">
                            <img src="{{ Storage::url($rcv->proof_path) }}" class="w-full h-full object-cover" />
                        </button>
                    @endif
                </div>

                <div class="flex gap-2 border-b border-zinc-200 dark:border-zinc-700 mt-4 mb-5">
                    <button type="button" @click="tab = 'history'" :class="tab === 'history' ? 'border-emerald-600 text-emerald-600 dark:border-emerald-400 dark:text-emerald-400' : 'border-transparent text-zinc-500'" class="px-3 py-2 border-b-2 text-xs sm:text-sm font-bold flex items-center gap-1.5">
                        <flux:icon.clock class="w-4 h-4" />
                        <span>Riwayat Pelunasan ({{ $rcv->payments->count() }})</span>
                    </button>
                    @if($canPay)
                        <button type="button" @click="tab = 'pay'" :class="tab === 'pay' ? 'border-emerald-600 text-emerald-600 dark:border-emerald-400 dark:text-emerald-400' : 'border-transparent text-zinc-500'" class="px-3 py-2 border-b-2 text-xs sm:text-sm font-bold flex items-center gap-1.5">
                            <flux:icon.plus-circle class="w-4 h-4" />
                            <span>Catat Pembayaran Masuk</span>
                        </button>
                    @endif
                </div>

                {{-- Tab Riwayat --}}
                <div x-show="tab === 'history'" class="space-y-4">
                    @if($rcv->description)
                        <div class="p-3 rounded-lg bg-zinc-50 dark:bg-zinc-800/60 border border-zinc-200 dark:border-zinc-700 text-xs text-zinc-700 dark:text-zinc-300 whitespace-pre-line">{{ $rcv->description }}</div>
                    @endif

                    <div class="space-y-2 max-h-72 overflow-y-auto pr-1">
                        @forelse($rcv->payments->sortByDesc('id') as $pay)
                            <div class="p-3 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 flex items-center justify-between gap-3 text-xs">
                                <div>
                                    <div class="font-bold text-emerald-600 dark:text-emerald-400 text-sm">Rp {{ number_format($pay->amount, 0, ',', '.') }}</div>
                                    <div class="text-zinc-500">
                                        {{ $pay->payment_date->format('d M Y') }} • Masuk ke <strong>{{ $pay->account->name ?? 'Kas' }}</strong>
                                    </div>
                                    @if($pay->notes)
                                        <div class="text-zinc-600 dark:text-zinc-400 mt-0.5">{{ $pay->notes }}</div>
                                    @endif
                                </div>
                                @if($pay->proof_path)
                                    <button type="button" @click="$dispatch('open-lightbox', { url: '{{ Storage::url($pay->proof_path) }}' })" class="w-12 h-12 rounded-md overflow-hidden border border-zinc-200 dark:border-zinc-700 shrink-0 hover:opacity-80">
                                        <img src="{{ Storage::url($pay->proof_path) }}" class="w-full h-full object-cover" />
                                    </button>
                                @endif
                            </div>
                        @empty
                            <div class="text-center py-6 text-xs text-zinc-400 italic">Belum ada pembayaran/cicilan yang tercatat.</div>
                        @endforelse
                    </div>
                </div>

                {{-- Tab Form Bayar --}}
                @if($canPay)
                    <div x-show="tab === 'pay'" style="display: none;" class="space-y-4">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <div class="flex justify-between items-center mb-1">
                                    <flux:label class="!mb-0 text-sm">Nominal Masuk <span class="text-red-500">*</span></flux:label>
                                    <button type="button" wire:click="fillFullRemaining" class="text-[11px] font-bold text-indigo-600 dark:text-indigo-400 hover:underline">
                                        Lunasi Sisa
                                    </button>
                                </div>
                                <x-rupiah-input wire:model="paymentAmount" max="{{ (int) ceil($remainingRcv) }}" placeholder="Contoh: 500.000" required />
                                <flux:error name="paymentAmount" />
                            </div>

                            <flux:select wire:model="paymentAccountId" label="Rekening Tujuan (Penerimaan)" required>
                                <flux:select.option value="">Pilih rekening kas/bank...</flux:select.option>
                                @foreach($this->accounts as $acc)
                                    <flux:select.option value="{{ $acc->id }}">{{ $acc->name }} (Rp {{ number_format($acc->current_balance, 0, ',', '.') }})</flux:select.option>
                                @endforeach
                            </flux:select>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <flux:input type="date" wire:model="paymentDate" label="Tanggal Diterima" required />
                            <flux:select wire:model="paymentCategoryId" label="Kategori Pemasukan (Opsional)">
                                <flux:select.option value="">Tanpa Kategori</flux:select.option>
                                @foreach($this->incomeCategories as $cat)
                                    <flux:select.option value="{{ $cat->id }}">{{ $cat->name }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <flux:textarea wire:model="paymentNotes" label="Catatan Pembayaran" placeholder="Misal: Cicilan ke-1 atau pelunasan via transfer..." rows="3" />
                            <div>
                                <flux:label class="mb-1 text-sm">Bukti Transfer (Opsional)</flux:label>
                                <x-image-cropper id="pay-receivable-cropper" wire:model="paymentProof" accept="image/*" />
                            </div>
                        </div>

                        <flux:button type="button" wire:click="recordPayment" wire:target="recordPayment" wire:loading.attr="disabled" variant="primary" icon="check" class="w-full">
                            Simpan Pelunasan & Catat ke Buku Besar
                        </flux:button>
                    </div>
                @endif
            </div>
        @endif
    </flux:modal>

    {{-- Modal: Hapus Buku / Batalkan --}}
    <flux:modal wire:model="showCloseModal" class="w-full sm:w-[95vw] max-w-md">
        @if($this->selectedReceivable)
            <form wire:submit="submitCloseReceivable" class="space-y-4">
                <div>
                    <flux:heading size="lg">Tutup / Hapus Buku Piutang</flux:heading>
                    <flux:subheading>Piutang <strong>{{ $this->selectedReceivable->receivable_number }}</strong> ({{ $this->selectedReceivable->debtor_name }})</flux:subheading>
                </div>

                <flux:radio.group wire:model="closeTargetStatus" label="Tindakan">
                    <flux:radio value="written_off" label="Hapus Buku (Write-off)" description="Piutang dianggap tak tertagih dan dikeluarkan dari daftar aktif tanpa mengubah saldo kas." />
                    @if((float) $this->selectedReceivable->paid_amount <= 0)
                        <flux:radio value="void" label="Batalkan (Void)" description="Tandai catatan piutang ini batal." />
                    @endif
                </flux:radio.group>

                <flux:textarea wire:model="closeReason" label="Alasan Penutupan" placeholder="Jelaskan alasan hapus buku atau pembatalan..." rows="3" required />

                <div class="flex justify-end gap-2 pt-2">
                    <flux:button type="button" variant="ghost" wire:click="$set('showCloseModal', false)">Batal</flux:button>
                    <flux:button type="submit" variant="danger">Konfirmasi</flux:button>
                </div>
            </form>
        @endif
    </flux:modal>
</div>
