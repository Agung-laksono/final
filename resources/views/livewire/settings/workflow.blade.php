<?php

use function Livewire\Volt\{state, mount};
use App\Models\Setting;
use App\Services\BusinessModeService;
use Illuminate\Support\Facades\Cache;

state([
    // Business Operational Mode
    'businessMode' => 'solo', // 'solo', 'gradual', 'team'
    'soloEnableProduction' => true,

    // Gradual Delegation Flags (+1 Karyawan per area)
    'delegatedSales' => false,
    'delegatedWarehouse' => false,
    'delegatedProduction' => false,
    'delegatedPurchase' => false,
    'delegatedFinance' => false,

    // Workflow Settings
    'requireSalesApproval' => false,
    'requireFinanceApproval' => false,
    'requirePurchaseApproval' => false,
    'requireInventoryApproval' => false,
    'requireOutboundApproval' => false,
    'requireProductionApproval' => false,
    'requireQcApproval' => false,
    'gudangHandlesShipping' => false,
]);

mount(function () {
    $modeService = app(BusinessModeService::class);
    $this->businessMode = $modeService->getMode();

    $prodSetting = Setting::where('key', 'solo_enable_production')->value('value');
    $this->soloEnableProduction = $prodSetting === null ? true : filter_var($prodSetting, FILTER_VALIDATE_BOOLEAN);

    $this->delegatedSales = filter_var(Setting::where('key', 'delegated_sales')->value('value'), FILTER_VALIDATE_BOOLEAN);
    $this->delegatedWarehouse = filter_var(Setting::where('key', 'delegated_warehouse')->value('value'), FILTER_VALIDATE_BOOLEAN);
    $this->delegatedProduction = filter_var(Setting::where('key', 'delegated_production')->value('value'), FILTER_VALIDATE_BOOLEAN);
    $this->delegatedPurchase = filter_var(Setting::where('key', 'delegated_purchase')->value('value'), FILTER_VALIDATE_BOOLEAN);
    $this->delegatedFinance = filter_var(Setting::where('key', 'delegated_finance')->value('value'), FILTER_VALIDATE_BOOLEAN);

    // Workflow Settings Mount
    $this->requireSalesApproval = filter_var(Setting::where('key', 'require_sales_approval')->value('value'), FILTER_VALIDATE_BOOLEAN);
    $this->requireFinanceApproval = filter_var(Setting::where('key', 'require_finance_approval')->value('value'), FILTER_VALIDATE_BOOLEAN);
    $this->requirePurchaseApproval = filter_var(Setting::where('key', 'require_purchase_approval')->value('value'), FILTER_VALIDATE_BOOLEAN);
    $this->requireInventoryApproval = filter_var(Setting::where('key', 'require_inventory_approval')->value('value'), FILTER_VALIDATE_BOOLEAN);
    $this->requireOutboundApproval = filter_var(Setting::where('key', 'require_outbound_approval')->value('value'), FILTER_VALIDATE_BOOLEAN);
    $this->requireProductionApproval = filter_var(Setting::where('key', 'require_production_approval')->value('value'), FILTER_VALIDATE_BOOLEAN);
    $this->requireQcApproval = filter_var(Setting::where('key', 'require_qc_approval')->value('value'), FILTER_VALIDATE_BOOLEAN);
    $this->gudangHandlesShipping = filter_var(Setting::where('key', 'gudang_handles_shipping')->value('value'), FILTER_VALIDATE_BOOLEAN);
});

