<?php

namespace Modules\Finance\Models;

use App\Models\Brand;
use App\Models\User;
use App\Traits\SearchableAiKnowledge;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

// use Modules\Finance\Database\Factories\FinanceAccountFactory;

class FinanceAccount extends Model
{
    use HasFactory, SearchableAiKnowledge;

    /**
     * The attributes that are mass assignable.
     */
    protected $guarded = ['id'];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function transactions()
    {
        return $this->hasMany(FinanceTransaction::class);
    }

    /**
     * Scope rekening kas/bank yang dapat diakses oleh pengguna tertentu.
     */
    public function scopeAccessibleBy($query, ?User $user = null)
    {
        $user = $user ?? auth()->user();

        if (! $user) {
            return $query;
        }

        if ($user->hasAnyRole(['Super Admin', 'Manager', 'Kepala Finance', 'Staf Finance']) || $user->can('finance.accounts.view')) {
            return $query;
        }

        return $query->where(function ($q) use ($user) {
            $q->where('user_id', $user->id);

            if ($user->brand_id) {
                $brandAccountIds = Brand::with('financeAccounts')
                    ->find($user->brand_id)
                    ?->financeAccounts
                    ->pluck('id') ?? collect();

                if ($brandAccountIds->isNotEmpty()) {
                    $q->orWhereIn('id', $brandAccountIds);
                }
            }
        });
    }

    /**
     * Cek apakah pengguna berhak memproses transfer internal dari/ke rekening ini.
     */
    public function canBeManagedForTransferBy(?User $user = null): bool
    {
        $user = $user ?? auth()->user();

        if (! $user) {
            return false;
        }

        if ($user->hasAnyRole(['Super Admin', 'Manager', 'Kepala Finance'])) {
            return true;
        }

        return $this->user_id === null || $this->user_id === $user->id;
    }

    // protected static function newFactory(): FinanceAccountFactory
    // {
    //     // return FinanceAccountFactory::new();
    // }
}
