<?php

namespace App\Services;

use App\Models\Setting;
use Carbon\Carbon;
use Google\Client as GoogleClient;
use Google\Service\Drive as GoogleDrive;
use Google\Service\Drive\DriveFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Masbug\Flysystem\GoogleDriveAdapter;
use RuntimeException;

class GoogleDriveService
{
    public const MODE_OAUTH = 'oauth';

    public const MODE_SERVICE_ACCOUNT = 'service_account';

    public const CREDENTIALS_FILENAME = 'google-drive-credentials.json';

    /**
     * Check whether Google Drive backup upload is enabled.
     */
    public function isEnabled(): bool
    {
        $value = Setting::get('google_drive_enabled');
        if ($value === null) {
            $value = Setting::get('backup_google_drive_enabled', 'false');
        }

        return $value === 'true';
    }

    /**
     * Determine active authentication mode (oauth or service_account).
     */
    public function getAuthMode(): string
    {
        $mode = Setting::get('google_drive_auth_mode');
        if (in_array($mode, [self::MODE_OAUTH, self::MODE_SERVICE_ACCOUNT], true)) {
            return $mode;
        }

        // Preserve existing setups that uploaded a service account JSON before OAuth was added.
        if (empty(Setting::get('google_drive_refresh_token')) && $this->resolveServiceAccountPath() !== null) {
            return self::MODE_SERVICE_ACCOUNT;
        }

        return self::MODE_OAUTH;
    }

    /**
     * Resolve OAuth Client ID (DB setting takes precedence over optional env fallback).
     */
    public function getClientId(): string
    {
        $dbValue = trim((string) Setting::get('google_drive_client_id', ''));

        return $dbValue !== '' ? $dbValue : trim((string) config('services.google_drive.client_id', ''));
    }

    /**
     * Resolve OAuth Client Secret (DB setting takes precedence over optional env fallback).
     */
    public function getClientSecret(): string
    {
        $dbValue = trim((string) Setting::get('google_drive_client_secret', ''));

        return $dbValue !== '' ? $dbValue : trim((string) config('services.google_drive.client_secret', ''));
    }

    /**
     * Resolve OAuth Redirect URI dynamically from the current domain unless explicitly overridden.
     */
    public function getRedirectUri(): string
    {
        $configured = trim((string) config('services.google_drive.redirect', ''));

        return $configured !== '' ? $configured : route('settings.google-drive.callback');
    }

    /**
     * Check whether OAuth Client ID & Secret are available.
     */
    public function hasOAuthClientConfig(): bool
    {
        return $this->getClientId() !== '' && $this->getClientSecret() !== '';
    }

    /**
     * Resolve stored Service Account JSON file path, supporting both local disk root and legacy path.
     */
    public function resolveServiceAccountPath(): ?string
    {
        if (Storage::disk('local')->exists(self::CREDENTIALS_FILENAME)) {
            return Storage::disk('local')->path(self::CREDENTIALS_FILENAME);
        }

        $legacyPath = storage_path('app/'.self::CREDENTIALS_FILENAME);
        if (file_exists($legacyPath)) {
            return $legacyPath;
        }

        return null;
    }

    /**
     * Resolve configured backup folder ID (with legacy setting key fallback).
     */
    public function getFolderId(): string
    {
        $folderId = trim((string) Setting::get('google_drive_folder', ''));
        if ($folderId === '') {
            $folderId = trim((string) Setting::get('backup_google_drive_folder', ''));
        }
        if ($folderId === '') {
            $folderId = trim((string) config('filesystems.disks.google.folder', ''));
        }

        return $folderId;
    }

    /**
     * Check whether the selected mode has valid credentials to connect.
     */
    public function isConnected(?string $mode = null): bool
    {
        $mode ??= $this->getAuthMode();

        if ($mode === self::MODE_SERVICE_ACCOUNT) {
            return $this->resolveServiceAccountPath() !== null && $this->getFolderId() !== '';
        }

        return $this->hasOAuthClientConfig() && trim((string) Setting::get('google_drive_refresh_token', '')) !== '';
    }

