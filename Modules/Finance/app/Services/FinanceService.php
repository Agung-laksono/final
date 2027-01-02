<?php

namespace Modules\Finance\Services;

use Modules\Finance\Models\FinanceAccount;
use Modules\Finance\Models\FinanceReceivable;
use Modules\Finance\Models\FinanceReceivablePayment;
use Modules\Finance\Models\FinanceTransaction;
use Illuminate\Support\Facades\DB;
use Exception;

class FinanceService
{
    /**
     * Setujui pembayaran penjualan (SalesPayment).
     */
    public function approveSalesPayment($payment, $financeAccountId, $approvedBy)
    {
        $result = DB::transaction(function () use ($payment, $financeAccountId, $approvedBy) {
            $payment->update([
                'status' => 'verified',
                'verified_by' => $approvedBy,
                'verified_at' => now(),
            ]);

            // Cari kategori default untuk penjualan
            $category = \Modules\Finance\Models\FinanceCategory::where('name', 'Pendapatan Penjualan')->first();

            $transaction = $this->recordTransaction(
                accountId: $financeAccountId,
                type: 'income',
                amount: $payment->amount,
                date: $payment->payment_date,
                description: 'Penerimaan Penjualan SO: ' . $payment->salesOrder->so_number,
                reference: $payment,
                categoryId: $category ? $category->id : null,
                createdBy: $approvedBy
            );

            // Perbarui payment_status pada SalesOrder
            $order = $payment->salesOrder;
            $totalVerified = $order->payments()->where('status', 'verified')->sum('amount');
            if ($totalVerified >= $order->total_amount) {
                $order->update(['payment_status' => 'paid']);
            } elseif ($totalVerified > 0) {
                $order->update(['payment_status' => 'partial']);
            }

            return $transaction;
        });

        // Event driven: Update Kanban board secara realtime di sisi Sales
        \App\Events\KanbanUpdated::safeDispatch('sales_order');

        if ($payment->creator) {
            $validator = \App\Models\User::find($approvedBy);
            $payment->creator->notify(new \App\Notifications\PaymentValidatedNotification($payment->salesOrder->so_number, $payment->amount, $validator, 'sales'));
        }

        return $result;
    }

    /**
     * Setujui pembayaran pembelian (PurchasePayment).
     */
    public function approvePurchasePayment($payment, $financeAccountId, $approvedBy)
    {
        $result = DB::transaction(function () use ($payment, $financeAccountId, $approvedBy) {
            $payment->update([
                'status' => 'verified',
                'verified_by' => $approvedBy,
                'verified_at' => now(),
            ]);

            // Cari kategori default untuk pembelian
            $category = \Modules\Finance\Models\FinanceCategory::where('name', 'Bahan Baku & Material')->first();

            $transaction = $this->recordTransaction(
                accountId: $financeAccountId,
                type: 'expense',
                amount: $payment->amount,
                date: $payment->payment_date,
                description: 'Pembayaran Pembelian/SPK: ' . ($payment->purchaseOrder ? $payment->purchaseOrder->po_number : '-'),
                reference: $payment,
                categoryId: $category ? $category->id : null,
                createdBy: $approvedBy
            );
            
            // Perbarui payment_status pada PurchaseOrder
            $order = $payment->purchaseOrder;
            if ($order) {
                $totalVerified = $order->payments()->where('status', 'verified')->sum('amount');
                if ($totalVerified >= $order->total_amount) {
                    $order->update(['payment_status' => 'paid']);
                } elseif ($totalVerified > 0) {
                    $order->update(['payment_status' => 'partial']);
                }
            }
            
            return $transaction;
        });

        // Event driven: Update Kanban board secara realtime
        \App\Events\KanbanUpdated::safeDispatch('purchase_order');

        if ($payment->creator) {
            $validator = \App\Models\User::find($approvedBy);
            $payment->creator->notify(new \App\Notifications\PaymentValidatedNotification($payment->purchaseOrder->po_number, $payment->amount, $validator, 'purchase'));
        }

        return $result;
    }
    
