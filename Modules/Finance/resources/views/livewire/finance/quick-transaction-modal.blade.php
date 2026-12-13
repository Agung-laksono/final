<?php

use function Livewire\Volt\{state, computed, on, updated};
use App\Services\BusinessModeService;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\FinanceAccount;
use Modules\Finance\Models\FinanceCategory;
use Modules\Finance\Services\FinanceService;

state([
    'show' => false,
    'transactionType' => 'expense',
    'accountId' => '',
    'categoryId' => '',
    'amount' => '',
    'transactionDate' => date('Y-m-d'),
    'description' => '',
]);

$accounts = computed(function () {
    return FinanceAccount::where('is_active', true)
        ->accessibleBy()
        ->orderBy('name')
        ->get();
});

$categories = computed(function () {
    return FinanceCategory::where('is_active', true)
        ->where('type', $this->transactionType)
        ->orderBy('name')
        ->get();
});

updated([
    'transactionType' => function () {
        $this->categoryId = '';
    },
]);

on([
    'open-quick-transaction-modal' => function ($type = 'expense') {
        $this->reset(['amount', 'description', 'categoryId']);
        $this->transactionType = in_array($type, ['income', 'expense'], true) ? $type : 'expense';
        $this->transactionDate = date('Y-m-d');

        $modeService = app(BusinessModeService::class);
        $modeService->ensureSoloDefaults(auth()->id());
        $defaultAccId = $modeService->getDefaultAccountId(true);
        $this->accountId = $defaultAccId ? (string) $defaultAccId : '';

        $this->show = true;
    },
]);

$save = function () {
    $canCreate = auth()->user()->hasAnyRole(['Super Admin', 'Manager'])
        || auth()->user()->can('finance.ledger.create');
    abort_unless($canCreate, 403);

    $cleanAmount = (float) str_replace(['.', ',', ' '], ['', '', ''], (string) $this->amount);
    $this->amount = $cleanAmount;

    $this->validate([
        'transactionType' => 'required|in:income,expense',
        'accountId' => 'required|exists:finance_accounts,id',
        'amount' => 'required|numeric|min:1',
        'transactionDate' => 'required|date',
        'description' => 'required|string|max:255',
    ], [
        'accountId.required' => 'Pilih rekening/kas.',
        'amount.min' => 'Nominal minimal Rp 1.',
        'description.required' => 'Keterangan transaksi wajib diisi.',
    ]);

    DB::transaction(function () use ($cleanAmount) {
        $catId = $this->categoryId ?: null;
        if (! $catId) {
            $fallbackName = $this->transactionType === 'income' ? 'Pendapatan Jasa / Lainnya' : 'Biaya Lain-lain (Expense)';
            $cat = FinanceCategory::firstOrCreate(
                ['name' => $fallbackName],
                ['type' => $this->transactionType, 'is_active' => true]
            );
            $catId = $cat->id;
        }

        $financeService = app(FinanceService::class);
        $tx = $financeService->recordTransaction(
            accountId: (int) $this->accountId,
            type: $this->transactionType,
            amount: $cleanAmount,
            date: $this->transactionDate,
            description: $this->description,
            reference: null,
            categoryId: (int) $catId,
            createdBy: auth()->id()
        );

        $prefix = $this->transactionType === 'income' ? 'BKM-' : 'BKK-';
        $tx->update([
            'transaction_number' => $prefix . date('Ym', strtotime($this->transactionDate)) . '-' . str_pad((string) $tx->id, 4, '0', STR_PAD_LEFT),
        ]);
    });

    $this->show = false;
    $this->dispatch('transaction-saved');
    \Flux::toast('Transaksi kas berhasil dicatat!', variant: 'success');
};

?>

<div>
    <flux:modal wire:model="show" class="md:w-[460px]">
        <form wire:submit="save" class="space-y-4">
            <div>
                <flux:heading size="lg">Catat Kas Cepat</flux:heading>
                <flux:subheading>Catat pemasukan atau pengeluaran operasional langsung ke buku kas.</flux:subheading>
            </div>

            <div class="grid grid-cols-2 gap-2 p-1 rounded-xl bg-zinc-100 dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700">
                <button type="button" wire:click="$set('transactionType', 'expense')"
                    class="py-2 px-3 rounded-lg text-xs font-bold transition-all {{ $transactionType === 'expense' ? 'bg-rose-600 text-white shadow-sm' : 'text-zinc-600 dark:text-zinc-300 hover:bg-white/60 dark:hover:bg-zinc-700/60' }}">
                    Kas Keluar (Biaya)
                </button>
                <button type="button" wire:click="$set('transactionType', 'income')"
                    class="py-2 px-3 rounded-lg text-xs font-bold transition-all {{ $transactionType === 'income' ? 'bg-emerald-600 text-white shadow-sm' : 'text-zinc-600 dark:text-zinc-300 hover:bg-white/60 dark:hover:bg-zinc-700/60' }}">
                    Kas Masuk
                </button>
            </div>

            <flux:input wire:model="amount" type="number" min="1" step="1" label="Nominal (Rp)" placeholder="Contoh: 150000" required />

            <flux:input wire:model="description" label="Keterangan" placeholder="Contoh: Beli lakban & plastik packing" required />

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <flux:select wire:model="accountId" label="Kas / Rekening" required>
                    <option value="">-- Pilih Akun --</option>
                    @foreach($this->accounts as $acc)
                        <option value="{{ $acc->id }}">{{ $acc->name }} (Rp {{ number_format($acc->current_balance, 0, ',', '.') }})</option>
                    @endforeach
                </flux:select>

                <flux:input wire:model="transactionDate" type="date" label="Tanggal" required />
            </div>

            <flux:select wire:model="categoryId" label="Kategori (Opsional)">
                <option value="">-- Otomatis (Umum) --</option>
                @foreach($this->categories as $cat)
                    <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                @endforeach
            </flux:select>

            <div class="flex justify-end gap-2 pt-2">
                <flux:button type="button" variant="ghost" wire:click="$set('show', false)">Batal</flux:button>
                <flux:button type="submit" variant="primary" icon="check">Simpan Transaksi</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
