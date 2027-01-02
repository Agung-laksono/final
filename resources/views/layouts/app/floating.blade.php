@props(['navPartial' => 'layouts.app.partials.floating-nav'])
<!DOCTYPE html>
<!-- Cache bust for CSS: 2026-07-18 -->
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
        <script src="https://cdn.jsdelivr.net/npm/sortablejs@latest/Sortable.min.js"></script>
    </head>
    <body class="min-h-screen bg-zinc-50 dark:bg-zinc-900 floating-layout" data-layout-mode="{{ request()->cookie('layout_mode', 'floating') }}">
    @include('layouts.app.global-loader')
        {{ $slot }}
        @include($navPartial)
        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist
        @fluxScripts
        @stack('scripts')
        <script>
            document.addEventListener('livewire:init', () => {
                Livewire.hook('request', ({ options }) => {
                    options.headers['X-Tab-Focused'] = document.hasFocus() ? '1' : '0';
                    options.headers['X-Current-Path'] = window.location.pathname;
                });
            });

            // Mencegah fungsi tombol back secara agresif (memaksa user menggunakan menu UI)
            history.pushState(null, null, window.location.href);
            window.addEventListener('popstate', function(event) {
                // Hentikan event agar tidak ditangkap oleh router SPA (Livewire)
                event.preventDefault();
                event.stopPropagation();
                event.stopImmediatePropagation();
                
                // Paksa tetap di URL saat ini
                history.pushState(null, null, window.location.href);
            }, true); // Gunakan fase capturing agar dieksekusi lebih dulu
        </script>
        <x-loading></x-loading>
        {{-- AI Chat Widget (standalone, di luar speed dial) --}}
        @if(!request()->is('chat*') && \Illuminate\Support\Facades\Cache::get('setting_enable_ai_chat', \App\Models\Setting::where('key', 'enable_ai_chat')->value('value')) == '1')
        <div class="fixed bottom-3 lg:bottom-8 right-4 lg:right-8 z-[950] print:hidden">
            
        </div>
        @endif
    </body>
</html>
