@php
    $initialLockStatus = app(\App\Services\UpdateService::class)->getPublicStatusPayload();
@endphp

<div
    id="system-update-lock-modal-root"
    x-data="{
        status: @js($initialLockStatus),
        currentUserId: @js(auth()->id()),
        remainingSeconds: @js((int) ($initialLockStatus['remaining_seconds'] ?? 0)),
        wasLocked: false,
        pollTimer: null,
        tickTimer: null,
        echoBound: false,
        livewireHookBound: false,

        isUpdaterActor() {
            return this.currentUserId !== null
                && this.status.user_id !== null
                && Number(this.currentUserId) === Number(this.status.user_id);
        },

        showWarningBanner() {
            return Boolean(this.status.active)
                && this.status.phase === 'countdown'
                && !this.isUpdaterActor()
                && this.remainingSeconds > 0;
        },

        showMaintenanceLock() {
            if (this.isUpdaterActor()) return false;
            return Boolean(this.status.updating)
                || (Boolean(this.status.active) && this.status.phase === 'updating');
        },

        applyStatus(nextStatus) {
            if (!nextStatus || typeof nextStatus !== 'object') return;
            const prevLocked = this.showMaintenanceLock();
            this.status = nextStatus;

            if (this.status.phase === 'countdown' && this.status.lock_at) {
                const diff = Math.ceil((Date.parse(this.status.lock_at) - Date.now()) / 1000);
                this.remainingSeconds = Math.max(0, diff);
                if (this.remainingSeconds === 0) {
                    this.status.phase = 'updating';
                    this.status.updating = true;
                }
            } else {
                this.remainingSeconds = Number(this.status.remaining_seconds || 0);
            }

            const nowLocked = this.showMaintenanceLock();
            if (nowLocked) {
                this.wasLocked = true;
                document.body.style.overflow = 'hidden';
            } else {
                document.body.style.removeProperty('overflow');
                if (prevLocked && this.wasLocked && !this.status.active) {
                    this.wasLocked = false;
                    window.location.reload();
                    return;
                }
                if (!this.status.active) {
                    this.wasLocked = false;
                }
            }

            this.scheduleNextPoll();
        },

        scheduleNextPoll() {
            if (this.pollTimer) {
                clearTimeout(this.pollTimer);
                this.pollTimer = null;
            }
            const active = Boolean(this.status.active);
            const delay = active ? 2500 : 12000;
            this.pollTimer = setTimeout(() => {
                if (document.visibilityState === 'visible' || active) {
                    this.fetchStatus();
                } else {
                    this.scheduleNextPoll();
                }
            }, delay);
        },

        async fetchStatus() {
            try {
                const res = await fetch('/system-update-status', {
                    cache: 'no-store',
                    headers: { 'Accept': 'application/json' },
                });
                if (res.ok) {
                    const data = await res.json();
                    this.applyStatus(data);
                    return;
                }
            } catch (e) {}
            this.scheduleNextPoll();
        },

        tickCountdown() {
            if (!this.status.active || this.status.phase !== 'countdown' || !this.status.lock_at) {
                return;
            }
            const diff = Math.ceil((Date.parse(this.status.lock_at) - Date.now()) / 1000);
            this.remainingSeconds = Math.max(0, diff);
            if (this.remainingSeconds === 0) {
                this.status = { ...this.status, phase: 'updating', updating: true };
                if (!this.isUpdaterActor()) {
                    this.wasLocked = true;
                    document.body.style.overflow = 'hidden';
                }
                this.fetchStatus();
            }
        },

        bindEcho() {
            if (this.echoBound || typeof window.Echo === 'undefined') return;
            try {
                window.Echo.channel('global-updates').listen('SystemUpdateLockChanged', (e) => {
                    if (e && e.status) {
                        this.applyStatus(e.status);
                    } else {
                        this.fetchStatus();
                    }
                });
                this.echoBound = true;
            } catch (err) {}
        },

        bindLivewireHook() {
            if (this.livewireHookBound || typeof Livewire === 'undefined' || !Livewire.hook) return;
            Livewire.hook('request', ({ fail }) => {
                fail(({ status, preventDefault }) => {
                    if (status === 503 && !this.isUpdaterActor()) {
                        preventDefault();
                        this.status = {
                            ...this.status,
                            active: true,
                            phase: 'updating',
                            updating: true,
                        };
                        this.wasLocked = true;
                        document.body.style.overflow = 'hidden';
                        this.fetchStatus();
                    }
                });
            });
            this.livewireHookBound = true;
        },

        init() {
            this.applyStatus(this.status);
            this.tickTimer = setInterval(() => this.tickCountdown(), 350);
            this.bindEcho();
            this.bindLivewireHook();

            window.addEventListener('focus', () => this.fetchStatus());
            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'visible') {
                    this.fetchStatus();
                }
            });
            document.addEventListener('livewire:init', () => {
                this.bindLivewireHook();
                this.bindEcho();
            });
        },

        destroy() {
            if (this.pollTimer) clearTimeout(this.pollTimer);
            if (this.tickTimer) clearInterval(this.tickTimer);
            document.body.style.removeProperty('overflow');
        }
    }"