$save = function () {
    $modeService = app(BusinessModeService::class);
    $modeService->setMode($this->businessMode);

    Setting::updateOrCreate(
        ['key' => 'solo_enable_production'],
        ['value' => $this->soloEnableProduction ? '1' : '0']
    );

    $modeService->setAreaDelegated('sales', (bool) $this->delegatedSales);
    $modeService->setAreaDelegated('warehouse', (bool) $this->delegatedWarehouse);
    $modeService->setAreaDelegated('production', (bool) $this->delegatedProduction);
    $modeService->setAreaDelegated('purchase', (bool) $this->delegatedPurchase);
    $modeService->setAreaDelegated('finance', (bool) $this->delegatedFinance);

    if ($this->businessMode === 'solo') {
        $modeService->ensureSoloDefaults(auth()->id());
    }

    // Bool Settings
    $boolSettings = [
        'require_sales_approval' => $this->requireSalesApproval,
        'require_finance_approval' => $this->requireFinanceApproval,
        'require_purchase_approval' => $this->requirePurchaseApproval,
        'require_inventory_approval' => $this->requireInventoryApproval,
        'require_outbound_approval' => $this->requireOutboundApproval,
        'require_production_approval' => $this->requireProductionApproval,
        'require_qc_approval' => $this->requireQcApproval,
        'gudang_handles_shipping' => $this->gudangHandlesShipping,
    ];

    foreach ($boolSettings as $key => $boolVal) {
        $val = $boolVal ? '1' : '0';
        Setting::updateOrCreate(['key' => $key], ['value' => $val]);
        Cache::put("setting_{$key}", $val, now()->addHour());

        Cache::forget("workflow_setting_{$key}");
        if ($key === 'gudang_handles_shipping') {
            Cache::forget('setting_gudang_handles_shipping');
            \App\Events\SettingUpdated::safeDispatch('gudang_handles_shipping', $val);
        }
    }

    $modeService->clearCache();
    \Flux::toast('Pengaturan Mode Usaha & Workflow berhasil disimpan!');
};

?>

