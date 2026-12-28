<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class TelegramBackupService
{
    public const MODE_ALL = 'all';

    public const MODE_DATABASE_ONLY = 'database_only';

    /**
     * Telegram Bot API upload limit is 50 MB; keep parts comfortably below it.
     */
    public const MAX_PART_BYTES = 45 * 1024 * 1024;

    public function isEnabled(): bool
    {
        return Setting::get('telegram_backup_enabled', 'false') === 'true';
    }

    public function getBotToken(): string
    {
        return trim((string) Setting::get('telegram_bot_token', ''));
    }

    public function getChatIdRaw(): string
    {
        return trim((string) Setting::get('telegram_chat_id', ''));
    }

    /**
     * @return array<int, string>
     */
    public function getChatIds(): array
    {
        $raw = $this->getChatIdRaw();
        if ($raw === '') {
            return [];
        }

        return collect(explode(',', $raw))
            ->map(fn (string $id) => trim($id))
            ->filter(fn (string $id) => $id !== '')
            ->unique()
            ->values()
            ->all();
    }

    public function getBackupMode(): string
    {
        $mode = (string) Setting::get('telegram_backup_mode', self::MODE_ALL);

        return in_array($mode, [self::MODE_ALL, self::MODE_DATABASE_ONLY], true)
            ? $mode
            : self::MODE_ALL;
    }

    public function isConfigured(): bool
    {
        return $this->getBotToken() !== '' && count($this->getChatIds()) > 0;
    }

    /**
     * Inspect recent bot updates so admins can pick a Chat/Group ID with one click.
     *
     * @return array<int, array{id: string, title: string, type: string, username: string}>
     */
    public function detectRecentChats(?string $token = null): array
    {
        $botToken = trim((string) ($token ?? $this->getBotToken()));
        if ($botToken === '') {
            throw new RuntimeException('Bot Token Telegram harus diisi terlebih dahulu.');
        }

        $response = Http::timeout(15)->get("https://api.telegram.org/bot{$botToken}/getUpdates", [
            'limit' => 30,
        ]);

        if (! $response->successful() || ! $response->json('ok')) {
            $desc = $response->json('description') ?? 'Bot Token tidak valid atau gagal terhubung ke Telegram.';
            throw new RuntimeException('Gagal membaca chat Telegram: '.$desc);
        }

        $chats = [];
        foreach ($response->json('result', []) as $update) {
            $chat = $update['message']['chat']
                ?? $update['edited_message']['chat']
                ?? $update['channel_post']['chat']
                ?? $update['my_chat_member']['chat']
                ?? null;

            if (! is_array($chat) || ! isset($chat['id'])) {
                continue;
            }

            $id = (string) $chat['id'];
            $title = trim((string) ($chat['title'] ?? trim(($chat['first_name'] ?? '').' '.($chat['last_name'] ?? ''))));
            $chats[$id] = [
                'id' => $id,
                'title' => $title !== '' ? $title : 'Chat '.$id,
                'type' => (string) ($chat['type'] ?? 'private'),
                'username' => (string) ($chat['username'] ?? ''),
            ];
        }

        return array_values($chats);
    }

    /**
     * Verify Bot Token via getMe and send a test message to all configured Chat IDs.
     *
     * @return array{status: string, message: string}
     */
    public function testConnection(?string $token = null, ?string $chatIdRaw = null): array
    {
        $botToken = trim((string) ($token ?? $this->getBotToken()));
        $chatIds = $chatIdRaw !== null
            ? collect(explode(',', $chatIdRaw))->map(fn ($id) => trim($id))->filter()->unique()->values()->all()
            : $this->getChatIds();

        if ($botToken === '') {
            return ['status' => 'error', 'message' => 'Bot Token Telegram belum diisi!'];
        }
        if (empty($chatIds)) {
            return ['status' => 'error', 'message' => 'Chat ID Telegram belum diisi! Kirim pesan ke bot lalu klik "Deteksi Chat ID".'];
        }

        $meResponse = Http::timeout(15)->get("https://api.telegram.org/bot{$botToken}/getMe");
        if (! $meResponse->successful() || ! $meResponse->json('ok')) {
            $desc = $meResponse->json('description') ?? 'Token tidak valid.';

            return ['status' => 'error', 'message' => 'Token Bot Telegram gagal diverifikasi: '.$desc];
        }

        $botUsername = $meResponse->json('result.username') ?? 'bot';
        $appName = (string) (Setting::get('pwa_name', config('app.name', 'Aplikasi')) ?: 'Aplikasi');
        $text = "✅ Koneksi Backup Telegram *{$appName}* berhasil!\nBot: @{$botUsername}\nWaktu: ".now()->timezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB';

        foreach ($chatIds as $chatId) {
            $sendRes = Http::timeout(15)->post("https://api.telegram.org/bot{$botToken}/sendMessage", [
                'chat_id' => $chatId,
                'text' => $text,
                'parse_mode' => 'Markdown',
            ]);

            if (! $sendRes->successful() || ! $sendRes->json('ok')) {
                $desc = $sendRes->json('description') ?? 'Gagal mengirim pesan.';

                return ['status' => 'error', 'message' => "Gagal mengirim ke Chat ID {$chatId}: {$desc}"];
            }
        }

        return [
            'status' => 'success',
            'message' => "Koneksi Telegram (@{$botUsername}) BERHASIL! Pesan uji coba terkirim ke ".count($chatIds).' tujuan.',
        ];
    }

    /**
     * Send backup archive (database + images) to Telegram, automatically splitting if > 45 MB.
     *
     * @return array{sent_files: int, mode: string, warnings: array<int, string>}
     */
    public function sendBackup(string $localBackupPath, ?string $modeOverride = null): array
    {
        if (! file_exists($localBackupPath)) {
            throw new RuntimeException('File backup lokal tidak ditemukan.');
        }

        $botToken = $this->getBotToken();
        $chatIds = $this->getChatIds();
        if ($botToken === '' || empty($chatIds)) {
            throw new RuntimeException('Bot Token atau Chat ID Telegram belum dikonfigurasi.');
        }

        $mode = $modeOverride ?? $this->getBackupMode();
        $appName = (string) (Setting::get('pwa_name', config('app.name', 'Aplikasi')) ?: 'Aplikasi');
        $safeAppName = Str::slug($appName) ?: 'aplikasi';
        $timestamp = now()->timezone('Asia/Jakarta')->format('Y-m-d_H-i-s');
        $humanTime = now()->timezone('Asia/Jakarta')->format('d M Y H:i').' WIB';

        $tempFiles = [];
        $warnings = [];

        try {
            $filesToSend = [];

            if ($mode === self::MODE_DATABASE_ONLY) {
                $dbArchive = $this->createDatabaseOnlyArchive($safeAppName, $timestamp);
                $tempFiles[] = $dbArchive;
                $sizeMb = round(filesize($dbArchive) / 1024 / 1024, 2);
                $filesToSend[] = [
                    'path' => $dbArchive,
                    'caption' => "🗄️ Backup Database {$appName}\n📅 {$humanTime}\n💾 {$sizeMb} MB",
                ];
            } elseif (filesize($localBackupPath) <= self::MAX_PART_BYTES) {
                $sizeMb = round(filesize($localBackupPath) / 1024 / 1024, 2);
                $filesToSend[] = [
                    'path' => $localBackupPath,
                    'caption' => "📦 Backup Lengkap (DB & Gambar) {$appName}\n📅 {$humanTime}\n💾 {$sizeMb} MB",
                ];
            } else {
                // Full backup exceeds Telegram's 50 MB limit: send DB first, then split images into <= 45 MB parts.
                $dbArchive = $this->createDatabaseOnlyArchive($safeAppName, $timestamp);
                $tempFiles[] = $dbArchive;
                $dbSizeMb = round(filesize($dbArchive) / 1024 / 1024, 2);
                $filesToSend[] = [
                    'path' => $dbArchive,
                    'caption' => "🗄️ [1/Database] {$appName}\n📅 {$humanTime}\n💾 {$dbSizeMb} MB",
                ];

                $splitImages = $this->createSplitImageArchives($safeAppName, $timestamp, $warnings);
                $totalParts = count($splitImages);
                foreach ($splitImages as $index => $partPath) {
                    $tempFiles[] = $partPath;
                    $partNum = $index + 1;
                    $partSizeMb = round(filesize($partPath) / 1024 / 1024, 2);
                    $filesToSend[] = [
                        'path' => $partPath,
                        'caption' => "🖼️ [Gambar Part {$partNum}/{$totalParts}] {$appName}\n📅 {$humanTime}\n💾 {$partSizeMb} MB",
                    ];
                }
            }

            $sentCount = 0;
            foreach ($chatIds as $chatId) {
                foreach ($filesToSend as $item) {
                    $this->sendDocument($botToken, $chatId, $item['path'], $item['caption']);
                    $sentCount++;
                }
            }

            return [
                'sent_files' => count($filesToSend),
                'deliveries' => $sentCount,
                'mode' => $mode,
                'warnings' => $warnings,
            ];
        } finally {
            foreach ($tempFiles as $tempFile) {
                if (is_string($tempFile) && file_exists($tempFile)) {
                    @unlink($tempFile);
                }
            }
        }
    }

    public function sendDocument(string $token, string $chatId, string $filePath, string $caption = ''): void
    {
        $handle = fopen($filePath, 'rb');
        if (! is_resource($handle)) {
            throw new RuntimeException('Gagal membuka file backup untuk dikirim ke Telegram.');
        }

        try {
            $response = Http::timeout(120)
                ->attach('document', $handle, basename($filePath))
                ->post("https://api.telegram.org/bot{$token}/sendDocument", [
                    'chat_id' => $chatId,
                    'caption' => $caption,
                ]);

            if (! $response->successful() || ! $response->json('ok')) {
                $desc = $response->json('description') ?? ('HTTP '.$response->status());
                throw new RuntimeException("Telegram menolak file ({$desc}).");
            }
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }
    }

    private function createDatabaseOnlyArchive(string $safeAppName, string $timestamp): string
    {
        $sqliteFiles = collect(File::files(database_path()))
            ->filter(fn ($file) => $file->getExtension() === 'sqlite')
            ->values();

        if ($sqliteFiles->isEmpty()) {
            throw new RuntimeException('File database SQLite tidak ditemukan.');
        }

        if (! class_exists(ZipArchive::class)) {
            $tmpCopy = sys_get_temp_dir().DIRECTORY_SEPARATOR."{$safeAppName}-db-{$timestamp}.sqlite";
            copy($sqliteFiles->first()->getPathname(), $tmpCopy);

            return $tmpCopy;
        }

        $zipPath = sys_get_temp_dir().DIRECTORY_SEPARATOR."{$safeAppName}-db-{$timestamp}.zip";
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat arsip ZIP database untuk Telegram.');
        }

        foreach ($sqliteFiles as $file) {
            $zip->addFile($file->getPathname(), $file->getFilename());
        }
        $zip->close();

        return $zipPath;
    }

    /**
     * Split storage/app/public into <= 45 MB ZIP archives so each fits Telegram's 50 MB Bot API limit.
     *
     * @param  array<int, string>  $warnings
     * @return array<int, string>
     */
    private function createSplitImageArchives(string $safeAppName, string $timestamp, array &$warnings): array
    {
        $publicStoragePath = storage_path('app/public');
        if (! is_dir($publicStoragePath) || ! class_exists(ZipArchive::class)) {
            return [];
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($publicStoragePath, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );

        $partFiles = [];
        $partIndex = 1;
        $currentBytes = 0;
        $currentZip = null;
        $currentZipPath = null;
        $filesInCurrentZip = 0;

        $openNewPart = function () use (&$currentZip, &$currentZipPath, &$partIndex, &$currentBytes, &$filesInCurrentZip, $safeAppName, $timestamp): void {
            $currentZipPath = sys_get_temp_dir().DIRECTORY_SEPARATOR."{$safeAppName}-images-part{$partIndex}-{$timestamp}.zip";
            $currentZip = new ZipArchive;
            if ($currentZip->open($currentZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException("Gagal membuat arsip gambar part {$partIndex}.");
            }
            $currentBytes = 0;
            $filesInCurrentZip = 0;
            $partIndex++;
        };

        $closeCurrentPart = function () use (&$currentZip, &$currentZipPath, &$partFiles, &$filesInCurrentZip): void {
            if ($currentZip instanceof ZipArchive) {
                $currentZip->close();
                if ($filesInCurrentZip > 0 && is_string($currentZipPath) && file_exists($currentZipPath)) {
                    $partFiles[] = $currentZipPath;
                } elseif (is_string($currentZipPath) && file_exists($currentZipPath)) {
                    @unlink($currentZipPath);
                }
            }
            $currentZip = null;
            $currentZipPath = null;
        };

        $openNewPart();

        foreach ($iterator as $file) {
            if ($file->isDir()) {
                continue;
            }

            $realPath = $file->getRealPath();
            if ($realPath === false) {
                continue;
            }

            $fileSize = (int) filesize($realPath);
            if ($fileSize > self::MAX_PART_BYTES) {
                $warnings[] = 'File dilewati karena melebihi batas 45 MB Telegram: '.basename($realPath);
                Log::warning('File terlalu besar untuk dikirim via Telegram Bot API: '.$realPath);

                continue;
            }

            if ($filesInCurrentZip > 0 && ($currentBytes + $fileSize) > self::MAX_PART_BYTES) {
                $closeCurrentPart();
                $openNewPart();
            }

            $relativePath = 'public/'.substr($realPath, strlen($publicStoragePath) + 1);
            $currentZip->addFile($realPath, str_replace('\\', '/', $relativePath));
            $currentBytes += $fileSize;
            $filesInCurrentZip++;
        }

        $closeCurrentPart();

        return $partFiles;
    }
}
