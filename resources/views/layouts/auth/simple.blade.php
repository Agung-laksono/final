<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    @php
        $appName = \Illuminate\Support\Facades\Cache::rememberForever('setting_pwa_name', function () {
            if (!\Illuminate\Support\Facades\Schema::hasTable('settings')) return config('app.name', 'Laravel');
            return \App\Models\Setting::where('key', 'pwa_name')->value('value') ?? config('app.name', 'Laravel');
        });
        $pwaIcon = \Illuminate\Support\Facades\Cache::rememberForever('setting_pwa_icon', function () {
            if (!\Illuminate\Support\Facades\Schema::hasTable('settings')) return null;
            return \App\Models\Setting::where('key', 'pwa_icon')->value('value');
        });
        $loginBanner = \Illuminate\Support\Facades\Cache::rememberForever('setting_login_banner', function () {
            if (!\Illuminate\Support\Facades\Schema::hasTable('settings')) return null;
            return \App\Models\Setting::where('key', 'login_banner')->value('value');
        });
        $hasBannerImage = $loginBanner && \Illuminate\Support\Facades\Storage::disk('public')->exists($loginBanner);
        $initialCompact = ! request()->routeIs('login') || $errors->any() || filled(old('email')) || session()->has('status');
    @endphp
    <body class="min-h-[100dvh] bg-white dark:bg-zinc-950 text-zinc-900 dark:text-zinc-100 antialiased selection:bg-[var(--login-accent)]/25">
        <div
            class="min-h-[100dvh] w-full flex flex-col sm:items-center sm:justify-center sm:px-6 sm:py-8 sm:bg-zinc-100 sm:dark:bg-zinc-950 overflow-x-hidden"
            x-data="{ heroCompact: @js($initialCompact) }"
            x-on:login-hero-mode.window="heroCompact = Boolean($event.detail?.compact)"
        >
            {{-- Container: full-screen edge-to-edge on mobile, sleek phone-proportioned card on sm+ --}}
            <div class="w-full sm:max-w-[420px] flex-1 sm:flex-initial flex flex-col bg-white dark:bg-zinc-950 sm:dark:bg-zinc-900 sm:rounded-3xl sm:overflow-hidden sm:shadow-2xl sm:shadow-zinc-900/10 sm:dark:shadow-black/50 sm:border sm:border-zinc-200/80 sm:dark:border-zinc-800">

                {{-- Top Hero Area: fills ~71dvh on Passkey screen so image sits right above Passkey CTA, glides to ~26dvh when form opens --}}
                <div
                    class="relative w-full shrink-0 overflow-hidden bg-[var(--login-accent)] transition-all duration-500 ease-[cubic-bezier(0.22,1,0.36,1)]"
                    :class="heroCompact
                        ? 'h-[26dvh] min-h-[165px] max-h-[210px] sm:h-44'
                        : 'h-[71dvh] min-h-[410px] sm:h-[450px]'"
                >
                    @if($hasBannerImage)
                        <img
                            src="{{ asset('storage/' . $loginBanner) }}"
                            alt="{{ $appName }}"
                            class="absolute inset-0 w-full h-full object-cover object-center transition-transform duration-700 ease-out"
                            :class="heroCompact ? 'scale-105' : 'scale-100'"
                        />
                        <div class="absolute inset-0 bg-gradient-to-b from-black/30 via-transparent to-black/15"></div>
                    @else
                        {{-- Default Topographic Pattern --}}
                        <svg class="absolute inset-0 w-full h-full pointer-events-none select-none" viewBox="0 0 420 420" preserveAspectRatio="xMidYMid slice" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <g stroke="white" stroke-opacity="0.22" stroke-width="1.35">
                                <path d="M-30,45 C40,10 110,85 170,40 C230,-5 290,70 370,25 C410,2 440,35 460,55" />
                                <path d="M-25,105 C55,50 120,140 190,90 C255,45 315,125 395,75 C430,52 450,80 465,105" />
                                <path d="M-20,175 C60,115 140,205 215,150 C285,100 340,185 425,135 C450,120 465,140 475,165" />
                                <path d="M-15,245 C75,185 155,265 235,210 C310,158 360,240 445,195" />
                                <path d="M-15,315 C85,255 165,335 245,280 C320,228 370,310 455,265" />
                                <path d="M35,18 C75,-10 125,20 118,62 C111,105 55,112 30,78 C8,48 6,38 35,18 Z" />
                                <path d="M52,35 C76,18 102,36 98,60 C94,84 62,88 47,68 C34,51 35,47 52,35 Z" />
                                <path d="M230,95 C270,62 338,82 332,135 C326,188 258,202 222,164 C192,132 198,121 230,95 Z" />
                                <path d="M250,115 C275,94 316,106 312,138 C308,170 267,178 245,155 C227,136 230,131 250,115 Z" />
                                <path d="M270,132 C284,120 302,127 299,143 C296,159 276,163 266,151 C258,142 260,140 270,132 Z" />
                                <path d="M72,215 C115,185 178,215 168,265 C158,312 95,320 62,284 C35,255 40,238 72,215 Z" />
                                <path d="M92,235 C118,216 155,234 149,264 C143,293 105,298 85,276 C69,258 72,249 92,235 Z" />
                                <path d="M340,240 C375,218 420,242 412,286 C404,328 352,332 326,300 C305,274 313,257 340,240 Z" />
                            </g>
                        </svg>
                    @endif

                    {{-- Subtle Brand Pill in top safe area --}}
                    <div class="relative z-10 flex items-center gap-2.5 px-6 pt-[max(1.25rem,env(safe-area-inset-top))] sm:pt-5">
                        @if($pwaIcon)
                            <div class="h-9 w-9 rounded-xl bg-white/95 dark:bg-zinc-900/95 p-0.5 shadow-sm overflow-hidden shrink-0">
                                <img src="{{ asset('storage/' . $pwaIcon) }}" alt="{{ $appName }}" class="w-full h-full object-cover rounded-[10px]">
                            </div>
                        @endif
                        <span class="text-xs font-semibold tracking-wide text-white/95 drop-shadow-sm">
                            {{ $appName }}
                        </span>
                    </div>

                    {{-- Organic S-Wave Cutout --}}
                    <svg class="absolute bottom-0 left-0 w-full h-24 sm:h-20 pointer-events-none select-none block" viewBox="0 0 1440 240" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
                        <path
                            d="M0,75 C260,-20 530,5 810,125 C1060,230 1285,230 1440,165 L1440,245 L0,245 Z"
                            class="fill-white dark:fill-zinc-950 sm:dark:fill-zinc-900"
                        />
                    </svg>
                </div>

                {{-- Lower Form Content Area (-mt-1 eliminates any 1px sub-pixel hairline seam) --}}
                <div class="relative z-10 -mt-1 flex-1 flex flex-col justify-between px-6 sm:px-8 pt-0 pb-[max(1rem,env(safe-area-inset-bottom))] sm:pb-6 bg-white dark:bg-zinc-950 sm:dark:bg-zinc-900">
                    <div class="flex-1 flex flex-col">
                        {{ $slot }}
                    </div>

                    <p class="text-center text-[11px] text-zinc-400 dark:text-zinc-500 pt-3 shrink-0">
                        &copy; {{ date('Y') }} {{ $appName }}
                    </p>
                </div>
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