    /**
     * Tolak pembayaran pembelian atau penjualan.
     */
    public function rejectPayment($payment, $reason, $rejectedBy)
    {
        $payment->update([
            'status' => 'rejected',
            'verified_by' => $rejectedBy,
            'verified_at' => now(),
            'rejection_reason' => $reason,
        ]);
        
        // Event driven fallback update
        if ($payment instanceof \Modules\Sales\Models\SalesPayment) {
            \App\Events\KanbanUpdated::safeDispatch('sales_order');
            if ($payment->creator) {
                $rejector = \App\Models\User::find($rejectedBy);
                $payment->creator->notify(new \App\Notifications\PaymentRejectedNotification($payment->salesOrder->so_number, $payment->amount, $rejector, $reason, 'sales'));
            }
        } elseif ($payment instanceof \Modules\Purchase\Models\PurchasePayment) {
            \App\Events\KanbanUpdated::safeDispatch('purchase_order');
            if ($payment->creator) {
                $rejector = \App\Models\User::find($rejectedBy);
                $payment->creator->notify(new \App\Notifications\PaymentRejectedNotification($payment->purchaseOrder->po_number, $payment->amount, $rejector, $reason, 'purchase'));
            }
        }
        
        return $payment;
    }
    
    /**
     * Catat transaksi mutasi kas/bank yang sah.
     */
    public function recordTransaction($accountId, $type, $amount, $date, $description, $reference = null, $categoryId = null, $createdBy = null)
    {
        $account = FinanceAccount::findOrFail($accountId);
        
        if ($amount <= 0) {
            throw new Exception("Nominal transaksi harus lebih besar dari nol.");
        }

        $transaction = FinanceTransaction::create([
            'finance_account_id' => $accountId,
            'finance_category_id' => $categoryId,
            'type' => $type,
            'amount' => $amount,
            'transaction_date' => $date,
            'description' => $description,
            'reference_type' => $reference ? get_class($reference) : null,
            'reference_id' => $reference ? $reference->id : null,
            'created_by' => $createdBy ?? auth()->id(),
        ]);

        if ($type === 'income') {
            $account->increment('current_balance', $amount);
        } elseif ($type === 'expense') {
            $account->decrement('current_balance', $amount);
        }

        // Push Notification via Beams ke PIC / Pemegang Rekening Kas
        if ($account->user_id) {
            try {
                $beams = new \App\Services\BeamsService();
                $formattedAmount = 'Rp ' . number_format($amount, 0, ',', '.');
                $typeTitle = $type === 'income' ? '💰 Pembayaran/Pemasukan Masuk' : '💸 Pengeluaran Kas';
                $proofImage = isset($reference->proof_path) ? $reference->proof_path : null;
                
                $beams->sendToUser(
                    $account->user_id,
                    "{$typeTitle} ({$account->name})",
                    "{$formattedAmount} - {$description}",
                    ['account_id' => $accountId, 'transaction_id' => $transaction->id],
                    '/finance/transactions',
                    $proofImage
                );
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::warning('[Beams] Gagal kirim notif mutasi kas: ' . $e->getMessage());
            }
        }

        return $transaction;
    }

    /**
     * Mengajukan transfer internal antar akun (Mutasi) dengan Handshake.
     */
    public function createInternalTransfer($fromAccountId, $toAccountId, $amount, $date, $notes = null, $proofPath = null, $createdBy = null)
    {
        if ($amount <= 0) {
            throw new Exception("Nominal transfer harus lebih besar dari nol.");
        }

        if ($fromAccountId == $toAccountId) {
            throw new Exception("Akun asal dan tujuan tidak boleh sama.");
        }

        $transfer = \Modules\Finance\Models\FinanceTransfer::create([
            'transfer_number' => \Modules\Finance\Models\FinanceTransfer::generateTransferNumber(),
            'from_account_id' => $fromAccountId,
            'to_account_id' => $toAccountId,
            'amount' => $amount,
            'transfer_date' => $date,
            'notes' => $notes,
            'proof_path' => $proofPath,
            'status' => 'pending',
            'created_by' => $createdBy ?? auth()->id(),
        ]);

        return $transfer;
    }