    /**
     * Build Google OAuth authorization URL.
     */
    public function createAuthUrl(string $state): string
    {
        if (! $this->hasOAuthClientConfig()) {
            throw new RuntimeException('Client ID dan Client Secret Google OAuth belum diisi.');
        }

        $client = $this->makeBaseOAuthClient();
        $client->setState($state);
        $client->setAccessType('offline');
        $client->setPrompt('consent select_account');
        $client->setIncludeGrantedScopes(true);

        return $client->createAuthUrl();
    }

    /**
     * Exchange OAuth authorization code, store tokens, fetch user profile, and auto-create backup folder.
     */
    public function handleOAuthCallback(string $code): array
    {
        $client = $this->makeBaseOAuthClient();
        $token = $client->fetchAccessTokenWithAuthCode($code);

        if (isset($token['error'])) {
            $message = $token['error_description'] ?? $token['error'];
            throw new RuntimeException('Gagal autentikasi Google Drive: '.$message);
        }

        $refreshToken = $token['refresh_token'] ?? Setting::get('google_drive_refresh_token');
        if (empty($refreshToken)) {
            throw new RuntimeException('Google tidak mengembalikan refresh token. Coba hubungkan ulang dan pastikan izin akses disetujui.');
        }

        $client->setAccessToken($token);

        Setting::updateOrCreate(['key' => 'google_drive_auth_mode'], ['value' => self::MODE_OAUTH]);
        Setting::updateOrCreate(['key' => 'google_drive_refresh_token'], ['value' => $refreshToken]);
        Setting::updateOrCreate(['key' => 'google_drive_access_token'], ['value' => json_encode($token)]);
        Setting::updateOrCreate(['key' => 'google_drive_enabled'], ['value' => 'true']);
        Setting::updateOrCreate(['key' => 'backup_google_drive_enabled'], ['value' => 'true']);

        $email = '';
        $displayName = '';
        try {
            $service = new GoogleDrive($client);
            $about = $service->about->get(['fields' => 'user(displayName,emailAddress)']);
            $email = (string) ($about->getUser()?->getEmailAddress() ?? '');
            $displayName = (string) ($about->getUser()?->getDisplayName() ?? '');

            if ($email !== '') {
                Setting::updateOrCreate(['key' => 'google_drive_email'], ['value' => $email]);
            }
        } catch (\Throwable $e) {
            Log::warning('Tidak dapat mengambil profil akun Google Drive: '.$e->getMessage());
        }

        $folder = $this->ensureBackupFolder();
        $this->refreshFilesystemDisk();

        return [
            'email' => $email,
            'name' => $displayName,
            'folder_id' => $folder['id'],
            'folder_name' => $folder['name'],
        ];
    }

    /**
     * Disconnect OAuth session and disable auto-upload.
     */
    public function disconnect(): void
    {
        try {
            $accessTokenJson = Setting::get('google_drive_access_token');
            $refreshToken = Setting::get('google_drive_refresh_token');
            $tokenToRevoke = null;

            if (is_string($accessTokenJson) && $accessTokenJson !== '') {
                $decoded = json_decode($accessTokenJson, true);
                $tokenToRevoke = $decoded['access_token'] ?? null;
            }
            $tokenToRevoke ??= $refreshToken;

            if (! empty($tokenToRevoke) && $this->hasOAuthClientConfig()) {
                $this->makeBaseOAuthClient()->revokeToken($tokenToRevoke);
            }
        } catch (\Throwable $e) {
            Log::info('Google Drive revoke token skipped: '.$e->getMessage());
        }

        Setting::whereIn('key', [
            'google_drive_refresh_token',
            'google_drive_access_token',
            'google_drive_email',
        ])->delete();

        Setting::updateOrCreate(['key' => 'google_drive_enabled'], ['value' => 'false']);
        Setting::updateOrCreate(['key' => 'backup_google_drive_enabled'], ['value' => 'false']);
        $this->refreshFilesystemDisk();
    }

