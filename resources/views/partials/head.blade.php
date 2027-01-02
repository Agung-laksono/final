<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />

@php
    $allowIndexing = \Illuminate\Support\Facades\Cache::rememberForever('setting_seo_allow_indexing', function () {
        if (!\Illuminate\Support\Facades\Schema::hasTable('settings')) return false;
        $val = \App\Models\Setting::where('key', 'seo_allow_indexing')->value('value');
        return $val === null ? false : (bool) $val;
    });
@endphp
@if($allowIndexing)
    <meta name="robots" content="index, follow">
@else
    <meta name="robots" content="noindex, nofollow, noarchive, nosnippet">
@endif

@php
    $appName = \Illuminate\Support\Facades\Cache::rememberForever('setting_pwa_name', function () {
        if (!\Illuminate\Support\Facades\Schema::hasTable('settings')) return config('app.name', 'Laravel');
        return \App\Models\Setting::where('key', 'pwa_name')->value('value') ?? config('app.name', 'Laravel');
    });
@endphp

<title>
    {{ filled($title ?? null) ? $title.' - '.$appName : $appName }}
</title>

@php
    $pwaIconPath = \Illuminate\Support\Facades\Cache::rememberForever('setting_pwa_icon', function () {
        if (!\Illuminate\Support\Facades\Schema::hasTable('settings')) return null;
        return \App\Models\Setting::where('key', 'pwa_icon')->value('value');
    });
    $appIconUrl = $pwaIconPath ? asset('storage/' . $pwaIconPath) : null;
@endphp

@php
    $themeColors = \Illuminate\Support\Facades\Cache::rememberForever('setting_pwa_theme_colors', function () {
        if (!\Illuminate\Support\Facades\Schema::hasTable('settings')) return ['light' => '#ffffff', 'dark' => '#18181b'];
        return [
            'light' => \App\Models\Setting::where('key', 'pwa_theme_color_light')->value('value') ?? '#ffffff',
            'dark'  => \App\Models\Setting::where('key', 'pwa_theme_color_dark')->value('value') ?? '#18181b'
        ];
    });
    $appleTouchIconUrl = \App\Services\PwaIconService::appleTouchIconUrl($pwaIconPath, $themeColors['light']);
@endphp

@if($appIconUrl)
    <link rel="icon" href="{{ $appIconUrl }}">
@else
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
@endif
<link rel="apple-touch-icon" sizes="180x180" href="{{ $appleTouchIconUrl }}">

<!-- PWA Meta Tags -->
<link rel="manifest" href="{{ route('pwa.manifest') }}" crossorigin="use-credentials">
<meta name="theme-color" id="meta-theme-color" content="{{ $themeColors['light'] }}">
<script>
    (function() {
        const lightColor = '{{ $themeColors['light'] }}';
        const darkColor = '{{ $themeColors['dark'] }}';
        
        function updateThemeColor() {
            const isDark = document.documentElement.classList.contains('dark');
            document.getElementById('meta-theme-color').setAttribute('content', isDark ? darkColor : lightColor);
        }

        // Update when DOM is ready
        document.addEventListener('DOMContentLoaded', updateThemeColor);
        
        // Observe changes to the 'dark' class on the html element
        const observer = new MutationObserver(updateThemeColor);
        observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
        
        // Initial run
        updateThemeColor();
    })();
</script>
<style>
    /* Sembunyikan tombol floating individual karena sudah digabung ke Speed Dial (kanan bawah) */
    .hide-in-floating-mode { display: none !important; }
</style>
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="{{ $appName }}">

@fonts

@vite(['resources/css/app.css', 'resources/js/app.js'])
@fluxAppearance

@php
    $appPalette = \App\Services\ThemeService::activeAppPalette();
    $loginPalette = \App\Services\ThemeService::activeLoginPalette();
@endphp
<style id="app-accent-theme">
    :root {
        --color-accent: {{ $appPalette['light'] }};
        --color-accent-hover: {{ $appPalette['hover'] }};
        --color-accent-content: {{ $appPalette['content_light'] }};
        --color-accent-foreground: {{ $appPalette['foreground_light'] }};
        --login-accent: {{ $loginPalette['light'] }};
        --login-accent-hover: {{ $loginPalette['hover'] }};
        --login-accent-foreground: {{ $loginPalette['foreground_light'] }};
    }
    .dark {
        --color-accent: {{ $appPalette['dark'] }};
        --color-accent-hover: {{ $appPalette['hover'] }};
        --color-accent-content: {{ $appPalette['content_dark'] }};
        --color-accent-foreground: {{ $appPalette['foreground_dark'] }};
        --login-accent: {{ $loginPalette['dark'] }};
        --login-accent-hover: {{ $loginPalette['hover'] }};
        --login-accent-foreground: {{ $loginPalette['foreground_dark'] }};
    }
</style>

