<?php

namespace App\Services;

use App\Events\SystemUpdateLockChanged;
use App\Models\Setting;
use Exception;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use ZipArchive;

class UpdateService
{
    public const UPDATE_LOCK_CACHE_KEY = 'system_updating_lock';

    public const UPDATE_LOCK_FILE = 'framework/system_updating.lock';

    private $tempZipPath;

    private $extractPath;

    public function __construct()
    {
        $this->tempZipPath = storage_path('app/temp_update.zip');
        $this->extractPath = storage_path('app/temp_update_extracted');
    }

    /**
     * Ambil SHA commit yang sedang terpasang di server.
     */
    public function getLocalSha(): ?string
    {
        $localSha = Setting::where('key', 'system_current_sha')->value('value');
        if (! $localSha && file_exists(base_path('.git'))) {
            @exec('git rev-parse HEAD', $gitOutput);
            $localSha = $gitOutput[0] ?? null;
        }

        return $localSha ?: null;
    }

    /**
     * Cek 2–4 commit terbaru dari GitHub pada branch terpilih.
     */
    public function checkLatestUpdate($repo, $branch = 'main', int $limit = 4)
    {
        $limit = max(2, min(4, $limit));
        $timestamp = now()->timestamp;
        $response = Http::withHeaders([
            'User-Agent' => 'ERP-Update-System',
            'Cache-Control' => 'no-cache',
        ])->get("https://api.github.com/repos/{$repo}/commits", [
            'sha' => $branch,
            'per_page' => $limit,
            't' => $timestamp,
        ]);

        if ($response->successful()) {
            $items = $response->json();
            if (! is_array($items) || empty($items)) {
                return [
                    'status' => 'error',
                    'message' => 'Daftar commit tidak ditemukan pada branch tersebut.',
                ];
            }

            // Jika API mengembalikan single object (assoc array), bungkus jadi list
            if (isset($items['sha'])) {
                $items = [$items];
            }

            $localSha = $this->getLocalSha();
            $commits = collect($items)->take($limit)->map(function ($item) use ($localSha) {
                $sha = (string) ($item['sha'] ?? '');
                $fullMessage = trim((string) ($item['commit']['message'] ?? ''));
                $title = Str::of($fullMessage)->before("\n")->limit(110)->toString();

                return [
                    'sha' => $sha,
                    'short_sha' => substr($sha, 0, 7),
                    'title' => $title !== '' ? $title : 'Tanpa pesan commit',
                    'message' => $fullMessage,
                    'author' => $item['commit']['author']['name'] ?? ($item['author']['login'] ?? 'Developer'),
                    'date' => $item['commit']['author']['date'] ?? '',
                    'url' => $item['html_url'] ?? '',
                    'is_installed' => ! empty($localSha) && ! empty($sha) && substr($localSha, 0, 7) === substr($sha, 0, 7),
                ];
            })->values()->all();

            $latest = $commits[0];
            $isUpToDate = $latest['is_installed'];

            return [
                'status' => 'success',
                'commit_sha' => $latest['sha'],
                'local_sha' => $localSha,
                'is_up_to_date' => $isUpToDate,
                'commit_message' => $latest['message'],
                'date' => $latest['date'],
                'url' => $latest['url'],
                'commits' => $commits,
            ];
        }

        return [
            'status' => 'error',
            'message' => 'Gagal terhubung ke GitHub API. Pastikan repository publik dan nama valid (User/Repo).',
        ];
    }

    /**
     * Tentukan URL arsip ZIP GitHub (commit SHA spesifik atau HEAD branch).
     */
    public function resolveDownloadUrl(string $repo, string $branch = 'main', ?string $commitSha = null): string
    {
        if (is_string($commitSha) && preg_match('/^[a-f0-9]{7,40}$/i', trim($commitSha))) {
            return "https://github.com/{$repo}/archive/".trim($commitSha).'.zip';
        }

        return "https://github.com/{$repo}/archive/refs/heads/{$branch}.zip";
    }