>
    {{-- Banner Peringatan Hitung Mundur (Non-Blokir agar user bisa menyimpan pekerjaan) --}}
    <div
        x-show="showWarningBanner()"
        x-cloak
        x-transition.opacity.duration.200ms
        class="fixed inset-x-0 top-3 z-[99990] px-4 pointer-events-none flex justify-center"
        role="alert"
    >
        <div class="pointer-events-auto max-w-xl w-full bg-amber-50/95 dark:bg-amber-950/95 border border-amber-300 dark:border-amber-700 text-amber-950 dark:text-amber-100 rounded-2xl shadow-xl backdrop-blur-md px-4 py-3 flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-amber-500/20 text-amber-600 dark:text-amber-300 flex items-center justify-center shrink-0">
                <flux:icon.clock class="w-5 h-5 animate-pulse" />
            </div>
            <div class="min-w-0 flex-1">
                <div class="text-xs sm:text-sm font-bold leading-snug">
                    Pembaruan Sistem Dimulai dalam <span class="font-mono text-amber-700 dark:text-amber-300 underline" x-text="remainingSeconds + ' detik'"></span>
                </div>
                <div class="text-[11px] sm:text-xs text-amber-800 dark:text-amber-200/90 leading-snug mt-0.5">
                    Segera simpan pekerjaan Anda. Setelah hitungan habis, aplikasi akan beralih ke Mode Pemeliharaan.
                </div>
            </div>
            <div class="shrink-0 font-mono text-lg font-black px-2.5 py-1 rounded-lg bg-amber-200/80 dark:bg-amber-900/70 text-amber-900 dark:text-amber-100" x-text="remainingSeconds + 's'"></div>
        </div>
    </div>

    {{-- Modal Gembok Full-Screen (Mode Pemeliharaan Aktif saat Countdown 0) --}}
    <div
        x-show="showMaintenanceLock()"
        x-cloak
        x-transition.opacity.duration.200ms
        class="fixed inset-0 z-[99998] bg-zinc-950/90 backdrop-blur-md flex items-center justify-center p-0 sm:p-6 select-none"
        role="dialog"
        aria-modal="true"
        aria-label="Sistem Dalam Mode Pemeliharaan"
    >
        <div class="w-full max-w-none sm:max-w-md min-h-dvh sm:min-h-0 bg-white dark:bg-zinc-900 border-0 sm:border border-zinc-200 dark:border-zinc-800 rounded-none sm:rounded-2xl shadow-2xl p-6 sm:p-7 text-center space-y-4 flex flex-col justify-center">
            <div class="w-14 h-14 mx-auto rounded-2xl bg-amber-100 dark:bg-amber-900/40 text-amber-600 dark:text-amber-400 flex items-center justify-center">
                <flux:icon.lock-closed class="w-7 h-7 animate-pulse" />
            </div>
            <div class="space-y-1.5">
                <h2 class="text-lg font-bold text-zinc-900 dark:text-white">Sistem Dalam Mode Pemeliharaan</h2>
                <template x-if="status.target_sha">
                    <div class="inline-block font-mono text-[11px] px-2.5 py-0.5 rounded-full bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300">
                        Versi target: <span x-text="status.target_sha"></span>
                    </div>
                </template>
                <p class="text-xs sm:text-sm text-zinc-500 dark:text-zinc-400 leading-relaxed pt-1">
                    Administrator sedang memasang pembaruan sistem dan migrasi database. Akses dikunci sementara dan halaman akan dimuat ulang otomatis setelah selesai.
                </p>
            </div>
            <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-zinc-100 dark:bg-zinc-800/80 text-xs text-zinc-600 dark:text-zinc-300">
                <span class="w-2 h-2 rounded-full bg-amber-500 animate-ping"></span>
                <span>Memantau status pembaruan otomatis...</span>
            </div>
        </div>
    </div>
</div>