    /**
     * Konfirmasi penerimaan transfer internal.
     */
    public function confirmInternalTransfer($transfer, $confirmedBy)
    {
        if ($transfer->status !== 'pending') {
            throw new Exception("Transfer ini sudah diproses atau dibatalkan.");
        }

        return DB::transaction(function () use ($transfer, $confirmedBy) {
            $transfer->update([
                'status' => 'completed',
                'confirmed_by' => $confirmedBy,
                'confirmed_at' => now(),
            ]);

            // Catat pengeluaran dari akun asal
            $this->recordTransaction(
                accountId: $transfer->from_account_id,
                type: 'expense',
                amount: $transfer->amount,
                date: $transfer->transfer_date,
                description: 'Mutasi Keluar ke ' . ($transfer->toAccount->name ?? 'Akun Tujuan') . ' (' . $transfer->transfer_number . ')',
                reference: $transfer,
                createdBy: $confirmedBy
            );

            // Catat pemasukan ke akun tujuan
            $this->recordTransaction(
                accountId: $transfer->to_account_id,
                type: 'income',
                amount: $transfer->amount,
                date: $transfer->transfer_date,
                description: 'Mutasi Masuk dari ' . ($transfer->fromAccount->name ?? 'Akun Asal') . ' (' . $transfer->transfer_number . ')',
                reference: $transfer,
                createdBy: $confirmedBy
            );

            return $transfer;
        });
    }

    /**
     * Tolak penerimaan transfer internal.
     */
    public function rejectInternalTransfer($transfer, $reason, $rejectedBy)
    {
        if ($transfer->status !== 'pending') {
            throw new Exception("Transfer ini sudah diproses atau dibatalkan.");
        }

        $transfer->update([
            'status' => 'rejected',
            'confirmed_by' => $rejectedBy,
            'confirmed_at' => now(),
            'rejection_reason' => $reason,
        ]);

        return $transfer;
    }

    /**
     * Buat catatan piutang non-penjualan (kasbon, pinjaman pihak ketiga, klaim vendor, lainnya).
     */
    public function createOtherReceivable(array $data, ?int $createdBy = null): FinanceReceivable
    {
        $amount = (float) ($data['amount'] ?? 0);
        if ($amount <= 0) {
            throw new Exception('Nominal piutang harus lebih besar dari nol.');
        }

        $disburse = (bool) ($data['disburse_from_account'] ?? true);
        $accountId = $data['finance_account_id'] ?? null;

        if ($disburse && ! $accountId) {
            throw new Exception('Pilih rekening kas/bank sumber pencairan.');
        }

        return DB::transaction(function () use ($data, $amount, $disburse, $accountId, $createdBy) {
            if ($disburse) {
                $account = FinanceAccount::lockForUpdate()->findOrFail($accountId);
                if ((float) $account->current_balance < $amount) {
                    throw new Exception("Saldo rekening {$account->name} tidak mencukupi untuk mencairkan piutang.");
                }
            }

            $receivable = FinanceReceivable::create([
                'receivable_number' => $data['receivable_number'] ?? FinanceReceivable::generateReceivableNumber(),
                'type' => $data['type'] ?? 'other',
                'debtor_name' => $data['debtor_name'],
                'debtor_contact' => $data['debtor_contact'] ?? null,
                'user_id' => $data['user_id'] ?? null,
                'finance_account_id' => $disburse ? $accountId : null,
                'finance_category_id' => $data['finance_category_id'] ?? null,
                'amount' => $amount,
                'paid_amount' => 0,
                'receivable_date' => $data['receivable_date'],
                'due_date' => $data['due_date'] ?? null,
                'status' => 'unpaid',
                'disburse_from_account' => $disburse,
                'description' => $data['description'] ?? null,
                'proof_path' => $data['proof_path'] ?? null,
                'created_by' => $createdBy ?? auth()->id(),
            ]);

            if ($disburse) {
                $tx = $this->recordTransaction(
                    accountId: $accountId,
                    type: 'expense',
                    amount: $amount,
                    date: $data['receivable_date'],
                    description: 'Pencairan Piutang ' . $receivable->receivable_number . ' - ' . $receivable->debtor_name . ($receivable->description ? ' (' . $receivable->description . ')' : ''),
                    reference: $receivable,
                    categoryId: $receivable->finance_category_id,
                    createdBy: $createdBy ?? auth()->id()
                );

                $tx->update([
                    'contact_name' => $receivable->debtor_name,
                    'proof_path' => $receivable->proof_path,
                ]);
            }

            return $receivable;
        });
    }

