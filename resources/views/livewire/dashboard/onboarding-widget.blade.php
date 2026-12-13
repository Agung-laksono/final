<?php

use Livewire\Volt\Component;
use Illuminate\Support\Facades\DB;

new class extends Component {
    public $progress = 0;
    
    public $step1_done = false; // PWA & System
    public $step2_done = false; // Warehouses
    public $step3_done = false; // Brands
    public $step4_done = false; // Items (Katalog Barang)
    public $step5_done = false; // Customers & Vendors

    public function mount() {
        if (is_solo_mode()) {
            app(\App\Services\BusinessModeService::class)->ensureSoloDefaults(auth()->id());
        }
        $this->checkProgress();
    }

    public function checkProgress() {
        if (is_solo_mode()) {
            // Mode Solo: cukup 3 langkah cepat karena Gudang/Brand/Kas default sudah disiapkan otomatis
            $this->step1_done = \App\Models\Brand::query()->exists() && \App\Models\Setting::where('key', 'pwa_name')->exists();
            $this->step2_done = DB::table('items')->exists();
            $this->step3_done = DB::table('sales_orders')->exists() || DB::table('customers')->exists();
            $this->step4_done = true;
            $this->step5_done = true;

            $completed = 0;
            if ($this->step1_done) $completed++;
            if ($this->step2_done) $completed++;
            if ($this->step3_done) $completed++;

            $this->progress = ($completed / 3) * 100;
            return;
        }

        // Step 1: PWA & Profil
        $this->step1_done = \App\Models\Setting::where('key', 'pwa_name')->exists() || DB::table('users')->count() > 1;
        
        // Step 2: Warehouses
        $this->step2_done = DB::table('warehouses')->exists();

        // Step 3: Brands
        $this->step3_done = DB::table('brands')->exists();
        
        // Step 4: Items (Otomatis mewajibkan kategori/unit di formnya)
        $this->step4_done = DB::table('items')->exists();
        
        // Step 5: Relasi Bisnis
        $this->step5_done = DB::table('customers')->exists() && DB::table('vendors')->exists();

        // Calculate total progress
        $completed = 0;
        if ($this->step1_done) $completed++;
        if ($this->step2_done) $completed++;
        if ($this->step3_done) $completed++;
        if ($this->step4_done) $completed++;
        if ($this->step5_done) $completed++;

        $this->progress = ($completed / 5) * 100;
    }
};
?>

