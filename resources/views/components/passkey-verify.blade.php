@props([
    'optionsRoute' => 'passkey.login-options',
    'submitRoute' => 'passkey.login',
    'label' => __('Masuk dengan Passkey'),
    'loadingLabel' => __('Memverifikasi...'),
    'separator' => __('Atau masuk dengan akun'),
    'variant' => 'outline',
    'showSeparatorExpr' => 'true',
])

@assets
@vite('resources/js/passkeys.js')
@endassets

<div
    x-data="{
        supported: Boolean(window.PublicKeyCredential && window.isSecureContext),
        loading: false,
        error: null,
        updateSupport() {
            if (window.Passkeys) {
                this.supported = Boolean(window.Passkeys.isSupported());
            } else {
                this.supported = Boolean(window.PublicKeyCredential && window.isSecureContext);
            }
            window.dispatchEvent(new CustomEvent('passkey-support', { detail: { supported: this.supported } }));
        },
        init() {
            this.updateSupport();

            window.addEventListener('passkeys:ready', () => this.updateSupport(), { once: true });
        },
        async verify() {
            this.loading = true;
            this.error = null;
            try {
                const response = await window.Passkeys.verify({
                    routes: {
                        options: '{{ route($optionsRoute) }}',
                        submit: '{{ route($submitRoute) }}',
                    },
                });
                Livewire.navigate(response.redirect || '/dashboard');
            } catch (e) {
                if (e.constructor?.name !== 'UserCancelledError') {
                    this.error = e.message;
                }
            } finally {
                this.loading = false;
            }
        },
    }"
>
    <template x-if="supported">
        <div>
            <div class="grid gap-2">
                <flux:button
                    :variant="$variant"
                    icon="finger-print"
                    class="{{ $variant === 'primary'
                        ? 'w-full !h-12 !rounded-xl !text-base sm:!text-sm !font-semibold !bg-[var(--login-accent)] hover:!bg-[var(--login-accent-hover)] !text-[var(--login-accent-foreground)] !border-transparent shadow-md active:scale-[0.99] transition-all'
                        : 'w-full !h-12 !rounded-xl !text-sm !font-semibold border-zinc-200 dark:border-zinc-700 bg-zinc-50/70 dark:bg-zinc-800/60 hover:bg-zinc-100 dark:hover:bg-zinc-800' }}"
                    x-on:click="verify()"
                    x-bind:disabled="loading"
                >
                    <span x-show="!loading">{{ $label }}</span>
                    <span x-show="loading" x-cloak>{{ $loadingLabel }}</span>
                </flux:button>
                <p x-show="error" x-text="error" x-cloak
                   class="text-xs sm:text-sm text-center text-rose-600 dark:text-rose-400 bg-rose-50 dark:bg-rose-950/30 rounded-lg px-3 py-2"></p>
            </div>

            <div class="flex items-center gap-3 my-4" x-show="{{ $showSeparatorExpr }}" x-cloak>
                <div class="h-px flex-1 bg-zinc-200 dark:bg-zinc-800"></div>
                <span class="text-[11px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500 shrink-0">
                    {{ $separator }}
                </span>
                <div class="h-px flex-1 bg-zinc-200 dark:bg-zinc-800"></div>
            </div>
        </div>
    </template>
</div>
