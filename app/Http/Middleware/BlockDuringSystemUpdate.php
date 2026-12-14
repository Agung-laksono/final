<?php

namespace App\Http\Middleware;

use App\Services\UpdateService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class BlockDuringSystemUpdate
{
    /**
     * Tahan permintaan pengguna lain selama admin menjalankan pembaruan sistem
     * agar tidak terjadi konflik file atau migrasi database.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $lock = Cache::get(UpdateService::UPDATE_LOCK_CACHE_KEY);

        if (! is_array($lock)) {
            return $next($request);
        }

        if ($request->is('up')) {
            return $next($request);
        }

        $activeUserId = $lock['user_id'] ?? null;
        if ($activeUserId !== null && $request->user() && (int) $request->user()->getKey() === (int) $activeUserId) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
            return response()->json([
                'message' => 'Sistem sedang menjalani pembaruan terpadu. Mohon tunggu beberapa saat.',
            ], 503);
        }

        $html = <<<'HTML'
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="refresh" content="8">
    <title>Pembaruan Sistem Berlangsung</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, sans-serif; background: #09090b; color: #f4f4f5; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px; }
        .card { max-width: 440px; width: 100%; background: #18181b; border: 1px solid #27272a; border-radius: 16px; padding: 28px; text-align: center; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5); }
        .spinner { width: 42px; height: 42px; border: 3px solid #27272a; border-top-color: #38bdf8; border-radius: 50%; margin: 0 auto 18px; animation: spin 0.9s linear infinite; }
        @keyframes spin { to { transform: rotate(360deg); } }
        h1 { font-size: 18px; margin: 0 0 8px; font-weight: 700; }
        p { font-size: 14px; color: #a1a1aa; margin: 0; line-height: 1.5; }
    </style>
</head>
<body>
    <div class="card">
        <div class="spinner"></div>
        <h1>Sistem Sedang Diperbarui</h1>
        <p>Administrator sedang melakukan pembaruan aplikasi dan database. Halaman ini akan dimuat ulang otomatis dalam beberapa detik.</p>
    </div>
</body>
</html>
HTML;

        return response($html, 503)->header('Retry-After', '10');
    }
}