<div>
    @if($progress < 100)
    <div x-data="{ expanded: false }" class="rounded-xl border border-indigo-200 dark:border-indigo-800/50 bg-gradient-to-br from-indigo-50/90 to-white dark:from-zinc-800 dark:to-zinc-900 shadow-xs overflow-hidden">
        <div @click="expanded = !expanded" class="px-3.5 py-2.5 sm:px-4 sm:py-3 flex items-center justify-between gap-3 cursor-pointer hover:bg-indigo-50/70 dark:hover:bg-zinc-800/80 transition-colors">
            <div class="flex items-center gap-2.5 min-w-0">
                <span class="w-8 h-8 rounded-lg bg-indigo-600/10 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                    <flux:icon.rocket-launch class="w-4 h-4" />
                </span>
                <div class="min-w-0">
                    <div class="text-xs sm:text-sm font-bold text-zinc-900 dark:text-white truncate">Panduan Setup Awal</div>
                    <div class="text-[11px] text-zinc-500 dark:text-zinc-400">Progres kelengkapan sistem {{ round($progress) }}%</div>
                </div>
            </div>

            <div class="flex items-center gap-2.5 shrink-0">
                <div class="hidden sm:block w-28 bg-zinc-200 dark:bg-zinc-700 rounded-full h-1.5 overflow-hidden">
                    <div class="bg-indigo-500 h-1.5 rounded-full transition-all duration-500" style="width: {{ $progress }}%"></div>
                </div>
                <span class="text-xs font-bold text-indigo-600 dark:text-indigo-400 sm:hidden">{{ round($progress) }}%</span>
                <flux:icon.chevron-down class="w-4 h-4 text-zinc-400 transition-transform duration-200" ::class="expanded ? 'rotate-180' : ''" />
            </div>
        </div>

        <div x-show="expanded" x-collapse x-cloak class="px-3.5 pb-3.5 sm:px-4 sm:pb-4 pt-1 border-t border-indigo-100 dark:border-zinc-700">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 pt-2">
                <!-- Step 1 -->
                <div class="flex flex-col p-4 rounded-xl border {{ $step1_done ? 'bg-indigo-50/50 border-indigo-200 dark:bg-indigo-500/10 dark:border-indigo-500/20' : 'bg-white border-zinc-200 dark:bg-zinc-800 dark:border-zinc-700' }} transition-colors relative group">
                    <div class="flex items-center gap-3 mb-2">
                        <div class="flex-shrink-0 flex items-center justify-center w-6 h-6 rounded-full {{ $step1_done ? 'bg-indigo-500 text-white' : 'bg-zinc-100 text-zinc-400 dark:bg-zinc-700' }}">
                            @if($step1_done)
                                <flux:icon.check class="w-4 h-4" />
                            @else
                                <span class="text-xs font-bold">1</span>
                            @endif
                        </div>
                        <h3 class="font-semibold text-sm text-zinc-900 dark:text-white {{ $step1_done ? 'line-through text-zinc-400' : '' }}">Sistem & Profil</h3>
                    </div>
                    <p class="text-xs text-zinc-500 mb-4 flex-grow {{ $step1_done ? 'opacity-60' : '' }}">Atur PWA, konfigurasi, dan pengguna tambahan.</p>
                    @if(!$step1_done)
                        <flux:button href="/settings/pwa" wire:navigate size="xs" variant="outline" class="w-full justify-center">Atur Sekarang</flux:button>
                    @else
                        <div class="text-xs font-medium text-indigo-500 flex items-center gap-1"><flux:icon.check-circle class="w-3 h-3"/> Selesai</div>
                    @endif
                </div>

                <!-- Step 2 -->
                <div class="flex flex-col p-4 rounded-xl border {{ $step2_done ? 'bg-indigo-50/50 border-indigo-200 dark:bg-indigo-500/10 dark:border-indigo-500/20' : 'bg-white border-zinc-200 dark:bg-zinc-800 dark:border-zinc-700' }} transition-colors relative group">
                    <div class="flex items-center gap-3 mb-2">
                        <div class="flex-shrink-0 flex items-center justify-center w-6 h-6 rounded-full {{ $step2_done ? 'bg-indigo-500 text-white' : 'bg-zinc-100 text-zinc-400 dark:bg-zinc-700' }}">
                            @if($step2_done)
                                <flux:icon.check class="w-4 h-4" />
                            @else
                                <span class="text-xs font-bold">2</span>
                            @endif
                        </div>
                        <h3 class="font-semibold text-sm text-zinc-900 dark:text-white {{ $step2_done ? 'line-through text-zinc-400' : '' }}">Daftar Gudang</h3>
                    </div>
                    <p class="text-xs text-zinc-500 mb-4 flex-grow {{ $step2_done ? 'opacity-60' : '' }}">Tambahkan gudang tempat stok akan disimpan.</p>
                    @if(!$step2_done)
                        <flux:button href="/inventory/warehouses" wire:navigate size="xs" variant="outline" class="w-full justify-center" :disabled="!$step1_done">Buat Gudang</flux:button>
                    @else
                        <div class="text-xs font-medium text-indigo-500 flex items-center gap-1"><flux:icon.check-circle class="w-3 h-3"/> Selesai</div>
                    @endif
                </div>

                <!-- Step 3 -->
                <div class="flex flex-col p-4 rounded-xl border {{ $step3_done ? 'bg-indigo-50/50 border-indigo-200 dark:bg-indigo-500/10 dark:border-indigo-500/20' : 'bg-white border-zinc-200 dark:bg-zinc-800 dark:border-zinc-700' }} transition-colors relative group">
                    <div class="flex items-center gap-3 mb-2">
                        <div class="flex-shrink-0 flex items-center justify-center w-6 h-6 rounded-full {{ $step3_done ? 'bg-indigo-500 text-white' : 'bg-zinc-100 text-zinc-400 dark:bg-zinc-700' }}">
                            @if($step3_done)
                                <flux:icon.check class="w-4 h-4" />
                            @else
                                <span class="text-xs font-bold">3</span>
                            @endif
                        </div>
                        <h3 class="font-semibold text-sm text-zinc-900 dark:text-white {{ $step3_done ? 'line-through text-zinc-400' : '' }}">Master Merek</h3>
                    </div>
                    <p class="text-xs text-zinc-500 mb-4 flex-grow {{ $step3_done ? 'opacity-60' : '' }}">Daftarkan merek (brand) dagang Anda.</p>
                    @if(!$step3_done)
                        <flux:button href="/settings/brands" wire:navigate size="xs" variant="outline" class="w-full justify-center" :disabled="!$step2_done">Kelola Merek</flux:button>
                    @else
                        <div class="text-xs font-medium text-indigo-500 flex items-center gap-1"><flux:icon.check-circle class="w-3 h-3"/> Selesai</div>
                    @endif
                </div>

                <!-- Step 4 -->
                <div class="flex flex-col p-4 rounded-xl border {{ $step4_done ? 'bg-indigo-50/50 border-indigo-200 dark:bg-indigo-500/10 dark:border-indigo-500/20' : 'bg-white border-zinc-200 dark:bg-zinc-800 dark:border-zinc-700' }} transition-colors relative group">
                    <div class="flex items-center gap-3 mb-2">
                        <div class="flex-shrink-0 flex items-center justify-center w-6 h-6 rounded-full {{ $step4_done ? 'bg-indigo-500 text-white' : 'bg-zinc-100 text-zinc-400 dark:bg-zinc-700' }}">
                            @if($step4_done)
                                <flux:icon.check class="w-4 h-4" />
                            @else
                                <span class="text-xs font-bold">4</span>
                            @endif
                        </div>
                        <h3 class="font-semibold text-sm text-zinc-900 dark:text-white {{ $step4_done ? 'line-through text-zinc-400' : '' }}">Katalog Barang</h3>
                    </div>
                    <p class="text-xs text-zinc-500 mb-4 flex-grow {{ $step4_done ? 'opacity-60' : '' }}">Daftarkan produk atau barang dagangan Anda.</p>
                    @if(!$step4_done)
                        <flux:button href="/inventory/items" wire:navigate size="xs" variant="outline" class="w-full justify-center" :disabled="!$step3_done">Input Barang</flux:button>
                    @else
                        <div class="text-xs font-medium text-indigo-500 flex items-center gap-1"><flux:icon.check-circle class="w-3 h-3"/> Selesai</div>
                    @endif
                </div>

                <!-- Step 5 -->
                <div class="flex flex-col p-4 rounded-xl border {{ $step5_done ? 'bg-indigo-50/50 border-indigo-200 dark:bg-indigo-500/10 dark:border-indigo-500/20' : 'bg-white border-zinc-200 dark:bg-zinc-800 dark:border-zinc-700' }} transition-colors relative group">
                    <div class="flex items-center gap-3 mb-2">
                        <div class="flex-shrink-0 flex items-center justify-center w-6 h-6 rounded-full {{ $step5_done ? 'bg-indigo-500 text-white' : 'bg-zinc-100 text-zinc-400 dark:bg-zinc-700' }}">
                            @if($step5_done)
                                <flux:icon.check class="w-4 h-4" />
                            @else
                                <span class="text-xs font-bold">5</span>
                            @endif
                        </div>
                        <h3 class="font-semibold text-sm text-zinc-900 dark:text-white {{ $step5_done ? 'line-through text-zinc-400' : '' }}">Relasi Bisnis</h3>
                    </div>
                    <p class="text-xs text-zinc-500 mb-4 flex-grow {{ $step5_done ? 'opacity-60' : '' }}">Daftarkan setidaknya 1 Pemasok dan Pelanggan.</p>
                    @if(!$step5_done)
                        <flux:button href="/sales/customers" wire:navigate size="xs" variant="outline" class="w-full justify-center" :disabled="!$step4_done">Tambah Relasi</flux:button>
                    @else
                        <div class="text-xs font-medium text-indigo-500 flex items-center gap-1"><flux:icon.check-circle class="w-3 h-3"/> Selesai</div>
                    @endif
                </div>
            </div>
        </div>
    </div>
    @endif
</div>
