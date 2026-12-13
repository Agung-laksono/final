<?php

namespace App\Services;

use App\Models\Setting;
use Exception;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

class UpdateService
{
    private $tempZipPath;

    private $extractPath;

    public function __construct()
    {
        $this->tempZipPath = storage_path('app/temp_update.zip');
        $this->extractPath = storage_path('app/temp_update_extracted');
    }

    /**
     * Cek versi terbaru dari GitHub.
     */
    public function checkLatestUpdate($repo, $branch = 'main')
    {
        $timestamp = now()->timestamp;
        $response = Http::withHeaders([
            'User-Agent' => 'ERP-Update-System',
            'Cache-Control' => 'no-cache',
        ])->get("https://api.github.com/repos/{$repo}/commits/{$branch}?t={$timestamp}");

        if ($response->successful()) {
            $data = $response->json();
            $latestSha = $data['sha'] ?? null;

            // Dapatkan SHA terpasang saat ini di aplikasi
            $localSha = Setting::where('key', 'system_current_sha')->value('value');
            if (! $localSha && file_exists(base_path('.git'))) {
                @exec('git rev-parse HEAD', $gitOutput);
                $localSha = $gitOutput[0] ?? null;
            }

            $isUpToDate = ! empty($localSha) && ! empty($latestSha) && (substr($localSha, 0, 7) === substr($latestSha, 0, 7));

            return [
                'status' => 'success',
                'commit_sha' => $latestSha,
                'local_sha' => $localSha,
                'is_up_to_date' => $isUpToDate,
                'commit_message' => $data['commit']['message'] ?? '',
                'date' => $data['commit']['author']['date'] ?? '',
                'url' => $data['html_url'] ?? '',
            ];
        }

        return [
            'status' => 'error',
            'message' => 'Gagal terhubung ke GitHub API. Pastikan repository publik dan nama valid (User/Repo).',
        ];
    }

    /**
     * Tahap 1: Unduh file ZIP dari GitHub
     */
    public function downloadUpdate($repo, $branch = 'main')
    {
        $zipUrl = "https://github.com/{$repo}/archive/refs/heads/{$branch}.zip";

        $response = Http::withHeaders([
            'User-Agent' => 'ERP-Update-System',
        ])->sink($this->tempZipPath)->timeout(300)->get($zipUrl);

        if (! $response->successful()) {
            if (File::exists($this->tempZipPath)) {
                File::delete($this->tempZipPath);
            }
            throw new Exception('Gagal mengunduh file update dari GitHub (HTTP '.$response->status().').');
        }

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