<x-pages::settings.layout :heading="__('Mode Usaha & Workflow')" :subheading="__('Sesuaikan alur aplikasi dengan skala tim Anda saat ini: 1 orang, tumbuh bertahap (+1), atau multi-divisi penuh.')">

    <form wire:submit="save" class="space-y-8">

        {{-- Mode Selector --}}
        <div class="space-y-4">
            <flux:heading size="lg">Mode Operasional Usaha</flux:heading>
            <flux:subheading>Pilih mode kerja yang paling sesuai. Seluruh data pesanan, produksi, stok, dan keuangan tetap tercatat utuh di semua mode.</flux:subheading>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <label class="cursor-pointer rounded-xl border p-4 transition-all {{ $businessMode === 'solo' ? 'border-indigo-500 bg-indigo-50/70 dark:bg-indigo-950/30 ring-1 ring-indigo-500' : 'border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 hover:border-zinc-300' }}">
                    <div class="flex items-start gap-3">
                        <input type="radio" wire:model.live="businessMode" value="solo" class="mt-1 text-indigo-600 focus:ring-indigo-500" />
                        <div>
                            <div class="font-bold text-sm text-zinc-900 dark:text-zinc-100">Mode Solo (1 Orang)</div>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-1">Semua proses pemesanan, produksi/maklon, belanja, dan kas dikendalikan dari Kokpit Utama tanpa serah-terima antar-layar.</p>
                        </div>
                    </div>
                </label>

                <label class="cursor-pointer rounded-xl border p-4 transition-all {{ $businessMode === 'gradual' ? 'border-indigo-500 bg-indigo-50/70 dark:bg-indigo-950/30 ring-1 ring-indigo-500' : 'border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 hover:border-zinc-300' }}">
                    <div class="flex items-start gap-3">
                        <input type="radio" wire:model.live="businessMode" value="gradual" class="mt-1 text-indigo-600 focus:ring-indigo-500" />
                        <div>
                            <div class="font-bold text-sm text-zinc-900 dark:text-zinc-100">Mode Bertahap (+1 Karyawan)</div>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-1">Hanya area yang sudah ada karyawannya yang memakai alur antrean & handoff penuh. Area lain tetap ringkas untuk Anda.</p>
                        </div>
                    </div>
                </label>

                <label class="cursor-pointer rounded-xl border p-4 transition-all {{ $businessMode === 'team' ? 'border-indigo-500 bg-indigo-50/70 dark:bg-indigo-950/30 ring-1 ring-indigo-500' : 'border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 hover:border-zinc-300' }}">
                    <div class="flex items-start gap-3">
                        <input type="radio" wire:model.live="businessMode" value="team" class="mt-1 text-indigo-600 focus:ring-indigo-500" />
                        <div>
                            <div class="font-bold text-sm text-zinc-900 dark:text-zinc-100">Mode Tim Penuh</div>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-1">Seluruh divisi (Sales, Gudang, Produksi, Purchasing, Finance) beroperasi penuh dengan kontrol persetujuan terpisah.</p>
                        </div>
                    </div>
                </label>
            </div>

            @if($businessMode === 'solo')
                <div class="rounded-xl border border-indigo-200 dark:border-indigo-800/50 bg-indigo-50/50 dark:bg-indigo-950/20 p-4 space-y-3">
                    <div class="flex items-start gap-2.5 text-xs text-indigo-900 dark:text-indigo-200">
                        <flux:icon.sparkles class="w-4 h-4 text-indigo-600 shrink-0 mt-0.5" />
                        <div>
                            <strong>Mode Solo aktif:</strong> Persetujuan antar-divisi otomatis dilewati, menu serah-terima internal disembunyikan, dan seluruh progres bisa dipantau serta dieksekusi langsung dari Kokpit Usaha & Detail Pesanan.
                        </div>
                    </div>
                    <flux:switch wire:model="soloEnableProduction"
                        label="Aktifkan Modul Produksi & Pengrajin (SPK / Maklon)"
                        description="Matikan jika usaha Anda murni jual-beli barang jadi tanpa proses perakitan, finishing, atau maklon." />
                </div>
            @endif

            @if($businessMode === 'gradual')
                <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800/50 p-4 space-y-4">
                    <div>
                        <flux:heading size="base">Area yang Sudah Didelegasikan ke Karyawan</flux:heading>
                        <flux:subheading>Centang hanya bagian yang sudah memiliki karyawan terpisah. Bagian yang belum dicentang tetap berjalan ringkas di Mode Solo.</flux:subheading>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <flux:switch wire:model.live="delegatedProduction"
                            label="Produksi & Pengrajin"
                            description="Aktifkan alur Produksi penuh (SPK, antrean bahan, serah-terima fase & QC)." />
                        <flux:switch wire:model.live="delegatedWarehouse"
                            label="Gudang & Pengiriman"
                            description="Aktifkan menu antrean Packing, Pengiriman, Penerimaan Fisik & Alokasi Gudang." />
                        <flux:switch wire:model.live="delegatedSales"
                            label="Penjualan / Admin Sales"
                            description="Aktifkan pemisahan tugas Sales & persetujuan Sales Order." />
                        <flux:switch wire:model.live="delegatedPurchase"
                            label="Pembelian (Purchasing)"
                            description="Aktifkan alur persetujuan & antrean Purchasing terpisah." />
                        <flux:switch wire:model.live="delegatedFinance"
                            label="Keuangan (Finance)"
                            description="Aktifkan Kotak Masuk Validasi Pembayaran oleh staf Finance." />
                    </div>
                </div>
            @endif
        </div>

        @if($businessMode === 'team' || ($businessMode === 'gradual' && ($delegatedWarehouse || $delegatedSales || $delegatedPurchase || $delegatedProduction || $delegatedFinance)))
            <flux:separator />

            <div class="space-y-6">
                <div>
                    <flux:heading size="lg">Pengaturan Detail Area Terdelegasi</flux:heading>
                    <flux:subheading>Atur kapan sebuah transaksi membutuhkan verifikasi/tindakan antar-staf pada area yang sudah didelegasikan.</flux:subheading>
                </div>

                @if($businessMode === 'team' || $delegatedWarehouse)
                <div class="space-y-4">
                    <flux:heading size="base">Operasi Gudang & Logistik Pengiriman</flux:heading>
                    <div class="flex flex-col gap-4 border border-zinc-200 dark:border-zinc-700 rounded-xl p-4 bg-zinc-50 dark:bg-zinc-800/50">
                        <flux:switch wire:model="gudangHandlesShipping"
                                     label="Tim Gudang Mengelola Pengiriman & Input Resi Ekspedisi (Logistik)"
                                     description="Jika aktif, tim Gudang bertugas menginput nama kurir/ekspedisi dan nomor resi pengiriman pada menu Surat Jalan / Sales Delivery. Jika nonaktif, proses ini dilakukan oleh Sales." />

                        <flux:switch wire:model="requireOutboundApproval" label="Kepala Gudang: Verifikasi Pengeluaran Barang (Outbound)" description="Jika aktif, stok fisik tidak terpotong saat staff packing melakukan scan, melainkan membutuhkan persetujuan dari Kepala Gudang." />

                        <flux:switch wire:model="requireInventoryApproval" label="Gudang Inbox: Verifikasi Penerimaan Barang Supplier (Inbound)" description="Jika aktif, barang yang datang dari supplier tidak otomatis menambah stok sistem sebelum orang gudang memverifikasinya." />
                    </div>
                </div>
                @endif

                @if($businessMode === 'team' || $delegatedSales || $delegatedFinance)
                <div class="space-y-4">
                    <flux:heading size="base">Alur Penjualan & Validasi Keuangan</flux:heading>
                    <div class="flex flex-col gap-4 border border-zinc-200 dark:border-zinc-700 rounded-xl p-4 bg-zinc-50 dark:bg-zinc-800/50">
                        @if($businessMode === 'team' || $delegatedSales)
                        <flux:switch wire:model="requireSalesApproval" label="Sales Manager: Butuh Persetujuan Sales Order" description="Jika aktif, SO baru (Draft) harus disetujui Manajer sebelum lanjut ke pembayaran/packing." />
                        @endif

                        @if($businessMode === 'team' || $delegatedFinance)
                        <flux:switch wire:model="requireFinanceApproval" label="Finance: Butuh Validasi Pembayaran" description="Jika aktif, staf Finance harus memverifikasi bukti mutasi bank secara manual sebelum statusnya menjadi Lunas." />
                        @endif
                    </div>
                </div>
                @endif

                @if($businessMode === 'team' || $delegatedPurchase)
                <div class="space-y-4">
                    <flux:heading size="base">Alur Pembelian (Procure-to-Pay)</flux:heading>
                    <div class="flex flex-col gap-4 border border-zinc-200 dark:border-zinc-700 rounded-xl p-4 bg-zinc-50 dark:bg-zinc-800/50">
                        <flux:switch wire:model="requirePurchaseApproval" label="Purchasing Manager: Butuh Persetujuan PO Baru" description="Jika aktif, Purchase Order (PO) butuh tanda tangan manajer sebelum dokumennya sah." />
                    </div>
                </div>
                @endif

                @if($businessMode === 'team' || $delegatedProduction)
                <div class="space-y-4">
                    <flux:heading size="base">Alur Produksi (Make-to-Order)</flux:heading>
                    <div class="flex flex-col gap-4 border border-zinc-200 dark:border-zinc-700 rounded-xl p-4 bg-zinc-50 dark:bg-zinc-800/50">
                        <flux:switch wire:model="requireProductionApproval" label="Kepala Produksi: Persetujuan Surat Perintah Kerja (SPK)" description="Jika aktif, mesin/operator tidak bisa memulai SPK sebelum kepala produksi menyetujuinya." />

                        <flux:switch wire:model="requireQcApproval" label="Quality Control: Verifikasi Barang Jadi" description="Jika aktif, barang jadi hasil produksi harus diinspeksi oleh QC sebelum diizinkan masuk ke gudang penyimpanan." />
                    </div>
                </div>
                @endif
            </div>
        @endif

        <div class="flex items-center gap-4 pt-4">
            <flux:button icon="check" variant="primary" type="submit"> Simpan Pengaturan Mode & Workflow </flux:button>
            <flux:text class="text-sm">Perubahan akan langsung diterapkan ke seluruh alur kerja.</flux:text>
        </div>
    </form>

</x-pages::settings.layout>