    /**
     * Build an authenticated Google_Client for the active (or specified) mode.
     */
    public function buildClient(?string $mode = null): GoogleClient
    {
        $mode ??= $this->getAuthMode();

        if ($mode === self::MODE_SERVICE_ACCOUNT) {
            $credentialsPath = $this->resolveServiceAccountPath();
            if ($credentialsPath === null) {
                throw new RuntimeException('File Kredensial JSON Service Account tidak ditemukan.');
            }

            $client = new GoogleClient;
            $client->setAuthConfig($credentialsPath);
            $client->setScopes([GoogleDrive::DRIVE]);
            $client->setSubject(null);

            return $client;
        }

        if (! $this->hasOAuthClientConfig()) {
            throw new RuntimeException('Client ID dan Client Secret Google OAuth belum dikonfigurasi.');
        }

        $refreshToken = trim((string) Setting::get('google_drive_refresh_token', ''));
        if ($refreshToken === '') {
            throw new RuntimeException('Akun Google Drive belum terhubung. Klik "Hubungkan Google Drive" terlebih dahulu.');
        }

        $client = $this->makeBaseOAuthClient();

        $storedAccessToken = Setting::get('google_drive_access_token');
        if (is_string($storedAccessToken) && $storedAccessToken !== '') {
            $decoded = json_decode($storedAccessToken, true);
            if (is_array($decoded) && ! empty($decoded['access_token'])) {
                $client->setAccessToken($decoded);
            }
        }

        if ($client->isAccessTokenExpired()) {
            $newToken = $client->fetchAccessTokenWithRefreshToken($refreshToken);
            if (isset($newToken['error'])) {
                $message = $newToken['error_description'] ?? $newToken['error'];
                throw new RuntimeException('Token Google Drive tidak valid atau dicabut: '.$message);
            }

            if (empty($newToken['refresh_token'])) {
                $newToken['refresh_token'] = $refreshToken;
            }
            $client->setAccessToken($newToken);
            Setting::updateOrCreate(['key' => 'google_drive_access_token'], ['value' => json_encode($newToken)]);
        }

        return $client;
    }

    /**
     * Build an authenticated Google Drive API service.
     */
    public function buildDriveService(?string $mode = null): GoogleDrive
    {
        return new GoogleDrive($this->buildClient($mode));
    }

    /**
     * Build Flysystem GoogleDriveAdapter configured to target the resolved Folder ID.
     */
    public function buildAdapter(?string $folderId = null, ?string $mode = null): GoogleDriveAdapter
    {
        $service = $this->buildDriveService($mode);
        $targetFolder = trim((string) ($folderId ?? $this->getFolderId()));

        $options = ['useHasDir' => true];
        if ($targetFolder !== '' && $targetFolder !== '/') {
            // Passing sharedFolderId ensures GoogleDriveAdapter uses the Drive Folder ID directly
            // instead of treating the ID string as a folder display name.
            $options['sharedFolderId'] = $targetFolder;
        }

        return new GoogleDriveAdapter($service, null, $options);
    }

    /**
     * Ensure an active backup folder exists on Google Drive; auto-create one for OAuth if missing.
     */
    public function ensureBackupFolder(?string $customFolderName = null, bool $forceCreate = false): array
    {
        $service = $this->buildDriveService();
        $folderId = $forceCreate ? '' : $this->getFolderId();

        if ($folderId !== '') {
            try {
                $existing = $service->files->get($folderId, [
                    'fields' => 'id, name, mimeType, trashed',
                    'supportsAllDrives' => true,
                ]);

                if ($existing->getMimeType() === 'application/vnd.google-apps.folder' && ! $existing->getTrashed()) {
                    $name = (string) $existing->getName();
                    Setting::updateOrCreate(['key' => 'google_drive_folder'], ['value' => $existing->getId()]);
                    Setting::updateOrCreate(['key' => 'backup_google_drive_folder'], ['value' => $existing->getId()]);
                    Setting::updateOrCreate(['key' => 'google_drive_folder_name'], ['value' => $name]);

                    return ['id' => $existing->getId(), 'name' => $name];
                }
            } catch (\Throwable $e) {
                if ($this->getAuthMode() === self::MODE_SERVICE_ACCOUNT) {
                    throw new RuntimeException('Folder ID Google Drive tidak dapat diakses oleh Service Account: '.$e->getMessage());
                }
                // For OAuth mode, fall through and create a fresh folder owned/accessible by the app.
            }
        }

        if ($this->getAuthMode() === self::MODE_SERVICE_ACCOUNT) {
            throw new RuntimeException('Folder ID Google Drive wajib diisi pada mode Service Account.');
        }

        $appName = trim((string) Setting::get('pwa_name', config('app.name', 'Aplikasi')));
        $defaultFolderName = $customFolderName ? trim($customFolderName) : 'Backup - '.$appName;

        // Reuse an existing non-trashed folder created by this app with the same name if available.
        if (! $forceCreate) {
            $escapedName = str_replace(['\\', "'"], ['\\\\', "\\'"], $defaultFolderName);
            $existingList = $service->files->listFiles([
                'q' => "name = '{$escapedName}' and mimeType = 'application/vnd.google-apps.folder' and trashed = false",
                'fields' => 'files(id, name)',
                'pageSize' => 1,
            ]);

            $found = $existingList->getFiles();
            if (! empty($found)) {
                $folder = $found[0];
                $this->persistFolderSetting($folder->getId(), (string) $folder->getName());

                return ['id' => $folder->getId(), 'name' => (string) $folder->getName()];
            }
        }

        $folderMetadata = new DriveFile([
            'name' => $defaultFolderName,
            'mimeType' => 'application/vnd.google-apps.folder',
        ]);

        $created = $service->files->create($folderMetadata, [
            'fields' => 'id, name',
        ]);

        $this->persistFolderSetting($created->getId(), (string) $created->getName());

        return ['id' => $created->getId(), 'name' => (string) $created->getName()];
    }