    /**
     * Cek kesiapan sistem sebelum menimpa berkas atau menjalankan migrasi.
     */
    public function runPreflightChecks(): void
    {
        if (! class_exists(ZipArchive::class)) {
            throw new Exception('Ekstensi PHP ZipArchive tidak aktif di server.');
        }

        $pathsToVerify = [
            'Root Aplikasi' => base_path(),
            'Folder Public' => public_path(),
            'Folder Storage' => storage_path('app'),
        ];

        foreach ($this->resolveExternalPublicPaths() as $extPath) {
            $pathsToVerify['Document Root Hosting ('.$extPath.')'] = $extPath;
        }

        foreach ($pathsToVerify as $label => $path) {
            if (! is_writable($path)) {
                throw new Exception("Izin tulis ditolak pada {$label}: {$path}");
            }
        }
    }

    public static function getLockFilePath(): string
    {
        return storage_path(self::UPDATE_LOCK_FILE);
    }

    /**
     * Mulai masa hitung mundur (grace period) sebelum maintenance mode terkunci.
     *
     * @return array<string, mixed>
     */
    public function startUpdateCountdown(?int $userId, int $graceSeconds = 30, ?string $targetSha = null, ?string $branch = null): array
    {
        $graceSeconds = max(0, min(120, $graceSeconds));
        if ($graceSeconds === 0) {
            return $this->acquireUpdateLock($userId, $targetSha, $branch);
        }

        $now = now();
        $lockAt = $now->copy()->addSeconds($graceSeconds);

        $payload = [
            'phase' => 'countdown',
            'user_id' => $userId,
            'target_sha' => $targetSha ? substr($targetSha, 0, 7) : null,
            'branch' => $branch,
            'grace_seconds' => $graceSeconds,
            'started_at' => $now->toIso8601String(),
            'lock_at' => $lockAt->toIso8601String(),
            'expires_at' => $lockAt->copy()->addSeconds(120)->toIso8601String(),
        ];

        $this->writeLockFile($payload);
        $publicPayload = $this->getPublicStatusPayload();
        SystemUpdateLockChanged::safeDispatch($publicPayload);

        return $publicPayload;
    }

    /**
     * Aktifkan kunci maintenance penuh saat pembaruan berjalan.
     *
     * @return array<string, mixed>
     */
    public function acquireUpdateLock(?int $userId, ?string $targetSha = null, ?string $branch = null): array
    {
        $now = now();
        $payload = [
            'phase' => 'updating',
            'user_id' => $userId,
            'target_sha' => $targetSha ? substr($targetSha, 0, 7) : null,
            'branch' => $branch,
            'grace_seconds' => 0,
            'started_at' => $now->toIso8601String(),
            'lock_at' => $now->toIso8601String(),
            'expires_at' => $now->copy()->addMinutes(5)->toIso8601String(),
        ];

        $this->writeLockFile($payload);
        $publicPayload = $this->getPublicStatusPayload();
        SystemUpdateLockChanged::safeDispatch($publicPayload);

        return $publicPayload;
    }

    /**
     * Promosikan fase countdown menjadi updating penuh (dipanggil saat waktu habis atau skip).
     *
     * @return array<string, mixed>
     */
    public function promoteCountdownToUpdating(?int $userId = null): array
    {
        $current = $this->readRawLockFile();
        if (! is_array($current)) {
            return $this->acquireUpdateLock($userId);
        }

        $now = now();
        $current['phase'] = 'updating';
        $current['grace_seconds'] = 0;
        $current['user_id'] = $current['user_id'] ?? $userId;
        $current['lock_at'] = $now->toIso8601String();
        $current['expires_at'] = $now->copy()->addMinutes(5)->toIso8601String();

        $this->writeLockFile($current);
        $publicPayload = $this->getPublicStatusPayload();
        SystemUpdateLockChanged::safeDispatch($publicPayload);

        return $publicPayload;
    }

    public function releaseUpdateLock(): void
    {
        $path = self::getLockFilePath();
        if (File::exists($path)) {
            File::delete($path);
        }
        Cache::forget(self::UPDATE_LOCK_CACHE_KEY);

        SystemUpdateLockChanged::safeDispatch($this->getPublicStatusPayload());
    }

    public function getActiveUpdateLock(): ?array
    {
        $lock = $this->readRawLockFile();
        if (! is_array($lock)) {
            return null;
        }

        $nowTs = now()->timestamp;
        $expiresTs = isset($lock['expires_at']) ? strtotime((string) $lock['expires_at']) : false;
        if ($expiresTs !== false && $nowTs > $expiresTs) {
            $this->releaseUpdateLockQuietly();

            return null;
        }

        $lockAtTs = isset($lock['lock_at']) ? strtotime((string) $lock['lock_at']) : false;
        if (($lock['phase'] ?? 'updating') === 'countdown' && $lockAtTs !== false && $nowTs >= $lockAtTs) {
            $lock['phase'] = 'updating';
        }

        return $lock;
    }

