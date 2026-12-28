<?php

use App\Models\Setting;
use App\Services\BusinessModeService;
use Illuminate\Support\Facades\Cache;

if (! function_exists('business_mode')) {
    /**
     * Dapatkan mode operasional aplikasi saat ini ('solo', 'gradual', atau 'team')
     */
    function business_mode(): string
    {
        return app(BusinessModeService::class)->getMode();
    }
}

if (! function_exists('is_solo_mode')) {
    /**
     * Apakah aplikasi sedang berjalan dalam Mode Solo (1 Orang / Perintis)?
     */
    function is_solo_mode(): bool
    {
        return app(BusinessModeService::class)->isSoloMode();
    }
}

if (! function_exists('is_gradual_mode')) {
    /**
     * Apakah aplikasi sedang berjalan dalam Mode Tim Bertahap (+1 Karyawan)?
     */
    function is_gradual_mode(): bool
    {
        return app(BusinessModeService::class)->isGradualMode();
    }
}

if (! function_exists('is_team_mode')) {
    /**
     * Apakah aplikasi sedang berjalan dalam Mode Tim Penuh (Multi-Divisi)?
     */
    function is_team_mode(): bool
    {
        return app(BusinessModeService::class)->isTeamMode();
    }
}

if (! function_exists('is_area_delegated')) {
    /**
     * Apakah suatu area/divisi ('sales', 'warehouse', 'production', 'purchase', 'finance')
     * sudah didelegasikan ke karyawan terpisah?
     */
    function is_area_delegated(string $area): bool
    {
        return app(BusinessModeService::class)->isAreaDelegated($area);
    }
}

if (! function_exists('is_production_enabled')) {
    /**
     * Apakah modul produksi aktif untuk profil usaha saat ini?
     */
    function is_production_enabled(): bool
    {
        return app(BusinessModeService::class)->isProductionEnabled();
    }
}

if (! function_exists('get_workflow_setting')) {
    /**
     * Dapatkan nilai pengaturan workflow secara aman dengan cache
     */
    function get_workflow_setting(string $key, bool $default = true): bool
    {
        // Cache selama 24 jam untuk performa, cache dibersihkan saat setting di-update
        return Cache::remember("workflow_setting_{$key}", 86400, function () use ($key, $default) {
            try {
                $setting = Setting::where('key', $key)->first();
                if ($setting) {
                    return filter_var($setting->value, FILTER_VALIDATE_BOOLEAN);
                }

                return $default;
            } catch (Exception $e) {
                return $default; // Fallback aman jika belum ada tabel/migrasi
            }
        });
    }
}

// ------------------------------------------------------------------
// FINANCE
// ------------------------------------------------------------------
if (! function_exists('requires_finance_approval')) {
    /**
     * Apakah pembayaran dari Sales/Purchase butuh validasi manual oleh Finance?
     * Jika false atau area finance belum didelegasikan, pembayaran langsung auto-verified masuk ledger.
     */
    function requires_finance_approval(): bool
    {
        if (! is_area_delegated('finance')) {
            return false;
        }

        return get_workflow_setting('require_finance_approval', false);
    }
}

if (! function_exists('can_auto_verify_sales_payment')) {
    /**
     * Apakah input pembayaran penjualan boleh langsung berstatus verified?
     * - Jika validasi Finance diaktifkan (requires_finance_approval), selalu menunggu validasi (pending).
     * - Di Mode Solo, pemilik adalah satu-satunya operator sehingga langsung auto-verified.
     * - Di Mode Bertahap (+1) / Tim, hanya auto-verified jika penginput berwenang memvalidasi keuangan
     *   (Super Admin, Manager, atau pemegang izin sales.payment.validate); input dari staf/sales
     *   tetap berstatus pending agar divalidasi Owner atau Finance.
     */
    function can_auto_verify_sales_payment(?\App\Models\User $user = null): bool
    {
        if (requires_finance_approval()) {
            return false;
        }

        if (is_solo_mode()) {
            return true;
        }

        $actor = $user ?? auth()->user();
        if (! $actor) {
            return false;
        }

        return $actor->hasAnyRole(['Super Admin', 'Manager']) || $actor->can('sales.payment.validate');
    }
}

// ------------------------------------------------------------------
// PURCHASE
// ------------------------------------------------------------------
if (! function_exists('requires_purchase_approval')) {
    /**
     * Apakah pembuatan PO baru butuh persetujuan manajer?
     * Jika false atau area purchase belum didelegasikan, PO langsung berstatus Approved.
     */
    function requires_purchase_approval(): bool
    {
        if (! is_area_delegated('purchase')) {
            return false;
        }

        return get_workflow_setting('require_purchase_approval', false);
    }
}

// ------------------------------------------------------------------
// SALES
// ------------------------------------------------------------------
if (! function_exists('requires_sales_approval')) {
    /**
     * Apakah pembuatan Sales Order (SO) baru butuh persetujuan manajer?
     * Jika false atau area sales belum didelegasikan, SO langsung berstatus Processing.
     */
    function requires_sales_approval(): bool
    {
        if (! is_area_delegated('sales')) {
            return false;
        }

        return get_workflow_setting('require_sales_approval', false);
    }
}

// ------------------------------------------------------------------
// INVENTORY (GUDANG)
// ------------------------------------------------------------------
if (! function_exists('requires_inventory_approval')) {
    /**
     * (Alias Inbound) Apakah penerimaan barang butuh verifikasi fisik oleh tim Gudang?
     * Jika false atau area warehouse belum didelegasikan, barang masuk langsung auto-verified ke master stok.
     */
    function requires_inventory_approval(): bool
    {
        if (! is_area_delegated('warehouse')) {
            return false;
        }

        return get_workflow_setting('require_inventory_approval', false);
    }
}

if (! function_exists('requires_outbound_approval')) {
    /**
     * Apakah pengeluaran barang (Packing/Shipping) butuh persetujuan Kepala Gudang?
     * Jika false atau area warehouse belum didelegasikan, stok langsung otomatis dipotong saat scan/serah.
     */
    function requires_outbound_approval(): bool
    {
        if (! is_area_delegated('warehouse')) {
            return false;
        }

        return get_workflow_setting('require_outbound_approval', false);
    }
}

// ------------------------------------------------------------------
// PRODUCTION & QC
// ------------------------------------------------------------------
if (! function_exists('requires_production_approval')) {
    /**
     * Apakah SPK Produksi butuh disetujui Manajer Produksi sebelum dimulai?
     * Jika false atau area produksi belum didelegasikan, SPK langsung siap diproses.
     */
    function requires_production_approval(): bool
    {
        if (! is_area_delegated('production')) {
            return false;
        }

        return get_workflow_setting('require_production_approval', false);
    }
}

if (! function_exists('requires_qc_approval')) {
    /**
     * Apakah barang jadi hasil produksi butuh dicek QC di menu terpisah?
     * Jika false atau area produksi/gudang belum didelegasikan, barang hasil produksi otomatis masuk ke stok Gudang.
     */
    function requires_qc_approval(): bool
    {
        if (! is_area_delegated('production') && ! is_area_delegated('warehouse')) {
            return false;
        }

        return get_workflow_setting('require_qc_approval', false);
    }
}
