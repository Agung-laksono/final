<x-layouts::auth :title="__('Masuk')">
    <style>
        .page-enter {
            animation: fadeIn 0.45s cubic-bezier(0.22, 1, 0.36, 1) forwards;
        }
        .page-exit {
            animation: fadeOut 0.35s cubic-bezier(0.4, 0, 0.2, 1) forwards;
            pointer-events: none;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px) scale(0.985); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }
        @keyframes fadeOut {
            to { opacity: 0; transform: translateY(-8px) scale(0.985); }
        }
    </style>

    @php
        $forceShowPasswordForm = $errors->any() || filled(old('email')) || session()->has('status');
    @endphp

    <div
        class="flex-1 flex flex-col gap-4 page-enter"
        x-data="{
            isSubmitting: false,
            showPassword: false,
            passkeySupported: Boolean(window.PublicKeyCredential && window.isSecureContext),
            showPasswordForm: @js($forceShowPasswordForm),
            syncHero() {
                window.dispatchEvent(new CustomEvent('login-hero-mode', {
                    detail: { compact: !this.passkeySupported || this.showPasswordForm }
                }));
            },
            init() {
                this.syncHero();
            },
            openPasswordForm() {
                this.showPasswordForm = true;
                this.syncHero();
                setTimeout(() => this.$refs.loginEmailInput?.focus(), 220);
            },
            closePasswordForm() {
                this.showPasswordForm = false;
                this.syncHero();
            }
        }"
        @passkey-support.window="passkeySupported = Boolean($event.detail?.supported); syncHero()"
        :class="{ 'page-exit': isSubmitting }"
    >
        {{-- Left-aligned Heading with accent underline --}}
        <div class="space-y-1.5">
            <h1 class="text-2xl sm:text-[26px] font-bold tracking-tight text-zinc-900 dark:text-white">
                Masuk
            </h1>
            <div class="w-12 h-[3px] rounded-full bg-[var(--login-accent)]"></div>
            <p class="text-xs sm:text-sm text-zinc-500 dark:text-zinc-400 pt-1" x-show="passkeySupported && !showPasswordForm">
                Gunakan sidik jari atau Face ID melalui Passkey untuk masuk lebih cepat.
            </p>
        </div>

        <x-auth-session-status class="text-left" :status="session('status')" />

        @if ($errors->any())
            <div class="flex items-start gap-2.5 rounded-xl border border-rose-200 dark:border-rose-800/60 bg-rose-50/90 dark:bg-rose-950/40 px-3.5 py-2.5 text-xs sm:text-sm text-rose-700 dark:text-rose-300">
                <flux:icon.exclamation-circle class="w-4 h-4 shrink-0 mt-0.5 text-rose-500" />
                <div class="leading-snug">
                    {{ $errors->first() }}
                </div>
            </div>
        @endif

        {{-- Passkey CTA + toggle: sits snug below heading & wave, shifts cleanly when form opens --}}
        <div :class="(passkeySupported && !showPasswordForm) ? 'mt-auto pt-2 space-y-2' : 'space-y-1'">
            <x-passkey-verify
                variant="primary"
                show-separator-expr="showPasswordForm"
                label="Masuk dengan Passkey"
                loading-label="Memverifikasi..."
                separator="Atau masuk dengan akun"
            />

            <div x-show="passkeySupported && !showPasswordForm" class="text-center">
                <button
                    type="button"
                    @click="openPasswordForm()"
                    class="inline-flex items-center justify-center gap-1.5 text-xs font-medium text-zinc-500 hover:text-[var(--login-accent)] dark:text-zinc-400 dark:hover:text-[var(--login-accent)] transition-colors py-1.5 px-3 rounded-lg"
                >
                    <span>Masuk dengan email &amp; password</span>
                    <flux:icon.chevron-down class="w-3.5 h-3.5 opacity-70" />
                </button>
            </div>
        </div>

        <form
            method="POST"
            action="{{ route('login.store') }}"
            class="flex flex-col gap-4 sm:gap-5"
            x-show="!passkeySupported || showPasswordForm"
            x-transition:enter="transition ease-out duration-300 delay-75"
            x-transition:enter-start="opacity-0 translate-y-3"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-cloak
            @submit="isSubmitting = true"
        >
            @csrf

            {{-- Underline Email/Username Input --}}
            <div class="space-y-1.5">
                <label for="login-email" class="block text-xs font-semibold text-zinc-700 dark:text-zinc-300">
                    Email atau Username
                </label>
                <div class="flex items-center gap-2.5 border-b border-zinc-200 dark:border-zinc-800 focus-within:border-[var(--login-accent)] dark:focus-within:border-[var(--login-accent)] transition-colors pb-2">
                    <flux:icon.envelope class="w-4 h-4 text-zinc-400 shrink-0" />
                    <span class="w-px h-4 bg-zinc-200 dark:bg-zinc-700 shrink-0"></span>
                    <input
                        id="login-email"
                        x-ref="loginEmailInput"
                        name="email"
                        value="{{ old('email') }}"
                        type="text"
                        required
                        autocomplete="username"
                        placeholder="email@contoh.com atau username"
                        x-on:input="$el.value = $el.value.toLowerCase()"
                        class="w-full bg-transparent text-base sm:text-sm text-zinc-900 dark:text-zinc-100 placeholder-zinc-400 dark:placeholder-zinc-500 focus:outline-none"
                    />
                </div>
            </div>

            {{-- Underline Password Input --}}
            <div class="space-y-1.5">
                <label for="login-password" class="block text-xs font-semibold text-zinc-700 dark:text-zinc-300">
                    Password
                </label>
                <div class="flex items-center gap-2.5 border-b border-zinc-200 dark:border-zinc-800 focus-within:border-[var(--login-accent)] dark:focus-within:border-[var(--login-accent)] transition-colors pb-2">
                    <flux:icon.lock-closed class="w-4 h-4 text-zinc-400 shrink-0" />
                    <span class="w-px h-4 bg-zinc-200 dark:bg-zinc-700 shrink-0"></span>
                    <input
                        id="login-password"
                        name="password"
                        :type="showPassword ? 'text' : 'password'"
                        required
                        autocomplete="current-password"
                        placeholder="••••••••"
                        class="w-full bg-transparent text-base sm:text-sm text-zinc-900 dark:text-zinc-100 placeholder-zinc-400 dark:placeholder-zinc-500 focus:outline-none"
                    />
                    <button
                        type="button"
                        @click="showPassword = !showPassword"
                        aria-label="Tampilkan atau sembunyikan password"
                        class="text-zinc-400 hover:text-zinc-600 dark:hover:text-zinc-300 p-1 shrink-0 transition-colors"
                    >
                        <flux:icon.eye x-show="!showPassword" class="w-4 h-4" />
                        <flux:icon.eye-slash x-show="showPassword" x-cloak class="w-4 h-4" />
                    </button>
                </div>
            </div>

            <div class="flex items-center justify-between gap-2 pt-0.5">
                <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                    <input
                        type="checkbox"
                        name="remember"
                        value="1"
                        {{ old('remember') ? 'checked' : '' }}
                        class="h-4 w-4 rounded border-zinc-300 dark:border-zinc-700 accent-[var(--login-accent)] focus:ring-[var(--login-accent)]"
                    />
                    <span class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Ingat saya</span>
                </label>
            </div>

            <div class="pt-1 space-y-2">
                <button
                    type="submit"
                    data-test="login-button"
                    x-bind:disabled="isSubmitting"
                    x-bind:class="{ 'opacity-80 pointer-events-none': isSubmitting }"
                    class="w-full h-12 rounded-xl bg-[var(--login-accent)] hover:bg-[var(--login-accent-hover)] text-[var(--login-accent-foreground)] text-base sm:text-sm font-semibold shadow-md active:scale-[0.99] transition-all inline-flex items-center justify-center gap-2"
                >
                    <span x-show="!isSubmitting">Masuk</span>
                    <span x-show="isSubmitting" class="flex items-center justify-center gap-2" style="display: none;">
                        <svg class="animate-spin h-5 w-5 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <span>Memproses...</span>
                    </span>
                </button>

                <div x-show="passkeySupported" class="text-center">
                    <button
                        type="button"
                        @click="closePasswordForm()"
                        class="text-xs font-medium text-zinc-400 hover:text-zinc-600 dark:hover:text-zinc-300 transition-colors py-1"
                    >
                        Sembunyikan form login
                    </button>
                </div>
            </div>
        </form>

        @if (Route::has('register'))
            <div class="text-sm text-center text-zinc-600 dark:text-zinc-400">
                <span>Belum punya akun?</span>
                <a href="{{ route('register') }}" wire:navigate class="font-semibold text-[var(--login-accent)] hover:underline">Daftar</a>
            </div>
        @endif
    </div>
</x-layouts::auth>