    public function isLockedForMaintenance(?array $lock = null): bool
    {
        $lock ??= $this->getActiveUpdateLock();

        return is_array($lock) && ($lock['phase'] ?? 'updating') === 'updating';
    }

    /**
     * Payload ringkas & aman untuk polling /system-update-status dan Echo broadcast.
     *
     * @return array<string, mixed>
     */
    public function getPublicStatusPayload(): array
    {
        $lock = $this->getActiveUpdateLock();
        if (! is_array($lock)) {
            return [
                'active' => false,
                'phase' => 'idle',
                'updating' => false,
                'remaining_seconds' => 0,
                'lock_at' => null,
                'target_sha' => null,
                'branch' => null,
                'user_id' => null,
            ];
        }

        $phase = (string) ($lock['phase'] ?? 'updating');
        $lockAtTs = isset($lock['lock_at']) ? strtotime((string) $lock['lock_at']) : false;
        $remaining = ($phase === 'countdown' && $lockAtTs !== false)
            ? max(0, $lockAtTs - now()->timestamp)
            : 0;

        if ($phase === 'countdown' && $remaining === 0) {
            $phase = 'updating';
        }

        return [
            'active' => true,
            'phase' => $phase,
            'updating' => $phase === 'updating',
            'remaining_seconds' => $remaining,
            'lock_at' => $lock['lock_at'] ?? null,
            'target_sha' => $lock['target_sha'] ?? null,
            'branch' => $lock['branch'] ?? null,
            'user_id' => $lock['user_id'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function writeLockFile(array $payload): void
    {
        $path = self::getLockFilePath();
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        Cache::put(self::UPDATE_LOCK_CACHE_KEY, $payload, now()->addMinutes(5));
    }

    private function readRawLockFile(): ?array
    {
        $path = self::getLockFilePath();
        if (! is_file($path)) {
            return null;
        }

        $raw = @file_get_contents($path);
        if (! is_string($raw) || $raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }

    private function releaseUpdateLockQuietly(): void
    {
        $path = self::getLockFilePath();
        if (File::exists($path)) {
            File::delete($path);
        }
        Cache::forget(self::UPDATE_LOCK_CACHE_KEY);
    }

    public function recordUpdateHistory(?string $fromSha, ?string $toSha, string $branch, string $status, ?string $note = null, ?int $actorId = null): void
    {
        $raw = Setting::where('key', 'system_update_history')->value('value');
        $history = is_string($raw) ? (json_decode($raw, true) ?: []) : [];

        array_unshift($history, [
            'from_sha' => $fromSha ? substr($fromSha, 0, 7) : null,
            'to_sha' => $toSha ? substr($toSha, 0, 7) : null,
            'branch' => $branch,
            'status' => $status,
            'note' => $note,
            'actor_id' => $actorId,
            'at' => now()->toIso8601String(),
        ]);

        Setting::updateOrCreate(
            ['key' => 'system_update_history'],
            ['value' => json_encode(array_slice($history, 0, 5))]
        );
    }

    /**
     * Tahap 1: Unduh file ZIP dari GitHub (mendukung commit spesifik maupun branch HEAD)
     */
    public function downloadUpdate($repo, $branch = 'main', ?string $commitSha = null)
    {
        $zipUrl = $this->resolveDownloadUrl((string) $repo, (string) $branch, $commitSha);

        $response = Http::withHeaders([
            'User-Agent' => 'ERP-Update-System',
        ])->sink($this->tempZipPath)->timeout(300)->get($zipUrl);

        if (! $response->successful()) {
            if (File::exists($this->tempZipPath)) {
                File::delete($this->tempZipPath);
            }
            throw new Exception('Gagal mengunduh file update dari GitHub (HTTP '.$response->status().').');
        }

        if (! File::exists($this->tempZipPath) || File::size($this->tempZipPath) < 100) {
            if (File::exists($this->tempZipPath)) {
                File::delete($this->tempZipPath);
            }
            throw new Exception('Berkas ZIP pembaruan kosong atau rusak.');
        }

        $zip = new ZipArchive;
        if ($zip->open($this->tempZipPath) !== true) {
            File::delete($this->tempZipPath);
            throw new Exception('Berkas ZIP pembaruan tidak valid atau korup.');
        }
        $zip->close();

        return true;
    }

    /**
     * Tahap 2: Ekstrak dan timpa file kode
     */
    public function extractAndApplyUpdate()
    {
        if (! File::exists($this->tempZipPath)) {
            throw new Exception('File ZIP update tidak ditemukan.');
        }

        $zip = new ZipArchive;
        if ($zip->open($this->tempZipPath) !== true) {
            throw new Exception('Gagal membuka file ZIP pembaruan.');
        }

        if (File::exists($this->extractPath)) {
            File::deleteDirectory($this->extractPath);
        }

        $zip->extractTo($this->extractPath);
        $zip->close();

        $extractedFolders = File::directories($this->extractPath);
        if (count($extractedFolders) === 0) {
            throw new Exception('Struktur file ZIP tidak valid.');
        }

        $sourcePath = $extractedFolders[0];
        $this->copyDirectoryAndReplace($sourcePath, base_path());

        $sourcePublicPath = $sourcePath.'/public';
        if (File::isDirectory($sourcePublicPath)) {
            $this->syncPublicAssetsToExternalWebRoots($sourcePublicPath);
        }

        // Bersihkan direktori temporary
        File::deleteDirectory($this->extractPath);
        File::delete($this->tempZipPath);

        return true;
    }

    /**
     * Tahap 3: Migrasi database, bersihkan cache, dan simpan SHA commit aktif
     */
    public function finalizeUpdate($commitSha = null)
    {
        // Clear caches
        Artisan::call('optimize:clear');
        Artisan::call('permission:cache-reset');

        // Migrate database (force untuk production)
        Artisan::call('migrate', ['--force' => true]);

        // Eksekusi seeder aman khusus sistem (Akses Role/Permission, Menu Navigasi, & Setting default - TANPA DATA DUMMY)
        try {
            Artisan::call('db:seed', ['--force' => true, '--class' => 'Database\\Seeders\\SystemUpdateSeeder']);
        } catch (Exception $e) {
            // Log/abaikan jika terjadi kendala minor seeder
        }

        // Ekstrak asset build jika ada asset.zip di public/build (fallback kompatibilitas lama)
        $assetZip = public_path('build/asset.zip');
        if (File::exists($assetZip)) {
            $zip = new ZipArchive;
            if ($zip->open($assetZip) === true) {
                $zip->extractTo(public_path('build'));
                $zip->close();
                File::delete($assetZip);

                $this->syncBuildDirectoryToExternalWebRoots(public_path('build'));
            }
        }

        // Pastikan file hot Vite dev server tidak tertinggal di environment non-testing
        if (! app()->runningUnitTests()) {
            $localHot = public_path('hot');
            if (File::exists($localHot)) {
                File::delete($localHot);
            }
        }

        foreach ($this->resolveExternalPublicPaths() as $externalPublicPath) {
            $externalHot = $externalPublicPath.'/hot';
            if (File::exists($externalHot)) {
                File::delete($externalHot);
            }
        }

        // Simpan SHA commit terpasang ke tabel Settings
        if ($commitSha) {
            Setting::updateOrCreate(
                ['key' => 'system_current_sha'],
                ['value' => $commitSha]
            );
        }

        return true;
    }

    /**
     * Melakukan proses update sekaligus (Full)
     */
    public function performUpdate($repo, $branch = 'main')
    {
        try {
            $this->downloadUpdate($repo, $branch);
            $this->extractAndApplyUpdate();
            $this->finalizeUpdate();

            return ['status' => 'success', 'message' => 'Sistem berhasil diperbarui!'];
        } catch (Exception $e) {
            if (File::exists($this->tempZipPath)) {
                File::delete($this->tempZipPath);
            }
            if (File::exists($this->extractPath)) {
                File::deleteDirectory($this->extractPath);
            }

            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * Copy dan replace direktori secara rekursif
     */
    private function copyDirectoryAndReplace($source, $destination)
    {
        if (! File::exists($destination)) {
            File::makeDirectory($destination, 0755, true);
        }

        $items = new \FilesystemIterator($source, \FilesystemIterator::SKIP_DOTS);

        foreach ($items as $item) {
            $basename = $item->getBasename();
            $target = $destination.'/'.$basename;

            // Khusus untuk direktori 'public' di root aplikasi, arahkan ke public_path()
            if ($basename === 'public' && $destination === base_path()) {
                $target = public_path();
            }

            // Ganti isi folder build secara bersih agar file CSS/JS hash lama tidak menumpuk
            if ($item->isDir() && $basename === 'build' && realpath($destination) === realpath(public_path())) {
                if (File::isDirectory($target)) {
                    File::cleanDirectory($target);
                }
            }

            if ($item->isDir()) {
                $this->copyDirectoryAndReplace($item->getPathname(), $target);
            } else {
                if (in_array($basename, ['.env', '.env.example'])) {
                    continue;
                }
                File::copy($item->getPathname(), $target);
            }
        }
    }

    /**
     * Deteksi path document root hosting eksternal (misal public_html atau subdomain cPanel)
     * yang berbeda dari public_path() milik Laravel.
     */
    public function resolveExternalPublicPaths(): array
    {
        $laravelPublicReal = realpath(public_path()) ?: rtrim(public_path(), '/\\');
        $candidates = [];

        $configuredPath = Setting::where('key', 'system_public_path')->value('value');
        if (is_string($configuredPath) && trim($configuredPath) !== '') {
            $candidates[] = trim($configuredPath);
        }

        $docRoot = $_SERVER['DOCUMENT_ROOT'] ?? null;
        if (is_string($docRoot) && trim($docRoot) !== '' && is_dir($docRoot)) {
            if (file_exists($docRoot.'/index.php') || is_dir($docRoot.'/build')) {
                $candidates[] = $docRoot;
            }
        }

        $siblingPublicHtml = dirname(base_path()).'/public_html';
        if (is_dir($siblingPublicHtml) && (file_exists($siblingPublicHtml.'/index.php') || is_dir($siblingPublicHtml.'/build'))) {
            $candidates[] = $siblingPublicHtml;
        }

        $resolved = [];
        foreach ($candidates as $path) {
            $real = realpath($path);
            if ($real && is_dir($real) && $real !== $laravelPublicReal) {
                $resolved[$real] = $real;
            }
        }

        return array_values($resolved);
    }

    /**
     * Sinkronkan aset web dari folder public paket update ke document root eksternal (public_html/cPanel)
     * tanpa menimpa index.php, .htaccess, atau symlink storage yang dikustomisasi hosting.
     */
    public function syncPublicAssetsToExternalWebRoots(string $sourcePublicPath): void
    {
        if (! File::isDirectory($sourcePublicPath)) {
            return;
        }

        $skipRootEntries = ['index.php', '.htaccess', 'hot', 'storage', '.DS_Store'];

        foreach ($this->resolveExternalPublicPaths() as $webRoot) {
            $sourceBuild = $sourcePublicPath.'/build';
            if (File::isDirectory($sourceBuild)) {
                $this->replaceDirectoryContents($sourceBuild, $webRoot.'/build');
            }

            $hotFile = $webRoot.'/hot';
            if (File::exists($hotFile)) {
                File::delete($hotFile);
            }

            $items = new \FilesystemIterator($sourcePublicPath, \FilesystemIterator::SKIP_DOTS);
            foreach ($items as $item) {
                $name = $item->getBasename();
                if ($name === 'build' || in_array($name, $skipRootEntries, true)) {
                    continue;
                }

                $target = $webRoot.'/'.$name;
                if ($item->isDir()) {
                    $this->copyDirectoryAndReplace($item->getPathname(), $target);
                } else {
                    File::copy($item->getPathname(), $target);
                }
            }
        }
    }

    private function syncBuildDirectoryToExternalWebRoots(string $sourceBuildPath): void
    {
        if (! File::isDirectory($sourceBuildPath)) {
            return;
        }

        foreach ($this->resolveExternalPublicPaths() as $webRoot) {
            $this->replaceDirectoryContents($sourceBuildPath, $webRoot.'/build');
        }
    }

    private function replaceDirectoryContents(string $source, string $destination): void
    {
        if (File::isDirectory($destination)) {
            File::cleanDirectory($destination);
        } else {
            File::makeDirectory($destination, 0755, true);
        }

        $this->copyDirectoryAndReplace($source, $destination);
    }
}