    /**
     * Test Google Drive connectivity by verifying folder access and writing/removing a tiny probe file.
     */
    public function testConnection(): array
    {
        if (! $this->isConnected()) {
            return [
                'status' => 'error',
                'message' => $this->getAuthMode() === self::MODE_SERVICE_ACCOUNT
                    ? 'File JSON Service Account atau Folder ID belum lengkap!'
                    : 'Akun Google Drive belum terhubung. Klik "Hubungkan Google Drive" terlebih dahulu.',
            ];
        }

        $folder = $this->ensureBackupFolder();
        $service = $this->buildDriveService();

        $probeName = 'test-koneksi-'.Str::random(6).'.txt';
        $probeMetadata = new DriveFile([
            'name' => $probeName,
            'parents' => [$folder['id']],
        ]);

        $created = $service->files->create($probeMetadata, [
            'data' => 'Uji koneksi backup sistem pada '.now()->toDateTimeString(),
            'mimeType' => 'text/plain',
            'uploadType' => 'multipart',
            'fields' => 'id',
            'supportsAllDrives' => true,
        ]);

        // Clean up the probe file immediately so Drive stays tidy.
        try {
            $service->files->delete($created->getId(), ['supportsAllDrives' => true]);
        } catch (\Throwable) {
            // Ignore cleanup failure; upload already proved write access.
        }

        $email = (string) Setting::get('google_drive_email', '');
        $accountNote = $email !== '' ? " ({$email})" : '';

        return [
            'status' => 'success',
            'message' => "Koneksi Google Drive BERHASIL{$accountNote}! Folder target: \"{$folder['name']}\".",
            'folder_id' => $folder['id'],
            'folder_name' => $folder['name'],
        ];
    }

