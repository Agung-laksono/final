<?php

namespace App\Services;

use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class BackupService
{
    public function __construct(
        private GoogleDriveService $googleDrive,
        private TelegramBackupService $telegram,
    ) {}

    /**
     * List local backups sorted newest first.
     */
    public function listLocalBackups(): array
    {
        if (! Storage::disk('local')->exists('backups')) {
            Storage::disk('local')->makeDirectory('backups');
        }

        return collect(Storage::disk('local')->files('backups'))
            ->filter(fn (string $file) => str_ends_with($file, '.zip') || str_ends_with($file, '.sqlite'))
            ->map(fn (string $file) => [
                'name' => basename($file),
                'path' => $file,
                'size' => round(Storage::disk('local')->size($file) / 1024 / 1024, 2).' MB',
                'date' => Carbon::createFromTimestamp(Storage::disk('local')->lastModified($file))
                    ->timezone('Asia/Jakarta')
                    ->format('Y-m-d H:i:s'),
            ])
            ->sortByDesc('date')
            ->values()
            ->toArray();
    }

    /**
     * Create a local backup (.zip of all .sqlite databases + public storage, or .sqlite fallback)
     * and optionally upload to Google Drive / send to Telegram when enabled & connected.
     */
    public function createBackup(bool $uploadToDrive = true, bool $sendToTelegram = true): array
    {
        if (! Storage::disk('local')->exists('backups')) {
            Storage::disk('local')->makeDirectory('backups');
        }

        $appName = (string) (Setting::get('pwa_name', 'Aplikasi') ?: 'Aplikasi');
        $safeAppName = Str::slug($appName) ?: 'aplikasi';
        $timestamp = now()->format('Y-m-d_H-i-s');

        if (! class_exists(ZipArchive::class)) {
            $dbPath = database_path('database.sqlite');
            if (! file_exists($dbPath)) {
                throw new RuntimeException('File database utama tidak ditemukan!');
            }

            $backupName = "backups/{$safeAppName}-backup-{$timestamp}.sqlite";
            Storage::disk('local')->put($backupName, file_get_contents($dbPath));
            $backupPath = Storage::disk('local')->path($backupName);

            $result = [
                'name' => basename($backupName),
                'relative_path' => $backupName,
                'path' => $backupPath,
                'warning' => 'Ekstensi ZipArchive PHP tidak aktif! Hanya Database yang diamankan, tanpa gambar.',
                'drive_uploaded' => false,
                'drive_error' => null,
                'telegram_sent' => false,
                'telegram_files' => 0,
                'telegram_error' => null,
            ];

            return $this->dispatchCloudTargets($result, $uploadToDrive, $sendToTelegram);
        }

        $backupName = "backups/{$safeAppName}-backup-{$timestamp}.zip";
        $backupPath = Storage::disk('local')->path($backupName);

        $zip = new ZipArchive;
        if ($zip->open($backupPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat arsip ZIP!');
        }

        // Include every .sqlite database file in database/
        foreach (File::files(database_path()) as $file) {
            if ($file->getExtension() === 'sqlite') {
                $zip->addFile($file->getPathname(), $file->getFilename());
            }
        }

        // Include public uploaded files/images
        $publicStoragePath = storage_path('app/public');
        if (is_dir($publicStoragePath)) {
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($publicStoragePath, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::LEAVES_ONLY
            );

            foreach ($files as $file) {
                if (! $file->isDir()) {
                    $filePath = $file->getRealPath();
                    if ($filePath !== false) {
                        $relativePath = 'public/'.substr($filePath, strlen($publicStoragePath) + 1);
                        $zip->addFile($filePath, str_replace('\\', '/', $relativePath));
                    }
                }
            }
        }

        $zip->close();

        $result = [
            'name' => basename($backupName),
            'relative_path' => $backupName,
            'path' => $backupPath,
            'warning' => null,
            'drive_uploaded' => false,
            'drive_error' => null,
            'telegram_sent' => false,
            'telegram_files' => 0,
            'telegram_error' => null,
        ];

        return $this->dispatchCloudTargets($result, $uploadToDrive, $sendToTelegram);
    }

    /**
     * Restore databases and public storage files from a local backup archive.
     */
    public function restoreFromLocal(string $filename): void
    {
        $safeName = basename($filename);
        if ($safeName === '' || ! Storage::disk('local')->exists('backups/'.$safeName)) {
            throw new RuntimeException('File backup lokal tidak ditemukan.');
        }

        $backupPath = Storage::disk('local')->path('backups/'.$safeName);

        if (str_ends_with($safeName, '.sqlite')) {
            copy($backupPath, database_path('database.sqlite'));

            return;
        }

        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi ZipArchive PHP tidak aktif, gagal me-restore arsip ZIP.');
        }

        $zip = new ZipArchive;
        if ($zip->open($backupPath) !== true) {
            throw new RuntimeException('Gagal membuka file backup ZIP.');
        }

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->getNameIndex($i);
                if (! is_string($entry) || str_contains($entry, '..')) {
                    continue;
                }

                if (str_ends_with($entry, '.sqlite') && ! str_contains($entry, '/')) {
                    $zip->extractTo(database_path(), $entry);
                } elseif (str_starts_with($entry, 'public/')) {
                    $zip->extractTo(storage_path('app'), $entry);
                }
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * Delete local backups (and optionally remote Drive backups) older than retention days.
     */
    public function cleanOldBackups(int $retentionDays, bool $cleanRemoteDrive = false): array
    {
        $threshold = Carbon::now()->subDays(max(1, $retentionDays));
        $localDeleted = 0;

        foreach (Storage::disk('local')->files('backups') as $file) {
            if (! str_ends_with($file, '.zip') && ! str_ends_with($file, '.sqlite')) {
                continue;
            }

            $lastModified = Carbon::createFromTimestamp(Storage::disk('local')->lastModified($file));
            if ($lastModified->lessThan($threshold)) {
                Storage::disk('local')->delete($file);
                $localDeleted++;
            }
        }

        $driveDeleted = $cleanRemoteDrive ? $this->googleDrive->cleanOldBackups($retentionDays) : 0;

        return [
            'local_deleted' => $localDeleted,
            'drive_deleted' => $driveDeleted,
        ];
    }

    private function dispatchCloudTargets(array $result, bool $uploadToDrive, bool $sendToTelegram): array
    {
        if ($uploadToDrive && $this->googleDrive->isEnabled() && $this->googleDrive->isConnected()) {
            try {
                $this->googleDrive->uploadFile($result['path'], $result['name']);
                $result['drive_uploaded'] = true;
            } catch (\Throwable $e) {
                Log::error('Gagal upload backup ke Google Drive: '.$e->getMessage());
                $result['drive_error'] = $e->getMessage();
            }
        }

        if ($sendToTelegram && $this->telegram->isEnabled() && $this->telegram->isConfigured()) {
            try {
                $tgResult = $this->telegram->sendBackup($result['path']);
                $result['telegram_sent'] = true;
                $result['telegram_files'] = $tgResult['sent_files'] ?? 1;
            } catch (\Throwable $e) {
                Log::error('Gagal mengirim backup ke Telegram: '.$e->getMessage());
                $result['telegram_error'] = $e->getMessage();
            }
        }

        return $result;
    }
}