<!-- Library Cetak Label QR Code (Frontend) -->
<script src="{{ asset('js/qrcode.min.js') }}"></script>

<!-- PRE-LOAD TinyMCE Skin CSS: Harus dimuat di sini agar tidak ada CSS injection
     saat runtime yang bisa memicu browser reflow dan merusak layout Kanban. -->
<link rel="stylesheet" href="{{ asset('vendor/tinymce/skins/ui/oxide/skin.min.css') }}">
<link rel="stylesheet" href="{{ asset('vendor/tinymce/skins/ui/oxide-dark/skin.min.css') }}">
<link rel="stylesheet" href="{{ asset('vendor/tinymce/skins/ui/oxide/content.min.css') }}">

@php
    $clarityId = Illuminate\Support\Facades\Cache::rememberForever('setting_clarity_id', function () {
        // Safe check in case the table doesn't exist yet during initial deployment
        if (!\Illuminate\Support\Facades\Schema::hasTable('settings')) return null;
        return \App\Models\Setting::where('key', 'clarity_id')->value('value');
    });
@endphp

@if(!empty($clarityId))
<!-- Microsoft Clarity Analytics -->
<script type="text/javascript">
    (function(c,l,a,r,i,t,y){
        c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};
        t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;
        y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);
    })(window, document, "clarity", "script", "{{ $clarityId }}");
</script>

@auth
<script type="text/javascript">
    // Menyematkan identitas staf ke rekaman video
    clarity("set", "User Name", "{{ auth()->user()->name }}");
    clarity("set", "User Email", "{{ auth()->user()->email }}");
    clarity("identify", "{{ auth()->user()->email }}");
</script>
@endauth
@endif

@auth
<!-- Pusher Beams - Push Notification SDK -->
<script src="https://js.pusher.com/beams/1.0/push-notifications-cdn.js"></script>
<script>
(function() {
    const BEAMS_INSTANCE_ID = '{{ config("beams.instance_id") }}';
    const USER_ID           = {{ auth()->id() }};

    if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
        console.log('[Beams] Push notifications tidak didukung browser ini.');
        return;
    }

    // Tunggu sampai service worker terdaftar, baru init Beams
    async function initBeams() {
        try {
            // Gunakan service worker yang sudah terdaftar atau daftarkan jika belum ada
            const swReg = (await navigator.serviceWorker.getRegistration('/'))
                || (await navigator.serviceWorker.register('/sw.js', { scope: '/' }));
            await navigator.serviceWorker.ready;

            // Inisialisasi Beams HANYA dengan service worker yang sudah terdaftar
            const beamsClient = new PusherPushNotifications.Client({
                instanceId: BEAMS_INSTANCE_ID,
                serviceWorkerRegistration: swReg,
            });

            await beamsClient.start();

            // Subscribe ke interest global (semua staf)
            await beamsClient.addDeviceInterest('all-users');

            // Subscribe ke interest personal (notifikasi khusus user ini)
            await beamsClient.addDeviceInterest('user-' + USER_ID);

            console.log('[Beams] ✅ Terdaftar! Interests: all-users, user-' + USER_ID);
        } catch (err) {
            console.warn('[Beams] ❌ Gagal mendaftarkan:', err);
        }
    }

    // Inisialisasi saat halaman siap
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initBeams);
    } else {
        initBeams();
    }
})();
</script>
@endauth

@php
    $enablePusherSound = Illuminate\Support\Facades\Cache::rememberForever('setting_enable_pusher_sound', function () {
        if (!\Illuminate\Support\Facades\Schema::hasTable('settings')) return '1';
        return \App\Models\Setting::where('key', 'enable_pusher_sound')->value('value') ?? '1';
    });
@endphp

<script>
    window.PUSHER_CONFIG = {
        key: '{{ config('broadcasting.connections.pusher.key') }}',
        cluster: '{{ config('broadcasting.connections.pusher.options.cluster') }}',
    };
    window.ENABLE_PUSHER_SOUND = {{ $enablePusherSound === '0' ? 'false' : 'true' }};

    window.playNotificationSound = function() {
        if (window.ENABLE_PUSHER_SOUND === false || window.ENABLE_PUSHER_SOUND === '0' || window.ENABLE_PUSHER_SOUND === 0) {
            console.log('[Sound] Realtime sound notification is OFF.');
            return;
        }
        if (localStorage.getItem('pusher_sound_enabled') === 'false') {
            console.log('[Sound] Local sound is OFF.');
            return;
        }

        let sound = document.getElementById('notif-sound');
        if (sound) {
            sound.currentTime = 0;
            sound.play().catch(e => console.log('Audio autoplay blocked by browser:', e));
        } else {
            let audio = new Audio('/notification.mp3');
            audio.volume = 0.6;
            audio.play().catch(e => console.log('Audio autoplay blocked by browser:', e));
        }
    };
</script>