    /**
     * Upload a local backup file to the configured Google Drive folder using Flysystem streaming.
     */
    public function uploadFile(string $localPath, ?string $remoteName = null): array
    {
        if (! file_exists($localPath)) {
            throw new RuntimeException('File backup lokal tidak ditemukan untuk diunggah.');
        }

        $folder = $this->ensureBackupFolder();
        $this->refreshFilesystemDisk($folder['id']);

        $fileName = $remoteName ?: basename($localPath);
        $stream = fopen($localPath, 'rb');
        if (! is_resource($stream)) {
            throw new RuntimeException('Gagal membaca file backup lokal.');
        }

        try {
            Storage::disk('google')->put($fileName, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        return [
            'name' => $fileName,
            'folder_id' => $folder['id'],
            'folder_name' => $folder['name'],
        ];
    }

    /**
     * List backup files inside the configured Google Drive folder.
     */
    public function listBackups(int $limit = 30): array
    {
        if (! $this->isConnected()) {
            return [];
        }

        $folderId = $this->getFolderId();
        if ($folderId === '') {
            return [];
        }

        $service = $this->buildDriveService();
        $escapedFolderId = str_replace("'", "\\'", $folderId);

        $response = $service->files->listFiles([
            'q' => "'{$escapedFolderId}' in parents and trashed = false and mimeType != 'application/vnd.google-apps.folder'",
            'orderBy' => 'modifiedTime desc',
            'pageSize' => $limit,
            'fields' => 'files(id, name, size, modifiedTime, webViewLink)',
            'supportsAllDrives' => true,
            'includeItemsFromAllDrives' => true,
        ]);

        $items = [];
        foreach ($response->getFiles() as $file) {
            $name = (string) $file->getName();
            if (! str_ends_with($name, '.zip') && ! str_ends_with($name, '.sqlite')) {
                continue;
            }

            $sizeBytes = (int) ($file->getSize() ?? 0);
            $items[] = [
                'id' => (string) $file->getId(),
                'name' => $name,
                'size' => round($sizeBytes / 1024 / 1024, 2).' MB',
                'size_bytes' => $sizeBytes,
                'date' => $file->getModifiedTime()
                    ? Carbon::parse($file->getModifiedTime())->timezone('Asia/Jakarta')->format('Y-m-d H:i:s')
                    : '-',
                'modified_at' => (string) $file->getModifiedTime(),
                'web_url' => (string) $file->getWebViewLink(),
            ];
        }

        return $items;
    }

    /**
     * Download a backup file from Google Drive into a local file path.
     */
    public function downloadBackup(string $fileId, string $destinationPath): void
    {
        $service = $this->buildDriveService();
        $response = $service->files->get($fileId, [
            'alt' => 'media',
            'supportsAllDrives' => true,
        ]);

        $dir = dirname($destinationPath);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $body = $response->getBody();
        $handle = fopen($destinationPath, 'wb');
        if (! is_resource($handle)) {
            throw new RuntimeException('Gagal membuat file tujuan di server lokal.');
        }

        try {
            while (! $body->eof()) {
                fwrite($handle, $body->read(1024 * 1024));
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * Delete a file from Google Drive by its Drive file ID.
     */
    public function deleteFile(string $fileId): void
    {
        $service = $this->buildDriveService();
        $service->files->delete($fileId, ['supportsAllDrives' => true]);
    }

    /**
     * Delete remote backups older than the given retention threshold.
     */
    public function cleanOldBackups(int $retentionDays): int
    {
        if (! $this->isEnabled() || ! $this->isConnected()) {
            return 0;
        }

        $threshold = now()->subDays($retentionDays);
        $deleted = 0;

        foreach ($this->listBackups(100) as $file) {
            if (empty($file['modified_at'])) {
                continue;
            }

            if (Carbon::parse($file['modified_at'])->lessThan($threshold)) {
                try {
                    $this->deleteFile($file['id']);
                    $deleted++;
                } catch (\Throwable $e) {
                    Log::warning("Gagal menghapus backup lama di Google Drive ({$file['name']}): ".$e->getMessage());
                }
            }
        }

        return $deleted;
    }

    /**
     * Refresh Laravel's cached 'google' filesystem disk with the latest folder ID.
     */
    public function refreshFilesystemDisk(?string $folderId = null): void
    {
        $folderId ??= $this->getFolderId();
        Config::set('filesystems.disks.google.folder', $folderId);
        app('filesystem')->forgetDisk('google');
    }

    private function makeBaseOAuthClient(): GoogleClient
    {
        $client = new GoogleClient;
        $client->setClientId($this->getClientId());
        $client->setClientSecret($this->getClientSecret());
        $client->setRedirectUri($this->getRedirectUri());
        // DRIVE_FILE is non-sensitive and gives full permission to folders & files created by this app.
        $client->setScopes([GoogleDrive::DRIVE_FILE]);

        return $client;
    }

    private function persistFolderSetting(string $folderId, string $folderName): void
    {
        Setting::updateOrCreate(['key' => 'google_drive_folder'], ['value' => $folderId]);
        Setting::updateOrCreate(['key' => 'backup_google_drive_folder'], ['value' => $folderId]);
        Setting::updateOrCreate(['key' => 'google_drive_folder_name'], ['value' => $folderName]);
        $this->refreshFilesystemDisk($folderId);
    }
}
