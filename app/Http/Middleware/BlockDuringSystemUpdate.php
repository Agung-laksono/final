<?php

namespace App\Http\Middleware;

use App\Services\UpdateService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BlockDuringSystemUpdate
{
    /**
     * Tahan permintaan pengguna lain selama admin menjalankan pembaruan sistem
     * (setelah masa hitung mundur berakhir) agar tidak terjadi konflik berkas atau migrasi DB.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('up', 'system-update-status')) {
            return $next($request);
        }

        $updater = app(UpdateService::class);
        $lock = $updater->getActiveUpdateLock();

        // Izinkan seluruh pengguna tetap bekerja selama belum terkunci atau masih dalam fase hitung mundur
        if (! $updater->isLockedForMaintenance($lock)) {
            return $next($request);
        }

        $activeUserId = $lock['user_id'] ?? null;
        if ($activeUserId !== null && $request->user() && (int) $request->user()->getKey() === (int) $activeUserId) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
            return response()->json([
                'message' => 'Sistem sedang menjalani pembaruan terpadu. Mohon tunggu beberapa saat.',
                'updating' => true,
                'target_sha' => $lock['target_sha'] ?? null,
            ], 503)->header('X-System-Updating', '1');
        }

        $targetSha = e((string) ($lock['target_sha'] ?? ''));
        $shaBadge = $targetSha !== '' ? "<span class=\"sha\">Versi target: {$targetSha}</span>" : '';

        $html = <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mode Pemeliharaan — Pembaruan Sistem</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, BlinkMacSystemFont, sans-serif; background: radial-gradient(circle at top, #18181b, #09090b); color: #f4f4f5; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px; }
        .card { max-width: 460px; width: 100%; background: rgba(24, 24, 27, 0.92); border: 1px solid #27272a; border-radius: 20px; padding: 32px 28px; text-align: center; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.6); }
        .icon-wrap { width: 58px; height: 58px; margin: 0 auto 18px; border-radius: 16px; background: rgba(245, 158, 11, 0.14); border: 1px solid rgba(245, 158, 11, 0.3); display: flex; align-items: center; justify-content: center; color: #fbbf24; }
        .spinner { width: 28px; height: 28px; border: 3px solid rgba(251, 191, 36, 0.25); border-top-color: #fbbf24; border-radius: 50%; animation: spin 0.9s linear infinite; }
        @keyframes spin { to { transform: rotate(360deg); } }
        h1 { font-size: 19px; margin: 0 0 8px; font-weight: 700; letter-spacing: -0.01em; }
        p { font-size: 14px; color: #a1a1aa; margin: 0 0 16px; line-height: 1.55; }
        .sha { display: inline-block; font-family: ui-monospace, SFMono-Regular, monospace; font-size: 12px; color: #cbd5e1; background: #27272a; padding: 4px 10px; border-radius: 9999px; margin-bottom: 14px; }
        .status { font-size: 12px; color: #71717a; display: flex; align-items: center; justify-content: center; gap: 6px; }
        .dot { width: 7px; height: 7px; border-radius: 50%; background: #f59e0b; animation: pulse 1.5s ease-in-out infinite; }
        @keyframes pulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.35; } }
    </style>
</head>
<body>
    <div class="card">
        <div class="icon-wrap">
            <div class="spinner"></div>
        </div>
        <h1>Sistem Dalam Mode Pemeliharaan</h1>
        {$shaBadge}
        <p>Administrator sedang menerapkan pembaruan aplikasi dan migrasi database. Halaman ini akan terbuka kembali secara otomatis setelah proses selesai.</p>
        <div class="status">
            <span class="dot"></span>
            <span id="poll-label">Memeriksa status pembaruan...</span>
        </div>
    </div>
    <script>
        (function () {
            const checkStatus = async () => {
                try {
                    const res = await fetch('/system-update-status', { cache: 'no-store' });
                    if (res.ok) {
                        const data = await res.json();
                        if (!data.updating) {
                            const label = document.getElementById('poll-label');
                            if (label) label.textContent = 'Pembaruan selesai! Memuat ulang halaman...';
                            window.location.reload();
                            return;
                        }
                    }
                } catch (e) {}
                setTimeout(checkStatus, 3000);
            };
            setTimeout(checkStatus, 2500);
        })();
    </script>
</body>
</html>
HTML;

        return response($html, 503)
            ->header('Retry-After', '10')
            ->header('X-System-Updating', '1');
    }
}