    /**
     * Catat cicilan atau pelunasan piutang non-penjualan.
     */
    public function recordOtherReceivablePayment(FinanceReceivable $receivable, array $data, ?int $createdBy = null): FinanceReceivablePayment
    {
        if (! in_array($receivable->status, ['unpaid', 'partial'], true)) {
            throw new Exception('Piutang ini sudah berstatus ' . $receivable->status_label . ' dan tidak dapat menerima pembayaran.');
        }

        $amount = (float) ($data['amount'] ?? 0);
        if ($amount <= 0) {
            throw new Exception('Nominal pembayaran harus lebih besar dari nol.');
        }

        return DB::transaction(function () use ($receivable, $data, $amount, $createdBy) {
            $locked = FinanceReceivable::lockForUpdate()->findOrFail($receivable->id);
            $remaining = max(0, (float) $locked->amount - (float) $locked->paid_amount);

            if ($amount > $remaining) {
                throw new Exception('Nominal melebihi sisa tagihan (Rp ' . number_format($remaining, 0, ',', '.') . ').');
            }

            $payment = FinanceReceivablePayment::create([
                'finance_receivable_id' => $locked->id,
                'finance_account_id' => $data['finance_account_id'],
                'finance_category_id' => $data['finance_category_id'] ?? null,
                'amount' => $amount,
                'payment_date' => $data['payment_date'],
                'notes' => $data['notes'] ?? null,
                'proof_path' => $data['proof_path'] ?? null,
                'created_by' => $createdBy ?? auth()->id(),
            ]);

            $tx = $this->recordTransaction(
                accountId: $data['finance_account_id'],
                type: 'income',
                amount: $amount,
                date: $data['payment_date'],
                description: 'Pelunasan Piutang ' . $locked->receivable_number . ' - ' . $locked->debtor_name . (! empty($data['notes']) ? ' (' . $data['notes'] . ')' : ''),
                reference: $payment,
                categoryId: $data['finance_category_id'] ?? null,
                createdBy: $createdBy ?? auth()->id()
            );

            $tx->update([
                'contact_name' => $locked->debtor_name,
                'proof_path' => $payment->proof_path,
            ]);

            $newPaid = (float) $locked->paid_amount + $amount;
            $newStatus = $newPaid >= (float) $locked->amount ? 'paid' : 'partial';

            $locked->update([
                'paid_amount' => $newPaid,
                'status' => $newStatus,
            ]);

            return $payment;
        });
    }

    /**
     * Tandai piutang sebagai hapus buku (written_off) atau batal (void).
     */
    public function closeOtherReceivable(FinanceReceivable $receivable, string $targetStatus, ?string $reason = null): FinanceReceivable
    {
        if (! in_array($targetStatus, ['written_off', 'void'], true)) {
            throw new Exception('Status penutupan piutang tidak valid.');
        }

        if (! in_array($receivable->status, ['unpaid', 'partial'], true)) {
            throw new Exception('Piutang yang sudah selesai/ditutup tidak dapat diubah lagi.');
        }

        if ($targetStatus === 'void' && (float) $receivable->paid_amount > 0) {
            throw new Exception('Piutang yang sudah memiliki cicilan masuk hanya dapat dihapusbukukan (Write-off), bukan dibatalkan.');
        }

        $notePrefix = $targetStatus === 'written_off' ? '[HAPUS BUKU]' : '[DIBATALKAN]';
        $updatedDescription = trim(($receivable->description ? $receivable->description . "\n" : '') . $notePrefix . ($reason ? ' ' . $reason : ''));

        $receivable->update([
            'status' => $targetStatus,
            'description' => $updatedDescription,
        ]);

        return $receivable;
    }
}
