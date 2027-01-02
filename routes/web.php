<?php

use App\Http\Middleware\TrackUserActivity;
use App\Models\Setting;
use App\Services\BeamsService;
use App\Services\PwaIconService;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;
use Modules\Communication\Http\Controllers\FonnteWebhookController;

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('dashboard');
    }

    return redirect()->route('login');
})->name('home');

// Register auth endpoint untuk Pusher private channels (wajib untuk Echo.private())
Broadcast::routes(['middleware' => ['web', 'auth']]);

// Fonnte Webhook Routes
Route::any('/fonnte/webhook', [FonnteWebhookController::class, 'handle']);
Route::any('/webhook/fonnte', [FonnteWebhookController::class, 'handle']);
Route::any('/api/fonnte/webhook', [FonnteWebhookController::class, 'handle']);

// Dynamic PWA Manifest — reads name, icon, colors from settings table
Route::get('/manifest.json', function () {
    $get = fn ($key, $default) => Setting::get($key, $default);

    $iconPath = $get('pwa_icon', null);
    $bgColor = $get('pwa_theme_color_light', '#ffffff') ?: '#ffffff';

    $manifest = [
        'name' => $get('pwa_name', 'Inventory System'),
        'short_name' => $get('pwa_short_name', 'Inventory'),
        'description' => $get('pwa_description', 'Sistem Manajemen Inventaris'),
        'id' => '/',
        'start_url' => '/',
        'scope' => '/',
        'display' => 'standalone',
        'display_override' => ['window-controls-overlay', 'standalone', 'minimal-ui'],
        'background_color' => $bgColor,
        'theme_color' => $bgColor,
        'orientation' => 'any',
        'icons' => PwaIconService::manifestIcons($iconPath, $bgColor),
    ];

    return response()->json($manifest)
        ->header('Content-Type', 'application/manifest+json; charset=UTF-8')
        ->header('Cache-Control', 'public, max-age=3600');
})->withoutMiddleware([TrackUserActivity::class])->name('pwa.manifest');

// Dynamic / fallback robots.txt handler
Route::get('/robots.txt', function () {
    $robotsFile = public_path('robots.txt');
    if (file_exists($robotsFile)) {
        return response(file_get_contents($robotsFile), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    $allowIndexing = (bool) (Setting::get('seo_allow_indexing', false));
    $blockAi = (bool) (Setting::get('seo_block_ai_crawlers', true));

    if (! $allowIndexing) {
        $content = "# Robots.txt - Dibuat otomatis oleh Sistem\nUser-agent: *\nDisallow: /\n";
    } elseif ($blockAi) {
        $content = "# Robots.txt - Dibuat otomatis oleh Sistem\nUser-agent: Googlebot\nAllow: /\n\nUser-agent: Bingbot\nAllow: /\n\nUser-agent: GPTBot\nDisallow: /\n\nUser-agent: ClaudeBot\nDisallow: /\n\nUser-agent: PerplexityBot\nDisallow: /\n\nUser-agent: *\nAllow: /\n";
    } else {
        $content = "# Robots.txt - Dibuat otomatis oleh Sistem\nUser-agent: *\nDisallow:\n";
    }

    return response($content, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');
    Volt::route('notifications', 'notifications.index')->name('notifications.index');
    Volt::route('docs/{slug?}', 'docs.index')->name('docs.index');

    // Pusher Beams - generate auth token for authenticated user
    Route::get('/beams/auth', function () {
        $userId = auth()->id();
        $beams = new BeamsService;
        $token = $beams->generateToken($userId);

        return response()->json($token);
    })->name('beams.auth');
    // TEST ROUTE - hapus setelah selesai testing
    Route::get('/beams/test-all', function () {
        $beams = new BeamsService;
        $ok = $beams->sendToAll(
            '🔔 Test Broadcast',
            'Halo semua! Ini adalah test notifikasi ke seluruh staf.',
            [],
            '/dashboard'
        );

        return response()->json(['success' => $ok, 'target' => 'all-users']);
    })->name('beams.test.all');

    Route::get('/beams/test-me', function () {
        $beams = new BeamsService;
        $ok = $beams->sendToUser(
            auth()->id(),
            '👋 Test Personal',
            'Halo '.auth()->user()->name.'! Ini notifikasi khusus untuk Anda.',
            [],
            '/dashboard'
        );

        return response()->json(['success' => $ok, 'target' => 'user-'.auth()->id()]);
    })->name('beams.test.me');

    Volt::route('/marketing/kanban', 'marketing.project-kanban')->name('marketing.kanban');
});
require __DIR__.'/settings.php';

require __DIR__.'/web_debug.php';
