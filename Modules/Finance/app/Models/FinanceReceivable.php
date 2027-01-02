<?php

namespace Modules\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FinanceReceivable extends Model
{
    use HasFactory;

    public const TYPES = [
        'employee_loan' => 'Kasbon / Pinjaman Karyawan',
        'third_party' => 'Pinjaman Pihak Ketiga / Mitra',
        'vendor_claim' => 'Klaim / Piutang Vendor',
        'other' => 'Piutang Lain-lain',
    ];

    public const STATUSES = [
        'unpaid' => 'Belum Dibayar',
        'partial' => 'Dibayar Sebagian',
        'paid' => 'Lunas',
        'written_off' => 'Hapus Buku',
        'void' => 'Dibatalkan',
    ];

    protected $guarded = ['id'];

    protected $casts = [
        'amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'receivable_date' => 'date',
        'due_date' => 'date',
        'disburse_from_account' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function account()
    {
        return $this->belongsTo(FinanceAccount::class, 'finance_account_id');
    }

    public function category()
    {
        return $this->belongsTo(FinanceCategory::class, 'finance_category_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function payments()
    {
        return $this->hasMany(FinanceReceivablePayment::class, 'finance_receivable_id');
    }

    public function getRemainingAmountAttribute(): float
    {
        return max(0, (float) $this->amount - (float) $this->paid_amount);
    }

    public function getProgressPercentAttribute(): int
    {
        $amount = (float) $this->amount;
        if ($amount <= 0) {
            return 0;
        }

        return min(100, (int) round(((float) $this->paid_amount / $amount) * 100));
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? self::TYPES['other'];
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function getIsOverdueAttribute(): bool
    {
        if (! $this->due_date || ! in_array($this->status, ['unpaid', 'partial'], true)) {
            return false;
        }

        return $this->due_date->copy()->startOfDay()->lt(now()->startOfDay());
    }

    public static function generateReceivableNumber(): string
    {
        $prefix = 'PIU-' . now()->format('Ym') . '-';
        $last = self::where('receivable_number', 'like', $prefix . '%')
            ->orderBy('receivable_number', 'desc')
            ->first();

        $nextSeq = $last ? ((int) substr($last->receivable_number, -4)) + 1 : 1;

        return $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
    }
}
