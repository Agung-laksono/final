<?php

use Livewire\Volt\Component;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use App\Models\User;
use Modules\Inventory\Models\ItemWarehouse;
use Modules\Finance\Models\FinanceAccount;
use Carbon\Carbon;

new class extends Component {
    use WithFileUploads;

    public $backups = [];
    public $confirmPassword = '';
    public $uploadedBackupFile;
    
    // Checklists
    public $wipeFinance = false;
    public $wipeSales = false;
    public $wipePurchase = false;
    public $wipeInventory = false;
    public $wipeProduction = false;
    public $wipeWorkspace = false;
    // Wipe Master Data
    public $wipeMasterItems = false;
    public $wipeMasterCategories = false;
    public $wipeMasterWarehouses = false;
    public $wipeMasterCustomers = false;
    public $wipeMasterSuppliers = false;

    // Wipe Images
    public $wipeImageItems = false;
    public $wipeImageSalesPayments = false;
    public $wipeImagePurchasePayments = false;
    public $wipeImageReceipts = false;
    public $wipeImageProfiles = false;
    public $wipeUsers = false;

    public $autoBackupEnabled = false;
    public $autoBackupSchedule = 'daily';
    public $autoBackupTime = '23:59';
    public $autoBackupRetention = 30;
    public $autoCleanDrive = false;

    // Telegram Backup
    public $telegramBackupEnabled = false;
    public $telegramBotToken = '';
    public $telegramChatId = '';
    public $telegramBackupMode = 'all';
    public $detectedTelegramChats = [];
    public $testTelegramResult = null;

    // Google Drive
    public $googleDriveEnabled = false;
    public $googleDriveAuthMode = 'oauth';
    public $googleDriveFolderId = '';
    public $googleDriveFolderName = '';
    public $googleDriveClientId = '';
    public $googleDriveClientSecret = '';
    public $googleDriveRefreshToken = '';
    public $googleDriveEmail = '';
    public $newDriveFolderName = '';
    public $cloudBackups = [];
    public $uploadedJsonFile;
    public $testDriveResult = null; // Menyimpan pesan hasil test koneksi

    public $originalBackupSettings = [];

    public $counts = [];

    public $githubRepo = '';
    public $githubBranch = 'main';
    public $systemPublicPath = '';
    public $availableBranches = [];
    
    public $salesOrderPrefix = 'ODM-';
    public $updateCheckResult = null;
    public $selectedCommitSha = '';
    public $updateHistory = [];
    public $isUpdating = false;
    public $showUpdateOverlay = false;
    public $updatePhase = 0;
    public $updateProgress = 0;
    public $updatePhaseText = '';
    public $updateLogs = [];
    public $updateError = null;
    public int $gracePeriodSeconds = 30;
    public bool $isCountingDown = false;
    public int $countdownRemaining = 0;
    public ?string $countdownLockAtIso = null;

    public function mount() {
        $this->loadBackups();
        $this->loadDataCounts();
        
        $drive = app(\App\Services\GoogleDriveService::class);
        $telegram = app(\App\Services\TelegramBackupService::class);

        $this->autoBackupEnabled = \App\Models\Setting::get('backup_auto_enabled') === 'true';
        $this->autoBackupSchedule = \App\Models\Setting::get('backup_auto_schedule', 'daily') ?? 'daily';
        $this->autoBackupTime = \App\Models\Setting::get('backup_auto_time', '23:59') ?? '23:59';
        $this->autoBackupRetention = \App\Models\Setting::get('backup_auto_retention', 30) ?? 30;
        $this->autoCleanDrive = \App\Models\Setting::get('backup_auto_clean_drive', 'false') === 'true';

        $this->telegramBackupEnabled = $telegram->isEnabled();
        $this->telegramBotToken = $telegram->getBotToken();
        $this->telegramChatId = $telegram->getChatIdRaw();
        $this->telegramBackupMode = $telegram->getBackupMode();

        $this->googleDriveEnabled = $drive->isEnabled();
        $this->googleDriveAuthMode = $drive->getAuthMode();
        $this->googleDriveFolderId = $drive->getFolderId();
        $this->googleDriveFolderName = (string) \App\Models\Setting::get('google_drive_folder_name', '');
        $this->googleDriveClientId = (string) \App\Models\Setting::get('google_drive_client_id', '');
        $this->googleDriveClientSecret = (string) \App\Models\Setting::get('google_drive_client_secret', '');
        $this->googleDriveRefreshToken = (string) \App\Models\Setting::get('google_drive_refresh_token', '');
        $this->googleDriveEmail = (string) \App\Models\Setting::get('google_drive_email', '');

        if (session('gdrive_success')) {
            $this->testDriveResult = ['status' => 'success', 'message' => session('gdrive_success')];
        } elseif (session('gdrive_error')) {
            $this->testDriveResult = ['status' => 'error', 'message' => session('gdrive_error')];
        }

        if (request()->query('tab') === 'backup' && $drive->isConnected()) {
            $this->loadCloudBackups(quiet: true);
        }

        $this->githubRepo = \App\Models\Setting::where('key', 'github_repo')->value('value') ?? 'Agung-laksono/final';
        $this->githubBranch = \App\Models\Setting::where('key', 'github_branch')->value('value') ?? 'main';
        $this->systemPublicPath = \App\Models\Setting::where('key', 'system_public_path')->value('value') ?? '';
        
        $this->salesOrderPrefix = \App\Models\Setting::where('key', 'sales_order_prefix')->value('value') ?? 'ODM-';

        $this->originalBackupSettings = [
            'enabled' => $this->autoBackupEnabled,
            'schedule' => $this->autoBackupSchedule,
            'time' => $this->autoBackupTime,
            'retention' => $this->autoBackupRetention,
            'auto_clean_drive' => $this->autoCleanDrive,
            'tg_enabled' => $this->telegramBackupEnabled,
            'tg_token' => $this->telegramBotToken,
            'tg_chat_id' => $this->telegramChatId,
            'tg_mode' => $this->telegramBackupMode,
            'gdrive_enabled' => $this->googleDriveEnabled,
            'gdrive_auth_mode' => $this->googleDriveAuthMode,
            'gdrive_folder' => $this->googleDriveFolderId,
            'gdrive_client_id' => $this->googleDriveClientId,
            'gdrive_client_secret' => $this->googleDriveClientSecret,
            'gdrive_refresh_token' => $this->googleDriveRefreshToken,
            'github_repo' => $this->githubRepo,
            'github_branch' => $this->githubBranch,
            'system_public_path' => $this->systemPublicPath,
        ];

        $updateService = app(\App\Services\UpdateService::class);
        $activeLock = $updateService->getActiveUpdateLock();
        if ($activeLock && (int) ($activeLock['user_id'] ?? 0) === (int) auth()->id()) {
            $updateService->releaseUpdateLock();
        }

        if (!empty($this->githubRepo)) {
            $this->fetchBranches();
            $this->checkSystemUpdate(true);
        }

        $this->loadUpdateHistory();
    }

    public function loadUpdateHistory(): void
    {
        $raw = \App\Models\Setting::where('key', 'system_update_history')->value('value');
        $this->updateHistory = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
    }

    public function hasUnsavedChanges() {
        return $this->autoBackupEnabled !== $this->originalBackupSettings['enabled'] ||
               $this->autoBackupSchedule !== $this->originalBackupSettings['schedule'] ||
               $this->autoBackupTime !== $this->originalBackupSettings['time'] ||
               $this->autoBackupRetention != $this->originalBackupSettings['retention'] ||
               $this->autoCleanDrive !== ($this->originalBackupSettings['auto_clean_drive'] ?? false) ||
               $this->telegramBackupEnabled !== ($this->originalBackupSettings['tg_enabled'] ?? false) ||
               $this->telegramBotToken !== ($this->originalBackupSettings['tg_token'] ?? '') ||
               $this->telegramChatId !== ($this->originalBackupSettings['tg_chat_id'] ?? '') ||
               $this->telegramBackupMode !== ($this->originalBackupSettings['tg_mode'] ?? 'all') ||
               $this->googleDriveEnabled !== $this->originalBackupSettings['gdrive_enabled'] ||
               $this->googleDriveAuthMode !== ($this->originalBackupSettings['gdrive_auth_mode'] ?? 'oauth') ||
               $this->googleDriveFolderId !== $this->originalBackupSettings['gdrive_folder'] ||
               $this->googleDriveClientId !== $this->originalBackupSettings['gdrive_client_id'] ||
               $this->googleDriveClientSecret !== $this->originalBackupSettings['gdrive_client_secret'] ||
               $this->githubRepo !== $this->originalBackupSettings['github_repo'] ||
               $this->githubBranch !== $this->originalBackupSettings['github_branch'] ||
               $this->systemPublicPath !== $this->originalBackupSettings['system_public_path'];
    }

    public function saveAutoBackupSettings() {
        $this->validate([
            'autoBackupSchedule' => 'required|in:daily,weekly,monthly',
            'autoBackupTime' => 'required|date_format:H:i',
            'autoBackupRetention' => 'required|integer|min:1|max:365',
        ]);

        \App\Models\Setting::updateOrCreate(['key' => 'backup_auto_enabled'], ['value' => $this->autoBackupEnabled ? 'true' : 'false']);
        \App\Models\Setting::updateOrCreate(['key' => 'backup_auto_schedule'], ['value' => $this->autoBackupSchedule]);
        \App\Models\Setting::updateOrCreate(['key' => 'backup_auto_time'], ['value' => $this->autoBackupTime]);
        \App\Models\Setting::updateOrCreate(['key' => 'backup_auto_retention'], ['value' => $this->autoBackupRetention]);
        \App\Models\Setting::updateOrCreate(['key' => 'backup_auto_clean_drive'], ['value' => $this->autoCleanDrive ? 'true' : 'false']);

        \App\Models\Setting::updateOrCreate(['key' => 'telegram_backup_enabled'], ['value' => $this->telegramBackupEnabled ? 'true' : 'false']);
        \App\Models\Setting::updateOrCreate(['key' => 'telegram_bot_token'], ['value' => trim((string) $this->telegramBotToken)]);
        \App\Models\Setting::updateOrCreate(['key' => 'telegram_chat_id'], ['value' => trim((string) $this->telegramChatId)]);
        \App\Models\Setting::updateOrCreate(['key' => 'telegram_backup_mode'], ['value' => $this->telegramBackupMode]);

        \App\Models\Setting::updateOrCreate(['key' => 'google_drive_enabled'], ['value' => $this->googleDriveEnabled ? 'true' : 'false']);
        \App\Models\Setting::updateOrCreate(['key' => 'backup_google_drive_enabled'], ['value' => $this->googleDriveEnabled ? 'true' : 'false']);
        \App\Models\Setting::updateOrCreate(['key' => 'google_drive_auth_mode'], ['value' => $this->googleDriveAuthMode]);
        \App\Models\Setting::updateOrCreate(['key' => 'google_drive_folder'], ['value' => trim((string) $this->googleDriveFolderId)]);
        \App\Models\Setting::updateOrCreate(['key' => 'backup_google_drive_folder'], ['value' => trim((string) $this->googleDriveFolderId)]);
        \App\Models\Setting::updateOrCreate(['key' => 'google_drive_client_id'], ['value' => trim((string) $this->googleDriveClientId)]);
        \App\Models\Setting::updateOrCreate(['key' => 'google_drive_client_secret'], ['value' => trim((string) $this->googleDriveClientSecret)]);

        \App\Models\Setting::updateOrCreate(['key' => 'github_repo'], ['value' => $this->githubRepo]);
        \App\Models\Setting::updateOrCreate(['key' => 'github_branch'], ['value' => $this->githubBranch]);
        \App\Models\Setting::updateOrCreate(['key' => 'system_public_path'], ['value' => trim((string) $this->systemPublicPath)]);

        app(\App\Services\GoogleDriveService::class)->refreshFilesystemDisk(trim((string) $this->googleDriveFolderId));

        $this->originalBackupSettings = [
            'enabled' => $this->autoBackupEnabled,
            'schedule' => $this->autoBackupSchedule,
            'time' => $this->autoBackupTime,
            'retention' => $this->autoBackupRetention,
            'auto_clean_drive' => $this->autoCleanDrive,
            'tg_enabled' => $this->telegramBackupEnabled,
            'tg_token' => $this->telegramBotToken,
            'tg_chat_id' => $this->telegramChatId,
            'tg_mode' => $this->telegramBackupMode,
            'gdrive_enabled' => $this->googleDriveEnabled,
            'gdrive_auth_mode' => $this->googleDriveAuthMode,
            'gdrive_folder' => $this->googleDriveFolderId,
            'gdrive_client_id' => $this->googleDriveClientId,
            'gdrive_client_secret' => $this->googleDriveClientSecret,
            'gdrive_refresh_token' => $this->googleDriveRefreshToken,
            'github_repo' => $this->githubRepo,
            'github_branch' => $this->githubBranch,
            'system_public_path' => $this->systemPublicPath,
        ];

        \Flux::toast('Pengaturan berhasil disimpan.', variant: 'success');
        
        // Coba refresh branch saat repo di-save
        if (!empty($this->githubRepo)) {
            $this->fetchBranches();
            $this->checkSystemUpdate(true);
        }
    }

    public function fetchBranches()
    {
        try {
            $response = \Illuminate\Support\Facades\Http::withHeaders([
                'User-Agent' => 'ERP-Update-System',
            ])->get("https://api.github.com/repos/{$this->githubRepo}/branches");
            
            if ($response->successful()) {
                $this->availableBranches = collect($response->json())->pluck('name')->toArray();
                // Jika branch saat ini tidak ada di daftar, reset ke yang pertama (biasanya main/master)
                if (!in_array($this->githubBranch, $this->availableBranches) && count($this->availableBranches) > 0) {
                    $this->githubBranch = $this->availableBranches[0];
                }
            } else {
                $this->availableBranches = [];
            }
        } catch (\Exception $e) {
            $this->availableBranches = [];
        }
    }

    public function saveFormatSettings() {
        $this->validate([
            'salesOrderPrefix' => 'required|string|max:10'
        ]);
        
        \App\Models\Setting::updateOrCreate(['key' => 'sales_order_prefix'], ['value' => $this->salesOrderPrefix]);
        \Flux::toast('Format dokumen berhasil disimpan.', variant: 'success');
    }

    public function checkSystemUpdate(bool $quiet = false)
    {
        $this->updateCheckResult = null;
        if (empty($this->githubRepo)) {
            if (!$quiet) \Flux::toast('Repository GitHub belum diatur!', variant: 'danger');
            return;
        }

        try {
            $updateService = app(\App\Services\UpdateService::class);
            $result = $updateService->checkLatestUpdate($this->githubRepo, $this->githubBranch);
            
            if ($result['status'] === 'success') {
                $this->updateCheckResult = $result;
                $commits = $result['commits'] ?? [];
                $availableShas = collect($commits)->pluck('sha')->all();
                if (empty($this->selectedCommitSha) || !in_array($this->selectedCommitSha, $availableShas, true)) {
                    $this->selectedCommitSha = $result['commit_sha'] ?? ($commits[0]['sha'] ?? '');
                }
                if (!$quiet) \Flux::toast('Pengecekan update berhasil.', variant: 'success');
            } else {
                if (!$quiet) \Flux::toast($result['message'], variant: 'danger');
            }
        } catch (\Exception $e) {
            if (!$quiet) \Flux::toast('Gagal mengecek update: ' . $e->getMessage(), variant: 'danger');
        }
    }

    private function appendUpdateLog(string $message, string $status = 'info'): void
    {
        $this->updateLogs[] = [
            'time' => now()->timezone('Asia/Jakarta')->format('H:i:s'),
            'message' => $message,
            'status' => $status,
        ];
    }

    public function dismissUpdateOverlay(): void
    {
        if ($this->isUpdating || $this->isCountingDown) {
            return;
        }

        $this->showUpdateOverlay = false;
        $this->updatePhase = 0;
        $this->updateProgress = 0;
        $this->updatePhaseText = '';
        $this->updateError = null;
    }

    public function startStepUpdate(): void
    {
        if (empty($this->githubRepo) || $this->isUpdating || $this->isCountingDown) {
            return;
        }

        $grace = max(0, min(120, (int) $this->gracePeriodSeconds));
        if ($grace > 0) {
            $targetSha = trim((string) ($this->selectedCommitSha ?: ($this->updateCheckResult['commit_sha'] ?? '')));
            $shortSha = $targetSha !== '' ? substr($targetSha, 0, 7) : $this->githubBranch;
            $updateService = app(\App\Services\UpdateService::class);
            $status = $updateService->startUpdateCountdown(auth()->id(), $grace, $targetSha ?: null, $this->githubBranch);

            $this->showUpdateOverlay = true;
            $this->isCountingDown = true;
            $this->isUpdating = false;
            $this->countdownRemaining = (int) ($status['remaining_seconds'] ?? $grace);
            $this->countdownLockAtIso = $status['lock_at'] ?? now()->addSeconds($grace)->toIso8601String();
            $this->updatePhase = 0;
            $this->updateProgress = 0;
            $this->updatePhaseText = "Peringatan Hitung Mundur ({$grace} detik) menuju target {$shortSha}...";
            $this->updateError = null;
            $this->updateLogs = [];
            $this->appendUpdateLog("Mengirim peringatan hitung mundur {$grace} detik ke semua pengguna aktif...");
            $this->appendUpdateLog('Pengguna diberi waktu menyimpan pekerjaan sebelum Mode Pemeliharaan aktif.');

            return;
        }

        $this->beginExecutionPhase(false);
    }

    public function cancelCountdown(): void
    {
        if (! $this->isCountingDown || $this->isUpdating) {
            return;
        }

        app(\App\Services\UpdateService::class)->releaseUpdateLock();

        $this->isCountingDown = false;
        $this->countdownRemaining = 0;
        $this->countdownLockAtIso = null;
        $this->showUpdateOverlay = false;
        $this->updatePhase = 0;
        $this->updateProgress = 0;
        $this->updatePhaseText = '';
        $this->updateLogs = [];

        \Flux::toast('Pembaruan dibatalkan. Akses pengguna tetap berjalan normal.', variant: 'warning');
    }

    public function skipCountdownAndStartNow(): void
    {
        if ($this->isUpdating) {
            return;
        }

        $this->beginExecutionPhase(true);
    }

    public function promoteToExecution(): void
    {
        if ($this->isUpdating || ! $this->isCountingDown) {
            return;
        }

        $this->beginExecutionPhase(true);
    }

    private function beginExecutionPhase(bool $fromCountdown = false): void
    {
        if (empty($this->githubRepo) || $this->isUpdating) {
            return;
        }

        $targetSha = trim((string) ($this->selectedCommitSha ?: ($this->updateCheckResult['commit_sha'] ?? '')));
        $updateService = app(\App\Services\UpdateService::class);

        $this->isCountingDown = false;
        $this->countdownRemaining = 0;
        $this->countdownLockAtIso = null;
        $this->showUpdateOverlay = true;
        $this->isUpdating = true;
        $this->updateError = null;
        if (! $fromCountdown) {
            $this->updateLogs = [];
        }
        $this->updatePhase = 1;
        $this->updateProgress = 15;
        $shortSha = $targetSha !== '' ? substr($targetSha, 0, 7) : $this->githubBranch;
        $this->updatePhaseText = "Fase 1/3: Cek kesiapan server & backup data (Target: {$shortSha})...";

        if ($fromCountdown) {
            $updateService->promoteCountdownToUpdating(auth()->id());
        } else {
            $updateService->acquireUpdateLock(auth()->id(), $targetSha ?: null, $this->githubBranch);
        }

        $this->appendUpdateLog("Mode Pemeliharaan aktif. Memulai pembaruan ke target {$shortSha} (branch {$this->githubBranch}).");
        $this->appendUpdateLog('Seluruh akses pengguna lain & halaman login dikunci hingga pembaruan selesai.');

        $this->dispatch('run-update-step', step: 1);
    }

    public function executeUpdateStep($step)
    {
        $updateService = app(\App\Services\UpdateService::class);
        $targetSha = trim((string) ($this->selectedCommitSha ?: ($this->updateCheckResult['commit_sha'] ?? '')));
        $shortSha = $targetSha !== '' ? substr($targetSha, 0, 7) : $this->githubBranch;
        $localSha = $this->updateCheckResult['local_sha'] ?? $updateService->getLocalSha();

        try {
            if ($step == 1) {
                $updateService->runPreflightChecks();
                $this->appendUpdateLog('Pre-flight check lolos (ZipArchive & izin tulis direktori siap).', 'success');

                $this->createBackup();
                $this->appendUpdateLog('Cadangan database & storage selesai dibuat.', 'success');

                $this->updatePhase = 2;
                $this->updateProgress = 45;
                $this->updatePhaseText = "Fase 2/3: Mengunduh paket kode GitHub ({$shortSha})...";
                $this->appendUpdateLog("Mengunduh paket arsip {$shortSha} dari GitHub...");
                $this->dispatch('run-update-step', step: 2);
            } elseif ($step == 2) {
                $updateService->downloadUpdate($this->githubRepo, $this->githubBranch, $targetSha ?: null);
                $this->appendUpdateLog("Paket kode {$shortSha} berhasil diunduh & diverifikasi.", 'success');

                $this->updatePhase = 3;
                $this->updateProgress = 75;
                $this->updatePhaseText = 'Fase 3/3: Mengekstrak berkas, migrasi database & finalisasi...';
                $this->appendUpdateLog('Mengekstrak dan mengganti berkas aplikasi & aset public...');
                $this->dispatch('run-update-step', step: 3);
            } elseif ($step == 3) {
                $updateService->extractAndApplyUpdate();
                $this->appendUpdateLog('Berkas sistem & aset build berhasil dipasang.', 'success');

                $updateService->finalizeUpdate($targetSha ?: null);
                $updateService->recordUpdateHistory(
                    $localSha,
                    $targetSha ?: null,
                    $this->githubBranch,
                    'success',
                    collect($this->updateCheckResult['commits'] ?? [])->firstWhere('sha', $targetSha)['title'] ?? null,
                    auth()->id()
                );
                $updateService->releaseUpdateLock();
                $this->loadUpdateHistory();

                $this->appendUpdateLog('Migrasi database, seeder sistem & reset cache selesai.', 'success');
                $this->appendUpdateLog("Pembaruan ke {$shortSha} selesai! Memuat ulang aplikasi...", 'success');
                $this->updatePhase = 5;
                $this->updateProgress = 100;
                $this->updatePhaseText = "Pembaruan Berhasil ({$shortSha})! Memuat ulang sistem...";
                $this->isUpdating = false;

                \Flux::toast('Sistem berhasil diperbarui!', variant: 'success');
                $this->js('window.onbeforeunload = null; setTimeout(() => window.location.reload(), 2000);');
            }
        } catch (\Throwable $e) {
            $updateService->releaseUpdateLock();
            $updateService->recordUpdateHistory(
                $localSha,
                $targetSha ?: null,
                $this->githubBranch,
                'failed',
                $e->getMessage(),
                auth()->id()
            );
            $this->loadUpdateHistory();

            $this->isUpdating = false;
            $this->showUpdateOverlay = true;
            $this->updateError = $e->getMessage();
            $this->updatePhaseText = 'Pembaruan Dihentikan karena Terjadi Kesalahan';
            $this->appendUpdateLog('Error: ' . $e->getMessage(), 'error');
            \Flux::toast('Gagal Update: ' . $e->getMessage(), variant: 'danger');
            $this->js('window.onbeforeunload = null;');
        }
    }

    public function updatedUploadedJsonFile() {
        $this->validate([
            'uploadedJsonFile' => 'required|file|max:1024',
        ]);

        $this->uploadedJsonFile->storeAs('', \App\Services\GoogleDriveService::CREDENTIALS_FILENAME, 'local');
        $this->googleDriveAuthMode = \App\Services\GoogleDriveService::MODE_SERVICE_ACCOUNT;
        \App\Models\Setting::updateOrCreate(['key' => 'google_drive_auth_mode'], ['value' => $this->googleDriveAuthMode]);
        $this->reset('uploadedJsonFile');
        \Flux::toast('File JSON Service Account berhasil diunggah.', variant: 'success');
    }

    public function setGoogleDriveAuthMode(string $mode): void
    {
        if (! in_array($mode, [\App\Services\GoogleDriveService::MODE_OAUTH, \App\Services\GoogleDriveService::MODE_SERVICE_ACCOUNT], true)) {
            return;
        }

        $this->googleDriveAuthMode = $mode;
        $this->testDriveResult = null;
        \App\Models\Setting::updateOrCreate(['key' => 'google_drive_auth_mode'], ['value' => $mode]);
    }

    public function saveAndConnectGoogleDrive()
    {
        $drive = app(\App\Services\GoogleDriveService::class);
        $clientId = trim((string) $this->googleDriveClientId) !== '' ? trim((string) $this->googleDriveClientId) : $drive->getClientId();
        $clientSecret = trim((string) $this->googleDriveClientSecret) !== '' ? trim((string) $this->googleDriveClientSecret) : $drive->getClientSecret();

        if ($clientId === '' || $clientSecret === '') {
            $this->testDriveResult = [
                'status' => 'error',
                'message' => 'Client ID dan Client Secret Google OAuth harus diisi terlebih dahulu.',
            ];
            return;
        }

        $this->googleDriveAuthMode = \App\Services\GoogleDriveService::MODE_OAUTH;
        $this->googleDriveEnabled = true;

        \App\Models\Setting::updateOrCreate(['key' => 'google_drive_auth_mode'], ['value' => $this->googleDriveAuthMode]);
        \App\Models\Setting::updateOrCreate(['key' => 'google_drive_enabled'], ['value' => 'true']);
        \App\Models\Setting::updateOrCreate(['key' => 'backup_google_drive_enabled'], ['value' => 'true']);

        if (trim((string) $this->googleDriveClientId) !== '') {
            \App\Models\Setting::updateOrCreate(['key' => 'google_drive_client_id'], ['value' => trim((string) $this->googleDriveClientId)]);
        }
        if (trim((string) $this->googleDriveClientSecret) !== '') {
            \App\Models\Setting::updateOrCreate(['key' => 'google_drive_client_secret'], ['value' => trim((string) $this->googleDriveClientSecret)]);
        }

        return redirect()->route('settings.google-drive.connect');
    }

    public function disconnectGoogleDrive(): void
    {
        app(\App\Services\GoogleDriveService::class)->disconnect();
        $this->googleDriveRefreshToken = '';
        $this->googleDriveEmail = '';
        $this->googleDriveEnabled = false;
        $this->cloudBackups = [];
        $this->testDriveResult = null;
        $this->originalBackupSettings['gdrive_enabled'] = false;
        $this->originalBackupSettings['gdrive_refresh_token'] = '';

        \Flux::toast('Koneksi akun Google Drive diputuskan.', variant: 'warning');
    }

    public function createDriveBackupFolder(): void
    {
        try {
            $folder = app(\App\Services\GoogleDriveService::class)->ensureBackupFolder(
                trim((string) $this->newDriveFolderName) !== '' ? trim((string) $this->newDriveFolderName) : null,
                forceCreate: true
            );
            $this->googleDriveFolderId = $folder['id'];
            $this->googleDriveFolderName = $folder['name'];
            $this->originalBackupSettings['gdrive_folder'] = $folder['id'];
            $this->newDriveFolderName = '';
            $this->loadCloudBackups(quiet: true);
            \Flux::toast("Folder \"{$folder['name']}\" berhasil dibuat di Google Drive!", variant: 'success');
        } catch (\Throwable $e) {
            \Flux::toast('Gagal membuat folder Google Drive: ' . $e->getMessage(), variant: 'danger');
        }
    }

    public function loadCloudBackups(bool $quiet = false): void
    {
        try {
            $this->cloudBackups = app(\App\Services\GoogleDriveService::class)->listBackups();
            if (! $quiet) {
                \Flux::toast('Daftar backup Google Drive diperbarui.', variant: 'success');
            }
        } catch (\Throwable $e) {
            $this->cloudBackups = [];
            if (! $quiet) {
                \Flux::toast('Gagal memuat daftar Google Drive: ' . $e->getMessage(), variant: 'danger');
            }
        }
    }

    public function downloadFromDrive(string $fileId, string $fileName, bool $andRestore = false)
    {
        try {
            $safeName = basename($fileName);
            if ($safeName === '') {
                throw new \RuntimeException('Nama file tidak valid.');
            }

            if (! Storage::disk('local')->exists('backups')) {
                Storage::disk('local')->makeDirectory('backups');
            }

            $targetPath = Storage::disk('local')->path('backups/' . $safeName);
            app(\App\Services\GoogleDriveService::class)->downloadBackup($fileId, $targetPath);
            $this->loadBackups();

            if ($andRestore) {
                app(\App\Services\BackupService::class)->restoreFromLocal($safeName);
                \Flux::toast('Backup dari Google Drive berhasil diunduh & di-restore!', variant: 'success');
                return redirect()->route('settings.system', ['tab' => 'backup']);
            }

            \Flux::toast("File \"{$safeName}\" berhasil diunduh ke daftar backup server.", variant: 'success');
        } catch (\Throwable $e) {
            \Flux::toast('Gagal mengunduh dari Google Drive: ' . $e->getMessage(), variant: 'danger');
        }
    }

    public function deleteFromDrive(string $fileId): void
    {
        try {
            app(\App\Services\GoogleDriveService::class)->deleteFile($fileId);
            $this->loadCloudBackups(quiet: true);
            \Flux::toast('File backup di Google Drive dihapus.', variant: 'success');
        } catch (\Throwable $e) {
            \Flux::toast('Gagal menghapus file di Google Drive: ' . $e->getMessage(), variant: 'danger');
        }
    }

    public function testGoogleDrive() {
        $this->testDriveResult = null;
        try {
            \App\Models\Setting::updateOrCreate(['key' => 'google_drive_auth_mode'], ['value' => $this->googleDriveAuthMode]);
            \App\Models\Setting::updateOrCreate(['key' => 'google_drive_folder'], ['value' => trim((string) $this->googleDriveFolderId)]);
            \App\Models\Setting::updateOrCreate(['key' => 'backup_google_drive_folder'], ['value' => trim((string) $this->googleDriveFolderId)]);

            $drive = app(\App\Services\GoogleDriveService::class);
            $result = $drive->testConnection();
            $this->testDriveResult = $result;

            if (($result['status'] ?? '') === 'success') {
                $this->googleDriveFolderId = $result['folder_id'] ?? $this->googleDriveFolderId;
                $this->googleDriveFolderName = $result['folder_name'] ?? $this->googleDriveFolderName;
                $this->originalBackupSettings['gdrive_folder'] = $this->googleDriveFolderId;
                $this->loadCloudBackups(quiet: true);
            }
        } catch (\Throwable $e) {
            $this->testDriveResult = ['status' => 'error', 'message' => 'Koneksi GAGAL: ' . $e->getMessage()];
        }
    }

    public function detectTelegramChats(): void
    {
        $this->testTelegramResult = null;
        $this->detectedTelegramChats = [];

        try {
            $token = trim((string) $this->telegramBotToken);
            if ($token !== '') {
                \App\Models\Setting::updateOrCreate(['key' => 'telegram_bot_token'], ['value' => $token]);
            }

            $chats = app(\App\Services\TelegramBackupService::class)->detectRecentChats($token);
            $this->detectedTelegramChats = $chats;

            if (empty($chats)) {
                $this->testTelegramResult = [
                    'status' => 'error',
                    'message' => 'Belum ada pesan masuk ke bot. Kirim "/start" ke bot Anda di Telegram (atau masukkan bot ke grup lalu ketik sesuatu), kemudian klik Deteksi lagi.',
                ];
            } else {
                \Flux::toast('Ditemukan ' . count($chats) . ' chat Telegram. Klik untuk memilih.', variant: 'success');
            }
        } catch (\Throwable $e) {
            $this->testTelegramResult = ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function selectDetectedTelegramChat(string $chatId): void
    {
        $existing = collect(explode(',', (string) $this->telegramChatId))
            ->map(fn ($id) => trim($id))
            ->filter()
            ->values();

        if (! $existing->contains($chatId)) {
            $existing->push($chatId);
        }

        $this->telegramChatId = $existing->implode(', ');
        \App\Models\Setting::updateOrCreate(['key' => 'telegram_chat_id'], ['value' => $this->telegramChatId]);
        $this->originalBackupSettings['tg_chat_id'] = $this->telegramChatId;
        \Flux::toast("Chat ID {$chatId} dipilih!", variant: 'success');
    }

    public function testTelegramBackup(): void
    {
        $this->testTelegramResult = null;

        try {
            $token = trim((string) $this->telegramBotToken);
            $chatId = trim((string) $this->telegramChatId);

            \App\Models\Setting::updateOrCreate(['key' => 'telegram_backup_enabled'], ['value' => $this->telegramBackupEnabled ? 'true' : 'false']);
            \App\Models\Setting::updateOrCreate(['key' => 'telegram_bot_token'], ['value' => $token]);
            \App\Models\Setting::updateOrCreate(['key' => 'telegram_chat_id'], ['value' => $chatId]);
            \App\Models\Setting::updateOrCreate(['key' => 'telegram_backup_mode'], ['value' => $this->telegramBackupMode]);

            $this->testTelegramResult = app(\App\Services\TelegramBackupService::class)->testConnection($token, $chatId);
        } catch (\Throwable $e) {
            $this->testTelegramResult = ['status' => 'error', 'message' => 'Test Telegram gagal: ' . $e->getMessage()];
        }
    }

    public function loadBackups() {
        $this->backups = app(\App\Services\BackupService::class)->listLocalBackups();
    }

    public function createBackup() {
        try {
            $result = app(\App\Services\BackupService::class)->createBackup(uploadToDrive: true, sendToTelegram: true);

            if (! empty($result['warning'])) {
                \Flux::toast($result['warning'], variant: 'warning');
            } else {
                \Flux::toast('Backup total (Database & Gambar) berhasil dibuat.', variant: 'success');
            }

            if ($result['telegram_sent']) {
                \Flux::toast("Backup berhasil dikirim ke Telegram ({$result['telegram_files']} file)!", variant: 'success');
            } elseif (! empty($result['telegram_error'])) {
                \Flux::toast('Backup lokal tersimpan, tetapi gagal kirim ke Telegram: ' . $result['telegram_error'], variant: 'danger');
            }

            if ($result['drive_uploaded']) {
                \Flux::toast('Berhasil mengunggah backup ke Google Drive!', variant: 'success');
                $this->loadCloudBackups(quiet: true);
            } elseif (! empty($result['drive_error'])) {
                \Flux::toast('Backup lokal tersimpan, tetapi gagal upload ke Google Drive: ' . $result['drive_error'], variant: 'danger');
            }

            $this->loadBackups();
        } catch (\Throwable $e) {
            \Flux::toast($e->getMessage(), variant: 'danger');
        }
    }

    public function restoreBackup($name) {
        try {
            app(\App\Services\BackupService::class)->restoreFromLocal((string) $name);
            \Flux::toast('Database & Gambar berhasil direstore secara total.', variant: 'success');
            return redirect()->route('settings.system', ['tab' => 'backup']);
        } catch (\Throwable $e) {
            \Flux::toast($e->getMessage(), variant: 'danger');
        }
    }

    public function updatedUploadedBackupFile() {
        $this->uploadBackup();
    }

    public function uploadBackup() {
        $this->validate([
            'uploadedBackupFile' => 'required|file|max:204800', // max 200MB limit via Livewire
        ]);

        $extension = $this->uploadedBackupFile->getClientOriginalExtension();
        if (!in_array($extension, ['zip', 'sqlite'])) {
            $this->addError('uploadedBackupFile', 'Format file tidak didukung. Harus .zip atau .sqlite');
            return;
        }

        $originalName = $this->uploadedBackupFile->getClientOriginalName();
        // Prevent overwriting existing backups directly by appending timestamp if it already exists
        if (Storage::disk('local')->exists('backups/' . $originalName)) {
            $nameWithoutExt = pathinfo($originalName, PATHINFO_FILENAME);
            $originalName = $nameWithoutExt . '_uploaded_' . now()->timestamp . '.' . $extension;
        }

        $this->uploadedBackupFile->storeAs('backups', $originalName, 'local');
        
        $this->reset('uploadedBackupFile');
        \Flux::toast('File backup berhasil diunggah.', variant: 'success');
        $this->loadBackups();
    }

    public function deleteBackup($name) {
        Storage::disk('local')->delete('backups/' . $name);
        \Flux::toast('Backup dihapus.', variant: 'success');
        $this->loadBackups();
    }

    public function executeReset() {
        if (trim($this->confirmPassword) !== 'RESET') {
            $this->addError('confirmPassword', 'Ketik "RESET" (huruf besar semua) untuk mengonfirmasi penghapusan.');
            return;
        }

        try {
            DB::statement('PRAGMA foreign_keys = ON;');
            
            // 1. Finance
            if ($this->wipeFinance) {
                DB::table('finance_transactions')->delete();
                DB::table('finance_transfers')->delete();
                DB::table('finance_accounts')->update(['current_balance' => 0]);
            }
            
            // 2. Sales
            if ($this->wipeSales) {
                DB::table('sales_orders')->delete();
                DB::table('sales_order_items')->delete();
                DB::table('sales_order_fulfillments')->delete();
                DB::table('sales_payments')->delete();
                DB::table('sales_returns')->delete();
                DB::table('sales_return_items')->delete();
                DB::table('quotations')->delete();
                DB::table('quotation_items')->delete();
            }

            // 3. Purchase
            if ($this->wipePurchase) {
                DB::table('purchase_orders')->delete();
                DB::table('purchase_order_items')->delete();
                DB::table('purchase_queues')->delete();
                DB::table('purchase_queue_fulfillments')->delete();
                DB::table('purchase_receipts')->delete();
                DB::table('purchase_receipt_items')->delete();
                DB::table('purchase_returns')->delete();
                DB::table('purchase_return_items')->delete();
                DB::table('purchase_payments')->delete();
            }

            // 4. Inventory
            if ($this->wipeInventory) {
                DB::table('stock_movements')->delete();
                DB::table('stock_adjustments')->delete();
                DB::table('stock_transfers')->delete();
                DB::table('stock_transfer_items')->delete();
                DB::table('inventory_requests')->delete();
                DB::table('item_warehouse')->update(['stock' => 0]);
            }

            // 5. Production
            if ($this->wipeProduction) {
                DB::table('production_orders')->delete();
                DB::table('production_order_histories')->delete();
            }

            // 5.5 Workspace
            if ($this->wipeWorkspace) {
                DB::table('task_subtasks')->delete();
                DB::table('task_comments')->delete();
                DB::table('task_attachments')->delete();
                DB::table('task_activities')->delete();
                DB::table('task_time_logs')->delete();
                DB::table('task_assignee')->delete();
                DB::table('task_label')->delete();
                DB::table('task_labels')->delete();
                DB::table('tasks')->delete();
                DB::table('workspace_columns')->delete();
                DB::table('user_workspace')->delete();
                DB::table('workspaces')->delete();
            }

            // 6. Master Data
            if ($this->wipeMasterItems) {
                DB::table('items')->delete();
                DB::table('brands')->delete();
                DB::table('types')->delete();
                DB::table('units')->delete();
            }
            if ($this->wipeMasterCategories) {
                DB::table('categories')->delete();
                DB::table('sub_categories')->delete();
            }
            if ($this->wipeMasterCustomers) {
                DB::table('customers')->delete();
            }
            if ($this->wipeMasterSuppliers) {
                DB::table('vendors')->delete();
            }
            if ($this->wipeMasterWarehouses) {
                DB::table('warehouses')->delete();
                DB::table('item_warehouse')->delete();
            }

            // 6.b CMS Data (Optional, we'll keep it with items for now or separate it later if needed, we'll put it in Categories for now or just truncate it with categories)
            if ($this->wipeMasterCategories) {
                DB::table('cms_posts')->delete();
                DB::table('cms_categories')->delete();
            }

            // 7. Users
            if ($this->wipeUsers) {
                // Hapus semua user kecuali yang punya role Super Admin
                User::whereDoesntHave('roles', function($q){
                    $q->where('name', 'Super Admin');
                })->delete();
            }

            // 8. Images
            if ($this->wipeImageItems) {
                if (Storage::disk('public')->exists('items')) Storage::disk('public')->deleteDirectory('items');
                if (Storage::disk('public')->exists('brands')) Storage::disk('public')->deleteDirectory('brands');
            }
            if ($this->wipeImageSalesPayments) {
                if (Storage::disk('public')->exists('sales_payments')) Storage::disk('public')->deleteDirectory('sales_payments');
            }
            if ($this->wipeImagePurchasePayments) {
                if (Storage::disk('public')->exists('purchase_payments')) Storage::disk('public')->deleteDirectory('purchase_payments');
            }
            if ($this->wipeImageReceipts) {
                if (Storage::disk('public')->exists('receipts')) Storage::disk('public')->deleteDirectory('receipts');
                if (Storage::disk('public')->exists('custom_attachments')) Storage::disk('public')->deleteDirectory('custom_attachments');
            }
            if ($this->wipeImageProfiles) {
                $dirs = ['avatars', 'customers', 'vendors', 'warehouses'];
                foreach ($dirs as $dir) {
                    if (Storage::disk('public')->exists($dir)) Storage::disk('public')->deleteDirectory($dir);
                }
            }
            
            \Flux::toast('Operasi pembersihan data berhasil dieksekusi!', variant: 'success');
            
            $this->reset([
                'wipeFinance', 'wipeSales', 'wipePurchase', 'wipeInventory', 'wipeProduction', 'wipeWorkspace',
                'wipeMasterItems', 'wipeMasterCategories', 'wipeMasterWarehouses', 'wipeMasterCustomers', 'wipeMasterSuppliers', 
                'wipeImageItems', 'wipeImageSalesPayments', 'wipeImagePurchasePayments', 'wipeImageReceipts', 'wipeImageProfiles', 
                'wipeUsers', 'confirmPassword'
            ]);
            $this->loadDataCounts();
            
            // Reload halaman secara penuh agar seluruh state Livewire (termasuk floating menu) ikut kereset
            $this->js('setTimeout(() => window.location.reload(), 1500)');
            
        } catch (\Exception $e) {
            $message = $e->getMessage();
            if (str_contains($message, 'foreign key constraint failed') || str_contains($message, 'Integrity constraint violation')) {
                \Flux::toast('Gagal: Tidak dapat menghapus data Master karena masih ada data Transaksi yang terikat. Harap hapus transaksi terkait terlebih dahulu.', variant: 'danger');
            } else {
                \Flux::toast('Terjadi kesalahan: ' . $message, variant: 'danger');
            }
        }
    }

    public function loadDataCounts() {
        $this->counts = [
            // Transactions
            'sales' => DB::table('sales_orders')->count() + DB::table('sales_payments')->count() + DB::table('sales_returns')->count() + DB::table('quotations')->count(),
            'purchase' => DB::table('purchase_orders')->count() + DB::table('purchase_receipts')->count() + DB::table('purchase_payments')->count() + DB::table('purchase_returns')->count() + DB::table('purchase_queues')->count(),
            'inventory' => DB::table('stock_movements')->count() + DB::table('stock_adjustments')->count() + DB::table('stock_transfers')->count() + DB::table('inventory_requests')->count(),
            'production' => DB::table('production_orders')->count() + DB::table('production_order_histories')->count(),
            'finance' => DB::table('finance_transactions')->count() + DB::table('finance_transfers')->count(),
            'workspace' => DB::table('workspaces')->count() + DB::table('tasks')->count(),
            
            // Master Data
            'master_items' => DB::table('items')->count() + DB::table('brands')->count() + DB::table('types')->count() + DB::table('units')->count(),
            'master_categories' => DB::table('categories')->count() + DB::table('sub_categories')->count(),
            'master_warehouses' => DB::table('warehouses')->count(),
            'master_customers' => DB::table('customers')->count(),
            'master_suppliers' => DB::table('vendors')->count(),
            'users' => User::whereDoesntHave('roles', function($q) { $q->where('name', 'Super Admin'); })->count(),

            // Images (File counts)
            'img_items' => count(Storage::disk('public')->allFiles('items')) + count(Storage::disk('public')->allFiles('brands')),
            'img_sales_pay' => count(Storage::disk('public')->allFiles('sales_payments')),
            'img_purchase_pay' => count(Storage::disk('public')->allFiles('purchase_payments')),
            'img_receipts' => count(Storage::disk('public')->allFiles('receipts')) + count(Storage::disk('public')->allFiles('custom_attachments')),
            'img_profiles' => count(Storage::disk('public')->allFiles('avatars')) + count(Storage::disk('public')->allFiles('customers')) + count(Storage::disk('public')->allFiles('vendors')) + count(Storage::disk('public')->allFiles('warehouses')),
        ];
    }
};
?>

<x-pages::settings.layout
    heading="Sistem & Zona Bahaya"
    subheading="Kelola cadangan database (Backup) dan pembersihan data transaksi untuk keperluan reset pabrik.">

        <div x-data="{ tab: @js(in_array(request()->query('tab'), ['general', 'backup', 'update', 'danger']) ? request()->query('tab') : 'general') }" class="space-y-6">
        <!-- Tab Navigation -->
        <div class="flex border-b border-zinc-200 dark:border-zinc-700 overflow-x-auto hide-scrollbar">
            <button @click="tab = 'general'" :class="tab === 'general' ? 'border-indigo-500 text-indigo-600' : 'border-transparent text-zinc-500 hover:text-zinc-700'" class="whitespace-nowrap py-3 px-4 border-b-2 font-medium text-sm transition-colors">Umum</button>
            <button @click="tab = 'backup'" :class="tab === 'backup' ? 'border-indigo-500 text-indigo-600' : 'border-transparent text-zinc-500 hover:text-zinc-700'" class="whitespace-nowrap py-3 px-4 border-b-2 font-medium text-sm transition-colors">Backup & Cloud</button>
            <button @click="tab = 'update'" :class="tab === 'update' ? 'border-indigo-500 text-indigo-600' : 'border-transparent text-zinc-500 hover:text-zinc-700'" class="whitespace-nowrap py-3 px-4 border-b-2 font-medium text-sm transition-colors">Pembaruan Sistem</button>
            <button @click="tab = 'danger'" :class="tab === 'danger' ? 'border-red-500 text-red-600' : 'border-transparent text-zinc-500 hover:text-zinc-700'" class="whitespace-nowrap py-3 px-4 border-b-2 font-medium text-sm transition-colors">Zona Bahaya</button>
        </div>
        
        <div class="space-y-10 relative">
        
        {{-- BACKUP SECTION --}}
        <div x-show="tab === 'backup'" x-transition.opacity.duration.300ms style="display: none;">
        <section>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-4">
                <div>
                    <h3 class="text-base font-semibold text-zinc-900 dark:text-white">Cadangkan Database</h3>
                    <p class="text-sm text-zinc-500">Buat salinan data Anda sebagai jaring pengaman.</p>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <!-- Upload Input -->
                    <div class="relative flex items-center"
                         x-data="{ isUploading: false, progress: 0, fileSize: null }"
                         x-on:livewire-upload-start="isUploading = true; progress = 0"
                         x-on:livewire-upload-finish="isUploading = false"
                         x-on:livewire-upload-error="isUploading = false; alert('Gagal mengunggah file. Ukuran file (' + fileSize + ' MB) mungkin melebihi batas maksimal (upload_max_filesize) di server Anda, atau batas post_max_size PHP.')"
                         x-on:livewire-upload-progress="progress = $event.detail.progress">
                        <label class="cursor-pointer bg-zinc-100 hover:bg-zinc-200 dark:bg-zinc-800 dark:hover:bg-zinc-700 text-zinc-700 dark:text-zinc-300 text-sm font-medium h-8 px-3 rounded-lg border border-zinc-200 dark:border-zinc-700 transition-colors flex items-center gap-2 whitespace-nowrap shadow-sm">
                            <flux:icon.arrow-up-tray class="w-4 h-4" />
                            <span>Unggah (.zip)</span>
                            <input type="file" wire:model="uploadedBackupFile" class="hidden" accept=".zip,.sqlite" 
                                x-on:change="fileSize = $event.target.files.length ? ($event.target.files[0].size / 1024 / 1024).toFixed(1) : null" />
                        </label>
                        
                        <!-- Progress Bar (Alpine) -->
                        <div x-show="isUploading" class="absolute right-0 -bottom-8 w-[150px]" style="display: none;">
                            <div class="w-full bg-zinc-200 dark:bg-zinc-700 rounded-full h-1.5">
                                <div class="bg-accent h-1.5 rounded-full transition-all duration-150" x-bind:style="`width: ${progress}%`"></div>
                            </div>
                            <div class="text-[10px] text-zinc-500 text-right mt-1 font-medium" 
                                x-text="progress === 100 ? 'Memproses... mohon tunggu' : `Mengunggah... ${progress}% ` + (fileSize ? `(${fileSize} MB)` : '')">
                            </div>
                        </div>

                        @error('uploadedBackupFile') <div class="absolute right-0 -bottom-6 w-max text-xs font-semibold text-red-500">{{ $message }}</div> @enderror
                    </div>

                    <flux:button wire:click="createBackup" variant="primary" icon="document-duplicate" size="sm">
                        Buat Backup Sekarang
                    </flux:button>
                </div>
            </div>

            <div class="border border-zinc-200 dark:border-zinc-700 rounded-xl overflow-hidden bg-white dark:bg-zinc-900">
                <table class="w-full text-sm text-left">
                    <thead class="bg-zinc-50 dark:bg-zinc-800 text-zinc-500 dark:text-zinc-400">
                        <tr>
                            <th class="px-4 py-3 font-medium">Nama File</th>
                            <th class="px-4 py-3 font-medium">Tanggal</th>
                            <th class="px-4 py-3 font-medium">Ukuran</th>
                            <th class="px-4 py-3 font-medium text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                        @forelse($backups as $backup)
                            <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                                <td class="px-4 py-3 font-mono text-xs">{{ $backup['name'] }}</td>
                                <td class="px-4 py-3">{{ $backup['date'] }}</td>
                                <td class="px-4 py-3">{{ $backup['size'] }}</td>
                                <td class="px-4 py-3 text-right">
                                    <div class="flex items-center justify-end gap-2">
                                        <flux:button as="a" href="{{ route('settings.backup.download', $backup['name']) }}" variant="subtle" size="sm" class="!px-2" tooltip="Download ke Komputer">
                                            <flux:icon.arrow-down-tray class="w-4 h-4 text-zinc-500" />
                                        </flux:button>
                                        <flux:button wire:click="restoreBackup('{{ $backup['name'] }}')" wire:confirm="PERINGATAN: Me-restore sistem ini akan MENIMPA dan MENGHAPUS semua database dan gambar saat ini. Anda yakin?" variant="subtle" size="sm" icon="arrow-path">
                                            Restore
                                        </flux:button>
                                        <flux:button wire:click="deleteBackup('{{ $backup['name'] }}')" wire:confirm="Hapus file backup ini?" variant="danger" size="sm" class="!px-2">
                                            <flux:icon.trash class="w-4 h-4" />
                                        </flux:button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-8 text-center text-zinc-500">
                                    Belum ada file backup. Sangat disarankan untuk membuat backup sebelum mereset data.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        </div>

        {{-- SYSTEM CAPACITY SECTION --}}
        <div x-show="tab === 'general'" x-transition.opacity.duration.300ms>
        <section>
            <livewire:system-capacity-widget />
        </section>
        </div>

        {{-- DOCUMENT FORMAT SECTION --}}
        <div x-show="tab === 'general'" x-transition.opacity.duration.300ms>
        <section>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-4">
                <div>
                    <h3 class="text-base font-semibold text-zinc-900 dark:text-white">Format Dokumen</h3>
                    <p class="text-sm text-zinc-500">Sesuaikan awalan (prefix) nomor untuk transaksi penjualan.</p>
                </div>
            </div>
            
            <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 rounded-xl p-5">
                <div class="max-w-md space-y-4">
                    <flux:input wire:model.defer="salesOrderPrefix" label="Prefix Sales Order" placeholder="Contoh: ODM-" description="Format nomor nota otomatis untuk penjualan baru." />
                    <flux:button wire:click="saveFormatSettings" variant="primary" size="sm">Simpan Format</flux:button>
                </div>
            </div>
        </section>
        </div>

        {{-- SYSTEM UPDATE SECTION --}}
        <div x-show="tab === 'update'" x-transition.opacity.duration.300ms style="display: none;">
        <section>
            <div class="bg-indigo-50/50 dark:bg-indigo-900/10 border border-indigo-200 dark:border-indigo-900/50 rounded-xl p-6">
                <div class="flex flex-col md:flex-row gap-6">
                    <div class="w-full md:w-1/3">
                        <div class="flex items-center gap-2 mb-2">
                            <div class="bg-indigo-100 dark:bg-indigo-900/30 p-2 rounded-full shrink-0">
                                <flux:icon.arrow-path class="w-5 h-5 text-indigo-600 dark:text-indigo-400" />
                            </div>
                            <h3 class="text-lg font-bold text-indigo-800 dark:text-indigo-300">Pembaruan Sistem</h3>
                        </div>
                        <p class="text-sm text-indigo-700/80 dark:text-indigo-400/80 mb-4">
                            Perbarui sistem langsung dari repositori GitHub. Sistem akan otomatis melakukan backup sebelum memperbarui file.
                        </p>
                        
                        <div class="space-y-4 bg-white dark:bg-zinc-900 p-4 rounded-lg border border-indigo-100 dark:border-indigo-900/30">
                            <flux:input wire:model.defer="githubRepo" label="Repository GitHub" placeholder="Contoh: user/repo" />
                            
                            @if(count($availableBranches) > 0)
                                <flux:select wire:model.defer="githubBranch" label="Pilih Branch">
                                    @foreach($availableBranches as $branch)
                                        <flux:select.option value="{{ $branch }}">{{ $branch }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                            @else
                                <flux:input wire:model.defer="githubBranch" label="Branch" placeholder="Contoh: main" />
                                <div class="text-xs text-amber-600 mt-1">Daftar branch otomatis gagal dimuat. Ketik manual.</div>
                            @endif

                            <flux:input
                                wire:model.defer="systemPublicPath"
                                label="Path Public Hosting (Opsional)"
                                placeholder="{{ $_SERVER['DOCUMENT_ROOT'] ?? '/home/user/public_html' }}"
                                description="Kosongkan untuk deteksi otomatis Document Root aktif ({{ $_SERVER['DOCUMENT_ROOT'] ?? public_path() }})."
                            />

                            <flux:button wire:click="saveAutoBackupSettings" variant="outline" size="sm" class="w-full">Simpan & Muat Branch</flux:button>
                        </div>
                    </div>
                    
                    <div class="w-full md:w-2/3">
                        <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 rounded-lg p-5 h-full flex flex-col justify-center">
                            
                            @if(!$updateCheckResult)
                                <div class="text-center space-y-4">
                                    <flux:icon.cloud-arrow-down class="w-12 h-12 text-zinc-300 mx-auto" />
                                    <div>
                                        <p class="font-medium text-zinc-900 dark:text-white">Belum Mengecek Pembaruan</p>
                                        <p class="text-sm text-zinc-500">Cek apakah ada pembaruan kode terbaru di GitHub.</p>
                                    </div>
                                    <flux:button wire:click="checkSystemUpdate" variant="primary">Cek Pembaruan</flux:button>
                                </div>
                            @else
                                @php
                                    $recentCommits = $updateCheckResult['commits'] ?? [];
                                    $activeCommit = collect($recentCommits)->firstWhere('sha', $selectedCommitSha) ?? ($recentCommits[0] ?? null);
                                    $isSelectedInstalled = $activeCommit ? !empty($activeCommit['is_installed']) : !empty($updateCheckResult['is_up_to_date']);
                                    $isSelectedLatest = $activeCommit && !empty($recentCommits[0]['sha']) && $activeCommit['sha'] === $recentCommits[0]['sha'];
                                    $actionButtonLabel = $isSelectedInstalled
                                        ? 'Pasang Ulang Versi Ini'
                                        : ($isSelectedLatest ? 'Perbarui ke Versi Terbaru' : 'Pasang / Rollback ke Commit Ini');
                                @endphp

                                <div class="space-y-4">
                                    <div class="flex items-start justify-between gap-3">
                                        <div>
                                            @if(!empty($updateCheckResult['is_up_to_date']))
                                                <h4 class="font-bold text-zinc-900 dark:text-white flex items-center gap-2">
                                                    <flux:icon.check-circle class="w-5 h-5 text-emerald-500" /> Sistem Sudah Versi Terbaru
                                                </h4>
                                                <p class="text-xs text-zinc-500 mt-1">
                                                    Branch <span class="font-semibold text-zinc-700 dark:text-zinc-300">{{ $githubBranch }}</span>. Anda tetap dapat memilih commit lain di bawah untuk memasang ulang atau rollback.
                                                </p>
                                            @else
                                                <h4 class="font-bold text-zinc-900 dark:text-white flex items-center gap-2">
                                                    <flux:icon.sparkles class="w-5 h-5 text-indigo-500" /> Pembaruan Tersedia!
                                                </h4>
                                                <p class="text-xs text-zinc-500 mt-1">
                                                    Pilih salah satu dari {{ count($recentCommits) }} commit terakhir di branch <span class="font-semibold text-zinc-700 dark:text-zinc-300">{{ $githubBranch }}</span> untuk dipasang.
                                                </p>
                                            @endif
                                        </div>
                                        <flux:button wire:click="checkSystemUpdate" variant="subtle" size="sm" icon="arrow-path" class="shrink-0">Cek Ulang</flux:button>
                                    </div>

                                    {{-- Daftar 2–4 Commit Terakhir yang Bisa Dipilih --}}
                                    <div class="space-y-2" role="radiogroup" aria-label="Pilih Commit Pembaruan">
                                        @forelse($recentCommits as $idx => $commit)
                                            @php
                                                $isSelected = $selectedCommitSha === $commit['sha'];
                                            @endphp
                                            <label
                                                wire:key="commit-option-{{ $commit['sha'] }}"
                                                class="flex items-start gap-3 p-3 rounded-xl border transition-all cursor-pointer {{ $isSelected ? 'border-indigo-500 bg-indigo-50/70 dark:bg-indigo-950/30 ring-1 ring-indigo-500/30' : 'border-zinc-200 dark:border-zinc-700/80 hover:border-zinc-300 dark:hover:border-zinc-600 bg-zinc-50/60 dark:bg-zinc-800/40' }}"
                                            >
                                                <input
                                                    type="radio"
                                                    name="selectedCommitSha"
                                                    wire:model.live="selectedCommitSha"
                                                    value="{{ $commit['sha'] }}"
                                                    class="mt-1 text-indigo-600 focus:ring-indigo-500"
                                                />
                                                <div class="flex-1 min-w-0">
                                                    <div class="flex items-center flex-wrap gap-1.5">
                                                        <span class="px-1.5 py-0.5 rounded bg-zinc-200/80 dark:bg-zinc-700 font-mono text-[11px] font-bold text-zinc-800 dark:text-zinc-200">
                                                            {{ $commit['short_sha'] }}
                                                        </span>
                                                        @if($idx === 0)
                                                            <span class="px-1.5 py-0.5 rounded bg-indigo-100 dark:bg-indigo-900/50 text-indigo-700 dark:text-indigo-300 text-[10px] font-bold uppercase tracking-wide">Terbaru</span>
                                                        @endif
                                                        @if(!empty($commit['is_installed']))
                                                            <span class="px-1.5 py-0.5 rounded bg-emerald-100 dark:bg-emerald-900/50 text-emerald-700 dark:text-emerald-300 text-[10px] font-bold uppercase tracking-wide">Terpasang</span>
                                                        @endif
                                                        <span class="text-xs font-semibold text-zinc-900 dark:text-zinc-100 truncate">
                                                            {{ $commit['title'] }}
                                                        </span>
                                                    </div>
                                                    <div class="mt-1 flex items-center flex-wrap gap-2 text-[11px] text-zinc-500 dark:text-zinc-400">
                                                        <span>{{ $commit['author'] }}</span>
                                                        <span>&bull;</span>
                                                        <span>{{ $commit['date'] ? \Carbon\Carbon::parse($commit['date'])->timezone('Asia/Jakarta')->format('d M Y H:i') . ' WIB' : '-' }}</span>
                                                        @if(!empty($commit['url']))
                                                            <a href="{{ $commit['url'] }}" target="_blank" rel="noopener noreferrer" class="text-indigo-600 dark:text-indigo-400 hover:underline inline-flex items-center gap-0.5" @click.stop>
                                                                Lihat di GitHub
                                                            </a>
                                                        @endif
                                                    </div>
                                                </div>
                                            </label>
                                        @empty
                                            <div class="bg-zinc-50 dark:bg-zinc-800 rounded-md p-4 border border-zinc-100 dark:border-zinc-700 font-mono text-sm">
                                                <div class="text-zinc-600 dark:text-zinc-400 mb-2 truncate">
                                                    <span class="font-semibold">Pesan:</span> "{{ $updateCheckResult['commit_message'] }}"
                                                </div>
                                                <div class="text-zinc-500 text-xs">
                                                    <span class="font-semibold">SHA Terbaru:</span> {{ substr($updateCheckResult['commit_sha'], 0, 7) }} &bull;
                                                    <span class="font-semibold">Tanggal:</span> {{ \Carbon\Carbon::parse($updateCheckResult['date'])->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB
                                                </div>
                                            </div>
                                        @endforelse
                                    </div>

                                    {{-- Stepper Listener & Tombol Eksekusi --}}
                                    <div x-data="{
                                        init() {
                                            Livewire.on('run-update-step', (data) => {
                                                setTimeout(() => {
                                                    $wire.executeUpdateStep(data.step);
                                                }, 450);
                                            });
                                        }
                                    }">
                                        <div class="pt-3 border-t border-zinc-200 dark:border-zinc-700 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                            <div class="flex flex-wrap items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                                                <span>
                                                    Target: <span class="font-mono font-bold text-zinc-800 dark:text-zinc-200">{{ $activeCommit['short_sha'] ?? substr($selectedCommitSha ?: ($updateCheckResult['commit_sha'] ?? ''), 0, 7) }}</span>
                                                </span>
                                                <span class="text-zinc-300 dark:text-zinc-700">&bull;</span>
                                                <label class="inline-flex items-center gap-1.5">
                                                    <span>Hitung Mundur:</span>
                                                    <select wire:model.live="gracePeriodSeconds" class="rounded-md border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-2 py-1 text-xs font-semibold text-zinc-800 dark:text-zinc-200">
                                                        <option value="0">Langsung (0 dtk)</option>
                                                        <option value="30">30 Detik (Disarankan)</option>
                                                        <option value="60">60 Detik</option>
                                                    </select>
                                                </label>
                                            </div>
                                            <flux:button
                                                wire:click="startStepUpdate"
                                                wire:confirm="{{ $gracePeriodSeconds > 0 ? 'Sistem akan mengirim peringatan hitung mundur ' . $gracePeriodSeconds . ' detik ke pengguna lain sebelum mengaktifkan Mode Pemeliharaan & memasang commit ' . ($activeCommit['short_sha'] ?? '') . '. Lanjutkan?' : 'PERINGATAN: Sistem akan langsung mengaktifkan Mode Pemeliharaan, mengunci login/pengguna lain, membuat backup otomatis, dan memasang kode commit ' . ($activeCommit['short_sha'] ?? '') . '. Lanjutkan?' }}"
                                                variant="{{ $isSelectedLatest && !$isSelectedInstalled ? 'primary' : 'outline' }}"
                                                icon="arrow-down-tray"
                                                class="shrink-0"
                                            >
                                                {{ $actionButtonLabel }}
                                            </flux:button>
                                        </div>

                                        @if($updateError && !$showUpdateOverlay)
                                            <div class="mt-3 p-4 bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800 rounded-lg text-red-700 dark:text-red-300 text-xs">
                                                <div class="font-bold mb-1 flex items-center gap-1.5">
                                                    <flux:icon.exclamation-triangle class="w-4 h-4" /> Proses Pembaruan Gagal
                                                </div>
                                                <div>{{ $updateError }}</div>
                                            </div>
                                        @endif
                                    </div>

                                    @if(count($updateHistory) > 0)
                                        <div class="pt-3 border-t border-zinc-100 dark:border-zinc-800">
                                            <div class="text-[11px] font-semibold uppercase tracking-wider text-zinc-400 mb-2">Riwayat Pembaruan Terakhir</div>
                                            <div class="space-y-1.5">
                                                @foreach(array_slice($updateHistory, 0, 3) as $hist)
                                                    <div class="flex items-center justify-between text-xs bg-zinc-50 dark:bg-zinc-800/50 px-3 py-1.5 rounded-lg border border-zinc-200/70 dark:border-zinc-700/60">
                                                        <div class="flex items-center gap-2 min-w-0">
                                                            <span class="w-2 h-2 rounded-full shrink-0 {{ ($hist['status'] ?? '') === 'success' ? 'bg-emerald-500' : 'bg-rose-500' }}"></span>
                                                            <span class="font-mono font-semibold text-zinc-700 dark:text-zinc-200">{{ ($hist['from_sha'] ?? '?') . ' -> ' . ($hist['to_sha'] ?? '?') }}</span>
                                                            @if(!empty($hist['note']))
                                                                <span class="text-zinc-500 truncate">{{ $hist['note'] }}</span>
                                                            @endif
                                                        </div>
                                                        <span class="text-[11px] text-zinc-400 shrink-0 ml-2">{{ !empty($hist['at']) ? \Carbon\Carbon::parse($hist['at'])->timezone('Asia/Jakarta')->format('d M H:i') : '' }}</span>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            @endif
                            
                        </div>
                    </div>
                </div>
            </div>
        </section>
        </div>

        {{-- AUTO BACKUP SETTINGS SECTION --}}
        <div x-show="tab === 'backup'" x-transition.opacity.duration.300ms style="display: none;">
        <section>
            <form wire:submit="saveAutoBackupSettings" class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 rounded-xl p-6">
                <div class="flex items-center justify-between mb-6">
                    <div>
                        <h3 class="text-base font-semibold text-zinc-900 dark:text-white">Pengaturan Backup Otomatis</h3>
                        <p class="text-sm text-zinc-500">Jadwalkan backup otomatis (Cron) dan tentukan usia retensi penghapusan (Auto-Clean).</p>
                    </div>
                    <flux:switch wire:model.live="autoBackupEnabled" />
                </div>
                
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6 transition-opacity {{ $autoBackupEnabled ? 'opacity-100' : 'opacity-50 pointer-events-none' }}">
                    <flux:select wire:model.live="autoBackupSchedule" label="Frekuensi">
                        <option value="daily">Harian</option>
                        <option value="weekly">Mingguan</option>
                        <option value="monthly">Bulanan</option>
                    </flux:select>
                    
                    <flux:input type="time" wire:model.live="autoBackupTime" label="Jam Eksekusi" />
                    
                    <flux:input type="number" min="1" max="365" wire:model.live="autoBackupRetention" label="Simpan Selama (Hari)" />
                </div>

                <div class="mt-4 transition-opacity {{ $autoBackupEnabled ? 'opacity-100' : 'opacity-50 pointer-events-none' }}">
                    <label class="inline-flex items-center gap-2.5 text-sm text-zinc-700 dark:text-zinc-300 cursor-pointer">
                        <flux:checkbox wire:model.live="autoCleanDrive" />
                        <span>Ikut bersihkan file backup lama di Google Drive sesuai masa retensi di atas</span>
                    </label>
                </div>
                
                <div class="mt-6 flex justify-end">
                    <flux:button type="submit" :variant="$this->hasUnsavedChanges() ? 'primary' : 'outline'" icon="check" size="sm" :disabled="!$this->hasUnsavedChanges()">Simpan Jadwal</flux:button>
                </div>

                @if($autoBackupEnabled)
                <div class="mt-6 pt-6 border-t border-zinc-200 dark:border-zinc-700 transition-opacity">
                    <p class="text-sm font-semibold text-zinc-900 dark:text-white mb-2">Panduan Integrasi Server (cPanel / VPS)</p>
                    <p class="text-xs text-zinc-500 mb-3">Salin dan tempel perintah Master Cron Job di bawah ini ke pengaturan server Anda. Pengaturan ini hanya perlu ditambahkan <strong>satu kali saja</strong>:</p>
                    
                    <div class="relative group mt-3">
                        <flux:input 
                            readonly 
                            value="cd {{ base_path() }} && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1"
                            class="font-mono text-xs !bg-zinc-50 dark:!bg-zinc-800"
                        />
                        <div class="absolute inset-y-0 right-1 flex items-center">
                            <flux:button 
                                variant="subtle" 
                                size="sm" 
                                icon="clipboard-document" 
                                class="!px-2 h-8"
                                onclick="navigator.clipboard.writeText('cd {{ addslashes(base_path()) }} && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1'); alert('Disalin ke clipboard!')"
                                tooltip="Salin"
                            />
                        </div>
                    </div>

                    <details class="mt-4 border border-zinc-200 dark:border-zinc-700 rounded-lg p-3 bg-zinc-50/50 dark:bg-zinc-800/20 text-sm cursor-pointer [&_summary::-webkit-details-marker]:hidden">
                        <summary class="font-medium text-zinc-700 dark:text-zinc-300 flex items-center justify-between">
                            Lihat Panduan Pemasangan (cPanel)
                            <flux:icon.chevron-down class="w-4 h-4 text-zinc-400 transition-transform duration-200 group-open:-rotate-180" />
                        </summary>
                        <div class="mt-3 pt-3 border-t border-zinc-200 dark:border-zinc-700 text-zinc-600 dark:text-zinc-400 space-y-2 cursor-auto">
                            <p><strong>Langkah 1:</strong> Login ke dashboard cPanel *hosting* Anda.</p>
                            <p><strong>Langkah 2:</strong> Gulir ke bawah ke bagian <em>Advanced</em> dan temukan menu <strong>Cron Jobs</strong>.</p>
                            <p><strong>Langkah 3:</strong> Pada bagian <em>Common Settings</em>, pilih opsi <strong>Once Per Minute (* * * * *)</strong>.</p>
                            <p><strong>Langkah 4:</strong> Salin perintah yang telah di-<em>generate</em> di atas dan tempelkan ke dalam kotak isian <strong>Command</strong>.</p>
                            <p><strong>Langkah 5:</strong> Klik tombol <strong>Add New Cron Job</strong>. Selesai!</p>
                            <p class="text-xs text-blue-600 dark:text-blue-400 mt-2 italic">* Catatan: Anda hanya perlu melakukan pengaturan ini satu kali. Seluruh jadwal Backup Anda akan diatur langsung dari halaman ini oleh sistem.</p>
                        </div>
                    </details>
                </div>
                @endif
            </form>
        </section>
        </div>

        {{-- TELEGRAM BACKUP SECTION --}}
        @php
            $telegramService = app(\App\Services\TelegramBackupService::class);
            $isTelegramReady = trim((string) $telegramBotToken) !== '' && trim((string) $telegramChatId) !== '';
        @endphp
        <div x-show="tab === 'backup'" x-transition.opacity.duration.300ms style="display: none;">
        <section>
            <form wire:submit="saveAutoBackupSettings" class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 rounded-xl p-6">
                <div class="flex items-center justify-between gap-4 mb-6">
                    <div>
                        <div class="flex items-center flex-wrap gap-2">
                            <h3 class="text-base font-semibold text-zinc-900 dark:text-white">Kirim Backup ke Telegram</h3>
                            <flux:badge size="sm" color="indigo">Direkomendasikan</flux:badge>
                            @if($isTelegramReady)
                                <flux:badge size="sm" variant="success" icon="check-circle">Siap Mengirim</flux:badge>
                            @else
                                <flux:badge size="sm" variant="warning" icon="exclamation-circle">Belum Diatur</flux:badge>
                            @endif
                        </div>
                        <p class="text-sm text-zinc-500 mt-1">Kirim file backup database &amp; gambar langsung ke Telegram Owner/Grup IT tanpa setting domain atau Google Console.</p>
                    </div>
                    <flux:switch wire:model.live="telegramBackupEnabled" />
                </div>

                <div class="space-y-5 transition-opacity {{ $telegramBackupEnabled ? 'opacity-100' : 'opacity-60' }}">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <flux:input
                            type="password"
                            wire:model.live="telegramBotToken"
                            label="Telegram Bot Token"
                            placeholder="1234567890:AAHxxxxxxxxxxxxxxxxxxxxxxxx"
                            description="Dapatkan dari @BotFather di Telegram (perintah /newbot)."
                        />

                        <div>
                            <flux:input
                                wire:model.live="telegramChatId"
                                label="Telegram Chat ID Tujuan"
                                placeholder="Contoh: 123456789 atau -1001234567890"
                                description="Bisa lebih dari satu tujuan, pisahkan dengan koma (,)."
                            />
                            <div class="mt-2">
                                <flux:button type="button" wire:click="detectTelegramChats" variant="outline" icon="magnifying-glass" size="xs">
                                    Deteksi Chat ID Otomatis
                                </flux:button>
                            </div>
                        </div>
                    </div>

                    @if(count($detectedTelegramChats) > 0)
                        <div class="p-3 rounded-xl bg-indigo-50/70 dark:bg-indigo-950/30 border border-indigo-200 dark:border-indigo-800/60 space-y-2">
                            <div class="text-xs font-semibold text-indigo-900 dark:text-indigo-200">Chat Telegram Terdeteksi (klik untuk memilih):</div>
                            <div class="flex flex-wrap gap-2">
                                @foreach($detectedTelegramChats as $chat)
                                    <button
                                        type="button"
                                        wire:click="selectDetectedTelegramChat('{{ $chat['id'] }}')"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white dark:bg-zinc-900 border border-indigo-200 dark:border-indigo-700 text-xs font-medium text-zinc-800 dark:text-zinc-200 hover:border-indigo-500 transition-colors shadow-xs"
                                    >
                                        <span>{{ $chat['title'] }}</span>
                                        <span class="font-mono text-[11px] text-zinc-400">({{ $chat['id'] }} &bull; {{ $chat['type'] }})</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <flux:select wire:model.live="telegramBackupMode" label="Isi File Backup untuk Telegram">
                        <option value="all">Database &amp; Gambar Lengkap (Otomatis dipecah per 45 MB jika besar)</option>
                        <option value="database_only">Database Saja (.zip ringan, tanpa gambar)</option>
                    </flux:select>

                    <details class="border border-sky-200 dark:border-sky-800/60 rounded-xl p-4 bg-sky-50/60 dark:bg-sky-950/20 text-xs text-zinc-700 dark:text-zinc-300" {{ !$isTelegramReady ? 'open' : '' }}>
                        <summary class="cursor-pointer font-semibold text-sky-900 dark:text-sky-200 flex items-center justify-between">
                            <span>Panduan Setup Telegram Backup (Cukup 1 Menit, Tanpa Edit .env)</span>
                            <span class="text-[11px] font-normal text-sky-700 dark:text-sky-300">{{ $isTelegramReady ? 'Klik untuk lihat panduan' : 'Ikuti 4 langkah di bawah' }}</span>
                        </summary>
                        <div class="mt-3 pt-3 border-t border-sky-200/70 dark:border-sky-800/50 space-y-3 leading-relaxed">
                            <ol class="list-decimal list-inside space-y-2">
                                <li>
                                    <strong>Buat Bot Telegram:</strong> Buka Telegram, cari <strong>@BotFather</strong> &rarr; kirim perintah <code class="px-1 py-0.5 rounded bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700">/newbot</code> &rarr; isi nama bot &amp; username (harus berakhiran <code>bot</code>, mis. <code>tokoku_backup_bot</code>) &rarr; salin <strong>HTTP API Token</strong> ke kolom <em>Telegram Bot Token</em> di atas.
                                </li>
                                <li>
                                    <strong>Aktifkan Chat Tujuan:</strong>
                                    <ul class="list-disc list-inside ml-4 mt-1 space-y-0.5 text-zinc-600 dark:text-zinc-400">
                                        <li><strong>Chat Pribadi:</strong> Buka link bot Anda (<code>t.me/username_bot</code>) lalu klik tombol <strong>Start</strong>.</li>
                                        <li><strong>Grup Perusahaan (Disarankan):</strong> Masukkan bot ke grup backup IT/Owner, jadikan bot sebagai <strong>Admin Grup</strong> (atau kirim perintah <code>/start</code> di grup) agar sistem dapat mendeteksi ID grupnya.</li>
                                    </ul>
                                </li>
                                <li>
                                    <strong>Deteksi &amp; Uji Coba:</strong> Klik tombol <strong>Deteksi Chat ID Otomatis</strong> &rarr; klik nama/grup yang muncul &rarr; nyalakan saklar di kanan atas &rarr; klik <strong>Test Kirim Telegram</strong> &rarr; lalu klik <strong>Simpan Konfigurasi</strong>.
                                </li>
                                <li>
                                    <strong>Cara Restore Jika Dibutuhkan:</strong> Unduh file <code>.zip</code> dari chat Telegram &rarr; klik tombol <strong>Unggah (.zip)</strong> pada bagian <em>Cadangkan Database</em> di paling atas halaman ini &rarr; klik <strong>Restore</strong>.
                                </li>
                            </ol>
                            <div class="p-2.5 rounded-lg bg-white/80 dark:bg-zinc-900/70 border border-sky-200/70 dark:border-sky-800/50 text-[11px] text-zinc-600 dark:text-zinc-400">
                                <strong>Info Ukuran File:</strong> Telegram membatasi 50 MB per file. Jika total <em>Database + Gambar</em> Anda melebihi 45 MB, sistem otomatis mengirim file <strong>Database</strong> terlebih dahulu lalu memecah folder <strong>Gambar</strong> menjadi beberapa bagian (<code>Part 1</code>, <code>Part 2</code>, dst.) sehingga proses kirim tetap berjalan lancar.
                            </div>
                        </div>
                    </details>

                    @if($testTelegramResult)
                        <div class="p-3 text-sm rounded-lg border flex items-start gap-2 {{ $testTelegramResult['status'] === 'success' ? 'bg-green-50 border-green-200 text-green-800 dark:bg-green-900/30 dark:border-green-800 dark:text-green-300' : 'bg-red-50 border-red-200 text-red-800 dark:bg-red-900/30 dark:border-red-800 dark:text-red-300' }}">
                            @if($testTelegramResult['status'] === 'success')
                                <flux:icon.check-circle class="w-5 h-5 shrink-0" />
                            @else
                                <flux:icon.exclamation-circle class="w-5 h-5 shrink-0" />
                            @endif
                            <div class="font-medium">{{ $testTelegramResult['message'] }}</div>
                        </div>
                    @endif

                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:button type="button" wire:click="testTelegramBackup" variant="outline" icon="paper-airplane" size="sm">Test Kirim Telegram</flux:button>
                            <flux:button type="button" wire:click="createBackup" variant="primary" icon="document-duplicate" size="sm">Buat Backup &amp; Kirim Sekarang</flux:button>
                        </div>
                        <flux:button type="submit" :variant="$this->hasUnsavedChanges() ? 'primary' : 'outline'" icon="check" size="sm" :disabled="!$this->hasUnsavedChanges()">Simpan Konfigurasi</flux:button>
                    </div>
                </div>
            </form>
        </section>
        </div>

        {{-- GOOGLE DRIVE SECTION --}}
        @php
            $driveService = app(\App\Services\GoogleDriveService::class);
            $isDriveConnected = $driveService->isConnected($googleDriveAuthMode);
            $hasServiceJson = $driveService->resolveServiceAccountPath() !== null;
            $redirectUri = $driveService->getRedirectUri();
        @endphp
        <div x-show="tab === 'backup'" x-transition.opacity.duration.300ms style="display: none;">
        <section class="space-y-6">
            <form wire:submit="saveAutoBackupSettings" class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 rounded-xl p-6">
                <div class="flex items-center justify-between gap-4 mb-6">
                    <div>
                        <div class="flex items-center flex-wrap gap-2">
                            <h3 class="text-base font-semibold text-zinc-900 dark:text-white">Sinkronisasi Cloud Google Drive</h3>
                            @if($isDriveConnected)
                                <flux:badge size="sm" variant="success" icon="check-circle">
                                    Terhubung{{ $googleDriveAuthMode === 'oauth' && $googleDriveEmail ? ' (' . $googleDriveEmail . ')' : '' }}
                                </flux:badge>
                            @else
                                <flux:badge size="sm" variant="warning" icon="exclamation-circle">Belum Terhubung</flux:badge>
                            @endif
                        </div>
                        <p class="text-sm text-zinc-500 mt-1">Kirim salinan backup otomatis ke Google Drive perusahaan sebagai penyimpanan aman di luar server.</p>
                    </div>
                    <flux:switch wire:model.live="googleDriveEnabled" />
                </div>

                <div class="space-y-5 transition-opacity {{ $googleDriveEnabled ? 'opacity-100' : 'opacity-60' }}">
                    {{-- Auth Mode Selector --}}
                    <div class="flex flex-wrap items-center gap-2 p-1 rounded-xl bg-zinc-100 dark:bg-zinc-800/80 w-fit">
                        <button
                            type="button"
                            wire:click="setGoogleDriveAuthMode('oauth')"
                            class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-all {{ $googleDriveAuthMode === 'oauth' ? 'bg-white dark:bg-zinc-900 text-indigo-600 dark:text-indigo-400 shadow-sm' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900' }}"
                        >
                            Login Akun Google (OAuth 2.0 &bull; Disarankan)
                        </button>
                        <button
                            type="button"
                            wire:click="setGoogleDriveAuthMode('service_account')"
                            class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-all {{ $googleDriveAuthMode === 'service_account' ? 'bg-white dark:bg-zinc-900 text-indigo-600 dark:text-indigo-400 shadow-sm' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900' }}"
                        >
                            Mode Lanjutan (Service Account JSON)
                        </button>
                    </div>

                    @if($googleDriveAuthMode === 'oauth')
                        {{-- OAUTH 2.0 MODE --}}
                        @if($isDriveConnected)
                            <div class="p-4 rounded-xl bg-emerald-50/70 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800/70 space-y-4">
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                    <div class="space-y-1">
                                        <div class="text-sm font-semibold text-emerald-900 dark:text-emerald-200 flex items-center gap-2">
                                            <flux:icon.check-circle class="w-4 h-4 text-emerald-600 dark:text-emerald-400" />
                                            <span>Akun Google Terhubung{{ $googleDriveEmail ? ': ' . $googleDriveEmail : '' }}</span>
                                        </div>
                                        <div class="text-xs text-emerald-800/80 dark:text-emerald-300/80 flex items-center flex-wrap gap-2">
                                            <span>Folder Backup:</span>
                                            <span class="font-semibold">{{ $googleDriveFolderName ?: ($googleDriveFolderId ?: 'Otomatis saat backup') }}</span>
                                            @if($googleDriveFolderId)
                                                <a href="https://drive.google.com/drive/folders/{{ $googleDriveFolderId }}" target="_blank" rel="noopener noreferrer" class="underline font-medium hover:text-emerald-950 dark:hover:text-white">
                                                    Buka di Google Drive &rarr;
                                                </a>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <flux:button type="button" wire:click="saveAndConnectGoogleDrive" variant="outline" size="sm">Ganti Akun</flux:button>
                                        <flux:button type="button" wire:click="disconnectGoogleDrive" wire:confirm="Putuskan koneksi akun Google Drive?" variant="danger" size="sm">Putuskan</flux:button>
                                    </div>
                                </div>

                                <div class="pt-3 border-t border-emerald-200/80 dark:border-emerald-800/50 flex flex-col sm:flex-row gap-2 items-stretch sm:items-end">
                                    <div class="flex-1">
                                        <flux:input wire:model="newDriveFolderName" label="Buat Folder Backup Baru (Opsional)" placeholder="Contoh: Backup ERP {{ config('app.name') }}" />
                                    </div>
                                    <flux:button type="button" wire:click="createDriveBackupFolder" variant="outline" size="sm" icon="folder-plus" class="shrink-0">Buat Folder Baru</flux:button>
                                </div>
                            </div>
                        @endif

                        <details class="border border-zinc-200 dark:border-zinc-700 rounded-xl bg-zinc-50 dark:bg-zinc-800/40 p-4" {{ !$isDriveConnected ? 'open' : '' }}>
                            <summary class="cursor-pointer text-sm font-semibold text-zinc-800 dark:text-zinc-200 flex items-center justify-between">
                                <span>Konfigurasi Kredensial OAuth Perusahaan</span>
                                <span class="text-xs font-normal text-zinc-500">{{ $isDriveConnected ? 'Klik untuk ubah Client ID / Secret' : 'Diisi sekali per perusahaan (tanpa edit .env)' }}</span>
                            </summary>

                            <div class="mt-4 space-y-4">
                                <div>
                                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Authorized Redirect URI (salin ke Google Cloud Console)</label>
                                    <div class="relative">
                                        <flux:input readonly value="{{ $redirectUri }}" class="font-mono text-xs !bg-white dark:!bg-zinc-900 pr-12" />
                                        <div class="absolute inset-y-0 right-1 flex items-center">
                                            <flux:button
                                                type="button"
                                                variant="subtle"
                                                size="sm"
                                                icon="clipboard-document"
                                                class="!px-2 h-8"
                                                onclick="navigator.clipboard.writeText(@js($redirectUri)); alert('Redirect URI disalin!')"
                                                tooltip="Salin Redirect URI"
                                            />
                                        </div>
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <flux:input wire:model.live="googleDriveClientId" label="Google OAuth Client ID" placeholder="123456789-xxxx.apps.googleusercontent.com" />
                                    <flux:input type="password" wire:model.live="googleDriveClientSecret" label="Google OAuth Client Secret" placeholder="GOCSPX-xxxxxxxxxxxx" />
                                </div>

                                <details class="border border-zinc-200 dark:border-zinc-700 rounded-lg p-3 bg-white dark:bg-zinc-900 text-xs text-zinc-600 dark:text-zinc-400">
                                    <summary class="cursor-pointer font-semibold text-zinc-700 dark:text-zinc-300">Panduan Setup 3 Langkah (Bisa Pakai @gmail.com Biasa)</summary>
                                    <ol class="mt-2.5 list-decimal list-inside space-y-1.5 leading-relaxed">
                                        <li>Buka <strong>Google Cloud Console &rarr; APIs &amp; Services &rarr; Library</strong>, aktifkan <strong>Google Drive API</strong>.</li>
                                        <li>Masuk ke <strong>Credentials &rarr; Create Credentials &rarr; OAuth client ID</strong> (pilih tipe <strong>Web application</strong>), lalu tempel <strong>Redirect URI</strong> di atas ke kolom <em>Authorized redirect URIs</em>.</li>
                                        <li>Masukkan <strong>Client ID</strong> &amp; <strong>Client Secret</strong> di form atas, lalu klik <strong>Simpan &amp; Hubungkan Akun Google</strong>. Folder backup akan dibuat otomatis di Drive Anda.</li>
                                    </ol>
                                </details>

                                <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                                    <flux:button type="button" wire:click="saveAndConnectGoogleDrive" variant="primary" icon="link" size="sm">
                                        {{ $isDriveConnected ? 'Simpan & Hubungkan Ulang Akun Google' : 'Simpan & Hubungkan Akun Google' }}
                                    </flux:button>
                                </div>
                            </div>
                        </details>
                    @else
                        {{-- SERVICE ACCOUNT MODE (LEGACY / SHARED DRIVE) --}}
                        <div class="space-y-4 bg-zinc-50 dark:bg-zinc-800/50 p-4 rounded-xl border border-zinc-200 dark:border-zinc-700">
                            <div class="flex flex-col sm:flex-row gap-4 items-end">
                                <div class="w-full">
                                    <flux:input wire:model.live="googleDriveFolderId" label="Folder ID Google Drive" placeholder="Contoh: 1BxiMVs0XRA5nFMdKvBdBZjgmUUqptlbs" />
                                </div>

                                <div class="w-full sm:w-auto shrink-0 relative pb-1">
                                    <div class="text-sm font-medium mb-2 flex items-center justify-between">
                                        File JSON Service Account
                                    </div>
                                    <label class="cursor-pointer bg-zinc-100 hover:bg-zinc-200 dark:bg-zinc-800 dark:hover:bg-zinc-700 text-zinc-700 dark:text-zinc-300 text-sm font-medium h-9 px-4 rounded-lg border border-zinc-200 dark:border-zinc-700 transition-colors flex items-center justify-center gap-2 shadow-sm">
                                        <flux:icon.document-text class="w-4 h-4" />
                                        <span>{{ $hasServiceJson ? 'Ganti File JSON' : 'Unggah File JSON' }}</span>
                                        <input type="file" wire:model.live="uploadedJsonFile" class="hidden" accept=".json" />
                                    </label>
                                    @if($hasServiceJson)
                                        <div class="mt-2 flex items-center gap-1.5 text-xs text-green-600 dark:text-green-400 font-medium">
                                            <flux:icon.check-circle class="w-3.5 h-3.5" />
                                            <span>File JSON sudah terisi</span>
                                        </div>
                                    @else
                                        <div class="mt-2 flex items-center gap-1.5 text-xs text-amber-600 dark:text-amber-400 font-medium">
                                            <flux:icon.exclamation-triangle class="w-3.5 h-3.5" />
                                            <span>Belum ada file JSON</span>
                                        </div>
                                    @endif
                                    <div wire:loading wire:target="uploadedJsonFile" class="absolute -bottom-4 left-0 text-xs text-zinc-500">Mengunggah...</div>
                                    @error('uploadedJsonFile') <div class="absolute -bottom-4 left-0 text-xs text-red-500">{{ $message }}</div> @enderror
                                </div>
                            </div>

                            <p class="text-xs text-zinc-500 pt-2 border-t border-zinc-200 dark:border-zinc-700">
                                <strong>Catatan:</strong> Mode Service Account disarankan hanya untuk <strong>Google Workspace Shared Drive</strong> (akun Gmail biasa sering menolak upload Service Account karena batasan kuota).
                            </p>
                        </div>
                    @endif

                    <div class="flex flex-col gap-3">
                        @if($testDriveResult)
                            <div class="p-3 text-sm rounded-lg border flex items-start gap-2 {{ $testDriveResult['status'] === 'success' ? 'bg-green-50 border-green-200 text-green-800 dark:bg-green-900/30 dark:border-green-800 dark:text-green-300' : 'bg-red-50 border-red-200 text-red-800 dark:bg-red-900/30 dark:border-red-800 dark:text-red-300' }}">
                                @if($testDriveResult['status'] === 'success')
                                    <flux:icon.check-circle class="w-5 h-5 shrink-0" />
                                @else
                                    <flux:icon.exclamation-circle class="w-5 h-5 shrink-0" />
                                @endif
                                <div class="font-medium">{{ $testDriveResult['message'] }}</div>
                            </div>
                        @endif

                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="flex flex-wrap items-center gap-2">
                                <flux:button type="button" wire:click="testGoogleDrive" variant="outline" icon="bolt" size="sm">Test Koneksi</flux:button>
                                <flux:button type="button" wire:click="createBackup" variant="primary" icon="document-duplicate" size="sm">Buat Backup &amp; Unggah</flux:button>
                            </div>
                            <flux:button type="submit" :variant="$this->hasUnsavedChanges() ? 'primary' : 'outline'" icon="check" size="sm" :disabled="!$this->hasUnsavedChanges()">Simpan Konfigurasi</flux:button>
                        </div>
                    </div>
                </div>
            </form>

            {{-- CLOUD BACKUPS LIST --}}
            @if($isDriveConnected)
                <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 rounded-xl overflow-hidden">
                    <div class="px-5 py-4 border-b border-zinc-200 dark:border-zinc-700 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div>
                            <h4 class="text-sm font-semibold text-zinc-900 dark:text-white">Daftar Backup di Google Drive</h4>
                            <p class="text-xs text-zinc-500">Unduh atau restore salinan backup yang tersimpan di Google Drive.</p>
                        </div>
                        <flux:button type="button" wire:click="loadCloudBackups" variant="outline" icon="arrow-path" size="sm">
                            Segarkan Daftar Drive
                        </flux:button>
                    </div>
                    <table class="w-full text-sm text-left">
                        <thead class="bg-zinc-50 dark:bg-zinc-800 text-zinc-500 dark:text-zinc-400">
                            <tr>
                                <th class="px-4 py-3 font-medium">Nama File</th>
                                <th class="px-4 py-3 font-medium">Tanggal (WIB)</th>
                                <th class="px-4 py-3 font-medium">Ukuran</th>
                                <th class="px-4 py-3 font-medium text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                            @forelse($cloudBackups as $driveFile)
                                <tr wire:key="drive-file-{{ $driveFile['id'] }}" class="hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                                    <td class="px-4 py-3 font-mono text-xs">
                                        @if(!empty($driveFile['web_url']))
                                            <a href="{{ $driveFile['web_url'] }}" target="_blank" rel="noopener noreferrer" class="text-indigo-600 dark:text-indigo-400 hover:underline">{{ $driveFile['name'] }}</a>
                                        @else
                                            {{ $driveFile['name'] }}
                                        @endif
                                    </td>
                                    <td class="px-4 py-3">{{ $driveFile['date'] }}</td>
                                    <td class="px-4 py-3">{{ $driveFile['size'] }}</td>
                                    <td class="px-4 py-3 text-right">
                                        <div class="flex items-center justify-end gap-2">
                                            <flux:button type="button" wire:click="downloadFromDrive('{{ $driveFile['id'] }}', '{{ addslashes($driveFile['name']) }}', false)" variant="subtle" size="sm" icon="arrow-down-tray">
                                                Unduh ke Server
                                            </flux:button>
                                            <flux:button type="button" wire:click="downloadFromDrive('{{ $driveFile['id'] }}', '{{ addslashes($driveFile['name']) }}', true)" wire:confirm="PERINGATAN: Mengunduh dan me-restore file ini akan MENIMPA semua database dan gambar saat ini. Lanjutkan?" variant="outline" size="sm" icon="arrow-path">
                                                Restore
                                            </flux:button>
                                            <flux:button type="button" wire:click="deleteFromDrive('{{ $driveFile['id'] }}')" wire:confirm="Hapus permanen file backup ini dari Google Drive?" variant="danger" size="sm" class="!px-2">
                                                <flux:icon.trash class="w-4 h-4" />
                                            </flux:button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-4 py-6 text-center text-xs text-zinc-500">
                                        Belum ada daftar file yang dimuat atau folder Google Drive masih kosong. Klik <strong>Segarkan Daftar Drive</strong> untuk memeriksa.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
        </div>

        {{-- DANGER ZONE SECTION --}}
        <div x-show="tab === 'danger'" x-transition.opacity.duration.300ms style="display: none;">
        <section class="border border-red-200 dark:border-red-900/50 bg-red-50/50 dark:bg-red-900/10 rounded-xl p-6">
            <div class="flex gap-4 items-start mb-6">
                <div class="bg-red-100 dark:bg-red-900/30 p-2 rounded-full shrink-0">
                    <flux:icon.exclamation-triangle class="w-6 h-6 text-red-600 dark:text-red-400" />
                </div>
                <div>
                    <h3 class="text-lg font-bold text-red-700 dark:text-red-400">Pembersihan Data (Data Wipe)</h3>
                    <p class="text-sm text-red-600/80 dark:text-red-400/80 mt-1">Pilih modul-modul yang ingin Anda hapus datanya. Operasi ini bersifat permanen dan tidak dapat dibatalkan kecuali Anda memiliki backup.</p>
                </div>
            </div>

            <div class="border border-zinc-200 dark:border-zinc-700 rounded-xl overflow-hidden bg-white dark:bg-zinc-900 p-6 space-y-6 mb-6">
                <!-- Transaction Data -->
                <div>
                    <h4 class="text-sm font-semibold text-zinc-900 dark:text-white mb-3 flex items-center gap-2">
                        <flux:icon.document-text class="w-4 h-4 text-zinc-400" /> Data Transaksi
                    </h4>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-x-8 gap-y-4 ml-6">
                        <label class="flex items-start gap-3 cursor-pointer group">
                            <flux:checkbox wire:model="wipeSales" />
                            <div class="text-sm font-medium text-zinc-700 dark:text-zinc-200 mt-[-2px]">
                                <div class="flex items-center gap-2">Penjualan (SO, Faktur, Retur) <flux:badge size="sm" variant="pill" :color="($counts['sales'] ?? 0) > 0 ? 'danger' : 'zinc'">{{ $counts['sales'] ?? 0 }}</flux:badge></div>
                            </div>
                        </label>
                        <label class="flex items-start gap-3 cursor-pointer group">
                            <flux:checkbox wire:model="wipePurchase" />
                            <div class="text-sm font-medium text-zinc-700 dark:text-zinc-200 mt-[-2px]">
                                <div class="flex items-center gap-2">Pembelian (PO, Penerimaan, Retur) <flux:badge size="sm" variant="pill" :color="($counts['purchase'] ?? 0) > 0 ? 'danger' : 'zinc'">{{ $counts['purchase'] ?? 0 }}</flux:badge></div>
                            </div>
                        </label>
                        <label class="flex items-start gap-3 cursor-pointer group">
                            <flux:checkbox wire:model="wipeInventory" />
                            <div class="text-sm font-medium text-zinc-700 dark:text-zinc-200 mt-[-2px]">
                                <div class="flex items-center gap-2">Gudang (Mutasi, Adjustment, Transfer) <flux:badge size="sm" variant="pill" :color="($counts['inventory'] ?? 0) > 0 ? 'danger' : 'zinc'">{{ $counts['inventory'] ?? 0 }}</flux:badge></div>
                            </div>
                        </label>
                        <label class="flex items-start gap-3 cursor-pointer group">
                            <flux:checkbox wire:model="wipeProduction" />
                            <div class="text-sm font-medium text-zinc-700 dark:text-zinc-200 mt-[-2px]">
                                <div class="flex items-center gap-2">Produksi (Work Orders) <flux:badge size="sm" variant="pill" :color="($counts['production'] ?? 0) > 0 ? 'danger' : 'zinc'">{{ $counts['production'] ?? 0 }}</flux:badge></div>
                            </div>
                        </label>

                        <label class="flex items-start gap-3 cursor-pointer group">
                            <flux:checkbox wire:model="wipeFinance" />
                            <div class="text-sm font-medium text-zinc-700 dark:text-zinc-200 mt-[-2px]">
                                <div class="flex items-center gap-2">Keuangan (Pembayaran, Setel saldo = 0) <flux:badge size="sm" variant="pill" :color="($counts['finance'] ?? 0) > 0 ? 'danger' : 'zinc'">{{ $counts['finance'] ?? 0 }}</flux:badge></div>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- Workspace Data -->
                <div class="pt-4 border-t border-zinc-200 dark:border-zinc-700">
                    <h4 class="text-sm font-semibold text-zinc-900 dark:text-white mb-3 flex items-center gap-2">
                        <flux:icon.briefcase class="w-4 h-4 text-zinc-400" /> Data Workspace
                    </h4>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-x-8 gap-y-4 ml-6">
                        <label class="flex items-start gap-3 cursor-pointer group">
                            <flux:checkbox wire:model="wipeWorkspace" />
                            <div class="text-sm font-medium text-zinc-700 dark:text-zinc-200 mt-[-2px]">
                                <div class="flex items-center gap-2">Workspace (Proyek & Tugas) <flux:badge size="sm" variant="pill" :color="($counts['workspace'] ?? 0) > 0 ? 'danger' : 'zinc'">{{ $counts['workspace'] ?? 0 }}</flux:badge></div>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- Master Data -->
                <div class="pt-4 border-t border-zinc-200 dark:border-zinc-700">
                    <h4 class="text-sm font-semibold text-zinc-900 dark:text-white mb-3 flex items-center gap-2">
                        <flux:icon.circle-stack class="w-4 h-4 text-zinc-400" /> Data Master
                    </h4>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-x-8 gap-y-4 ml-6">
                        <label class="flex items-start gap-3 cursor-pointer group">
                            <flux:checkbox wire:model="wipeMasterItems" />
                            <div class="text-sm font-medium text-zinc-700 dark:text-zinc-200 mt-[-2px]">
                                <div class="flex items-center gap-2">Barang, Merek, & Unit <flux:badge size="sm" variant="pill" :color="($counts['master_items'] ?? 0) > 0 ? 'danger' : 'zinc'">{{ $counts['master_items'] ?? 0 }}</flux:badge></div>
                            </div>
                        </label>
                        <label class="flex items-start gap-3 cursor-pointer group">
                            <flux:checkbox wire:model="wipeMasterCategories" />
                            <div class="text-sm font-medium text-zinc-700 dark:text-zinc-200 mt-[-2px]">
                                <div class="flex items-center gap-2">Kategori Barang & Artikel <flux:badge size="sm" variant="pill" :color="($counts['master_categories'] ?? 0) > 0 ? 'danger' : 'zinc'">{{ $counts['master_categories'] ?? 0 }}</flux:badge></div>
                            </div>
                        </label>
                        <label class="flex items-start gap-3 cursor-pointer group">
                            <flux:checkbox wire:model="wipeMasterWarehouses" />
                            <div class="text-sm font-medium text-zinc-700 dark:text-zinc-200 mt-[-2px]">
                                <div class="flex items-center gap-2">Daftar Gudang <flux:badge size="sm" variant="pill" :color="($counts['master_warehouses'] ?? 0) > 0 ? 'danger' : 'zinc'">{{ $counts['master_warehouses'] ?? 0 }}</flux:badge></div>
                            </div>
                        </label>
                        <label class="flex items-start gap-3 cursor-pointer group">
                            <flux:checkbox wire:model="wipeMasterCustomers" />
                            <div class="text-sm font-medium text-zinc-700 dark:text-zinc-200 mt-[-2px]">
                                <div class="flex items-center gap-2">Pelanggan <flux:badge size="sm" variant="pill" :color="($counts['master_customers'] ?? 0) > 0 ? 'danger' : 'zinc'">{{ $counts['master_customers'] ?? 0 }}</flux:badge></div>
                            </div>
                        </label>
                        <label class="flex items-start gap-3 cursor-pointer group">
                            <flux:checkbox wire:model="wipeMasterSuppliers" />
                            <div class="text-sm font-medium text-zinc-700 dark:text-zinc-200 mt-[-2px]">
                                <div class="flex items-center gap-2">Supplier / Pemasok <flux:badge size="sm" variant="pill" :color="($counts['master_suppliers'] ?? 0) > 0 ? 'danger' : 'zinc'">{{ $counts['master_suppliers'] ?? 0 }}</flux:badge></div>
                            </div>
                        </label>
                        <label class="flex items-start gap-3 cursor-pointer group">
                            <flux:checkbox wire:model="wipeUsers" />
                            <div class="text-sm font-medium text-zinc-700 dark:text-zinc-200 mt-[-2px]">
                                <div class="flex items-center gap-2">Akun Pengguna <span class="text-xs text-zinc-400 font-normal">(Kecuali Super Admin)</span> <flux:badge size="sm" variant="pill" :color="($counts['users'] ?? 0) > 0 ? 'danger' : 'zinc'">{{ $counts['users'] ?? 0 }}</flux:badge></div>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- Images & Attachments -->
                <div class="pt-4 border-t border-zinc-200 dark:border-zinc-700">
                    <h4 class="text-sm font-semibold text-zinc-900 dark:text-white mb-3 flex items-center gap-2">
                        <flux:icon.photo class="w-4 h-4 text-zinc-400" /> Gambar & Lampiran
                    </h4>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-x-8 gap-y-4 ml-6">
                        <label class="flex items-start gap-3 cursor-pointer group">
                            <flux:checkbox wire:model="wipeImageItems" />
                            <div class="text-sm font-medium text-zinc-700 dark:text-zinc-200 mt-[-2px]">
                                <div class="flex items-center gap-2">Gambar Barang <flux:badge size="sm" variant="pill" :color="($counts['img_items'] ?? 0) > 0 ? 'danger' : 'zinc'">{{ $counts['img_items'] ?? 0 }} file</flux:badge></div>
                            </div>
                        </label>
                        <label class="flex items-start gap-3 cursor-pointer group">
                            <flux:checkbox wire:model="wipeImageSalesPayments" />
                            <div class="text-sm font-medium text-zinc-700 dark:text-zinc-200 mt-[-2px]">
                                <div class="flex items-center gap-2">Bukti Bayar Penjualan <flux:badge size="sm" variant="pill" :color="($counts['img_sales_pay'] ?? 0) > 0 ? 'danger' : 'zinc'">{{ $counts['img_sales_pay'] ?? 0 }} file</flux:badge></div>
                            </div>
                        </label>
                        <label class="flex items-start gap-3 cursor-pointer group">
                            <flux:checkbox wire:model="wipeImagePurchasePayments" />
                            <div class="text-sm font-medium text-zinc-700 dark:text-zinc-200 mt-[-2px]">
                                <div class="flex items-center gap-2">Bukti Bayar Pembelian <flux:badge size="sm" variant="pill" :color="($counts['img_purchase_pay'] ?? 0) > 0 ? 'danger' : 'zinc'">{{ $counts['img_purchase_pay'] ?? 0 }} file</flux:badge></div>
                            </div>
                        </label>
                        <label class="flex items-start gap-3 cursor-pointer group">
                            <flux:checkbox wire:model="wipeImageReceipts" />
                            <div class="text-sm font-medium text-zinc-700 dark:text-zinc-200 mt-[-2px]">
                                <div class="flex items-center gap-2">Surat Jalan & Dokumen <flux:badge size="sm" variant="pill" :color="($counts['img_receipts'] ?? 0) > 0 ? 'danger' : 'zinc'">{{ $counts['img_receipts'] ?? 0 }} file</flux:badge></div>
                            </div>
                        </label>
                        <label class="flex items-start gap-3 cursor-pointer group">
                            <flux:checkbox wire:model="wipeImageProfiles" />
                            <div class="text-sm font-medium text-zinc-700 dark:text-zinc-200 mt-[-2px]">
                                <div class="flex items-center gap-2">Logo (Customer, Supplier, User) <flux:badge size="sm" variant="pill" :color="($counts['img_profiles'] ?? 0) > 0 ? 'danger' : 'zinc'">{{ $counts['img_profiles'] ?? 0 }} file</flux:badge></div>
                            </div>
                        </label>
                    </div>
                </div>
            </div>

            <div class="flex flex-col sm:flex-row items-start sm:items-end gap-4">
                <div class="w-full sm:w-64">
                    <flux:input wire:model="confirmPassword" label="Ketik 'RESET' untuk konfirmasi" placeholder="RESET" />
                </div>
                <flux:button wire:click="executeReset" variant="danger" icon="trash" class="w-full sm:w-auto">
                    Eksekusi Penghapusan
                </flux:button>
            </div>
            @error('confirmPassword') 
                <p class="text-red-500 text-sm mt-2">{{ $message }}</p>
            @enderror
        </section>

    </div>
        </div>

            </div>
</div>

    {{-- FULL-SCREEN LOCKED SYSTEM UPDATE OVERLAY --}}
    @if($showUpdateOverlay)
        <div
            id="system-update-lock-overlay"
            role="dialog"
            aria-modal="true"
            aria-label="Proses Pembaruan Sistem Terkunci"
            x-data="{
                beforeUnloadHandler: null,
                clientError: null,
                failHookCleanup: null,
                countdownTimer: null,
                secondsLeft: @js($countdownRemaining),
                promoted: false,
                syncCountdown() {
                    if (!$wire.isCountingDown) {
                        this.secondsLeft = 0;
                        return;
                    }
                    const targetIso = $wire.countdownLockAtIso;
                    if (!targetIso) {
                        this.secondsLeft = Math.max(0, Number(this.secondsLeft) || 0);
                        return;
                    }
                    const diff = Math.ceil((Date.parse(targetIso) - Date.now()) / 1000);
                    this.secondsLeft = Math.max(0, diff);
                    if (this.secondsLeft === 0 && !this.promoted && !$wire.isUpdating) {
                        this.promoted = true;
                        $wire.promoteToExecution();
                    }
                },
                init() {
                    document.body.style.overflow = 'hidden';
                    this.beforeUnloadHandler = (e) => {
                        if (($wire.isUpdating || $wire.isCountingDown) && !this.clientError) {
                            e.preventDefault();
                            e.returnValue = 'Pembaruan sistem sedang berlangsung. Jangan tutup halaman ini.';
                            return e.returnValue;
                        }
                    };
                    window.addEventListener('beforeunload', this.beforeUnloadHandler);

                    this.syncCountdown();
                    this.countdownTimer = setInterval(() => {
                        if ($wire.isCountingDown) {
                            this.syncCountdown();
                        } else {
                            this.promoted = false;
                        }
                    }, 350);

                    if (typeof Livewire !== 'undefined' && Livewire.hook) {
                        this.failHookCleanup = Livewire.hook('request', ({ fail }) => {
                            fail(({ status, preventDefault }) => {
                                if ($wire.isUpdating) {
                                    preventDefault();
                                    window.onbeforeunload = null;
                                    this.clientError = 'Server mengembalikan error HTTP ' + (status || '500') + ' saat langkah pembaruan berjalan. Muat ulang halaman untuk memulihkan kunci.';
                                }
                            });
                        });
                    }
                },
                destroy() {
                    document.body.style.removeProperty('overflow');
                    if (this.countdownTimer) {
                        clearInterval(this.countdownTimer);
                        this.countdownTimer = null;
                    }
                    if (this.beforeUnloadHandler) {
                        window.removeEventListener('beforeunload', this.beforeUnloadHandler);
                        this.beforeUnloadHandler = null;
                    }
                    if (typeof this.failHookCleanup === 'function') {
                        this.failHookCleanup();
                        this.failHookCleanup = null;
                    }
                }
            }"
            @keydown.window="
                if (($wire.isUpdating || $wire.isCountingDown) && !clientError && ($event.key === 'Escape' || $event.key === 'F5' || (($event.metaKey || $event.ctrlKey) && $event.key.toLowerCase() === 'r'))) {
                    $event.preventDefault();
                    $event.stopPropagation();
                }
            "
            class="fixed inset-0 z-[99999] bg-zinc-950/90 backdrop-blur-md flex items-stretch sm:items-center justify-center p-0 sm:p-6 select-none"
        >
            <div class="w-full max-w-none sm:max-w-2xl min-h-dvh sm:min-h-0 bg-white dark:bg-zinc-900 border-0 sm:border border-zinc-200 dark:border-zinc-800 rounded-none sm:rounded-2xl shadow-2xl overflow-hidden flex flex-col justify-center sm:block">
                {{-- Overlay Header --}}
                <div class="px-6 py-5 border-b border-zinc-200 dark:border-zinc-800 flex items-center justify-between gap-4 {{ $updateError ? 'bg-rose-50/70 dark:bg-rose-950/30' : ($isCountingDown ? 'bg-amber-50/80 dark:bg-amber-950/30' : ($updatePhase === 5 ? 'bg-emerald-50/70 dark:bg-emerald-950/30' : 'bg-indigo-50/70 dark:bg-indigo-950/30')) }}">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-11 h-11 rounded-xl flex items-center justify-center shrink-0 {{ $updateError ? 'bg-rose-100 dark:bg-rose-900/50 text-rose-600 dark:text-rose-300' : ($isCountingDown ? 'bg-amber-100 dark:bg-amber-900/50 text-amber-600 dark:text-amber-300' : ($updatePhase === 5 ? 'bg-emerald-100 dark:bg-emerald-900/50 text-emerald-600 dark:text-emerald-300' : 'bg-indigo-100 dark:bg-indigo-900/50 text-indigo-600 dark:text-indigo-300')) }}">
                            @if($updateError)
                                <flux:icon.exclamation-triangle class="w-6 h-6" />
                            @elseif($isCountingDown)
                                <flux:icon.clock class="w-6 h-6 animate-pulse" />
                            @elseif($updatePhase === 5)
                                <flux:icon.check-circle class="w-6 h-6" />
                            @else
                                <flux:icon.lock-closed class="w-6 h-6 animate-pulse" />
                            @endif
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-base sm:text-lg font-bold text-zinc-900 dark:text-white truncate">
                                {{ $updateError ? 'Pembaruan Sistem Gagal' : ($isCountingDown ? 'Peringatan Hitung Mundur Aktif' : ($updatePhase === 5 ? 'Pembaruan Sistem Selesai' : 'Pembaruan Sistem Sedang Berlangsung')) }}
                            </h3>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                @if($isCountingDown)
                                    Pengguna lain menerima peringatan untuk menyimpan pekerjaan. Mode Pemeliharaan otomatis aktif saat hitungan habis.
                                @elseif($isUpdating)
                                    Mode Pemeliharaan aktif &bull; Jangan tutup atau muat ulang browser hingga selesai.
                                @elseif($updatePhase === 5)
                                    Kunci sistem dibuka &bull; Halaman akan dimuat ulang otomatis...
                                @else
                                    Pembaruan dihentikan dan akses pengguna lain telah dipulihkan.
                                @endif
                            </p>
                        </div>
                    </div>

                    <div class="text-right shrink-0">
                        @if($isCountingDown)
                            <span class="font-mono text-2xl font-black text-amber-600 dark:text-amber-400" x-text="secondsLeft + 's'">
                                {{ $countdownRemaining }}s
                            </span>
                        @else
                            <span class="font-mono text-2xl font-black {{ $updateError ? 'text-rose-600 dark:text-rose-400' : ($updatePhase === 5 ? 'text-emerald-600 dark:text-emerald-400' : 'text-indigo-600 dark:text-indigo-400') }}">
                                {{ $updateProgress }}%
                            </span>
                        @endif
                    </div>
                </div>

                {{-- Overlay Body --}}
                <div class="p-6 space-y-5">
                    @if($isCountingDown)
                        <div class="p-4 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/60 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                            <div class="space-y-1">
                                <div class="text-sm font-bold text-amber-900 dark:text-amber-200">
                                    Mengunci aplikasi dalam <span class="font-mono text-base underline decoration-amber-500" x-text="secondsLeft + ' detik'">{{ $countdownRemaining }} detik</span>...
                                </div>
                                <p class="text-xs text-amber-700 dark:text-amber-300/90 leading-relaxed">
                                    Begitu hitungan mencapai 0, seluruh sesi staf dan halaman login akan dialihkan ke <strong>Mode Pemeliharaan</strong> secara otomatis.
                                </p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2 shrink-0">
                                <flux:button wire:click="cancelCountdown" variant="outline" size="sm">Batalkan</flux:button>
                                <flux:button wire:click="skipCountdownAndStartNow" variant="primary" size="sm" icon="bolt">Kunci &amp; Mulai Sekarang</flux:button>
                            </div>
                        </div>
                    @endif
                    {{-- Progress Bar & Current Phase --}}
                    <div>
                        <div class="flex items-center justify-between text-xs font-semibold mb-2">
                            <span class="text-zinc-700 dark:text-zinc-200">{{ $updatePhaseText }}</span>
                            <span class="font-mono text-zinc-400">SHA: {{ substr($selectedCommitSha ?: ($updateCheckResult['commit_sha'] ?? ''), 0, 7) }}</span>
                        </div>
                        <div class="w-full h-3.5 bg-zinc-200 dark:bg-zinc-800 rounded-full overflow-hidden shadow-inner">
                            <div
                                class="h-full rounded-full transition-all duration-500 ease-out {{ $updateError ? 'bg-rose-500' : 'bg-gradient-to-r from-indigo-500 via-sky-500 to-emerald-500' }}"
                                style="width: {{ $updateProgress }}%"
                            ></div>
                        </div>
                    </div>

                    {{-- 3 Phase Stepper --}}
                    @php
                        $phases = [
                            1 => 'Backup Data',
                            2 => 'Unduh GitHub ZIP',
                            3 => 'Pasang & Finalisasi',
                        ];
                    @endphp
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                        @foreach($phases as $num => $label)
                            @php
                                $done = $updatePhase > $num || $updatePhase === 5;
                                $active = $updatePhase === $num && $isUpdating;
                            @endphp
                            <div class="px-3 py-2.5 rounded-xl border text-xs flex items-center gap-2 {{ $done ? 'bg-emerald-50 dark:bg-emerald-950/30 border-emerald-200 dark:border-emerald-800/60 text-emerald-700 dark:text-emerald-300 font-semibold' : ($active ? 'bg-indigo-50 dark:bg-indigo-950/40 border-indigo-300 dark:border-indigo-700 text-indigo-700 dark:text-indigo-300 font-semibold' : 'bg-zinc-50 dark:bg-zinc-800/40 border-zinc-200 dark:border-zinc-800 text-zinc-400') }}">
                                @if($done)
                                    <flux:icon.check-circle class="w-4 h-4 shrink-0 text-emerald-500" />
                                @elseif($active)
                                    <flux:icon.arrow-path class="w-4 h-4 shrink-0 animate-spin text-indigo-500" />
                                @else
                                    <span class="w-4 h-4 rounded-full border border-current flex items-center justify-center text-[10px] shrink-0">{{ $num }}</span>
                                @endif
                                <span class="truncate">{{ $label }}</span>
                            </div>
                        @endforeach
                    </div>

                    {{-- Live Activity Log --}}
                    <div class="bg-zinc-950 text-zinc-200 rounded-xl p-3.5 border border-zinc-800 font-mono text-xs max-h-48 overflow-y-auto space-y-1.5">
                        @foreach($updateLogs as $log)
                            <div class="flex items-start gap-2 leading-relaxed">
                                <span class="text-zinc-500 shrink-0">[{{ $log['time'] }}]</span>
                                <span class="{{ ($log['status'] ?? '') === 'success' ? 'text-emerald-400' : (($log['status'] ?? '') === 'error' ? 'text-rose-400' : 'text-zinc-200') }}">
                                    {{ $log['message'] }}
                                </span>
                            </div>
                        @endforeach
                    </div>

                    <div x-show="clientError" x-cloak class="p-3.5 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-xs text-rose-700 dark:text-rose-300 space-y-3">
                        <div>
                            <div class="font-bold mb-1">Koneksi / Server Terputus</div>
                            <div x-text="clientError"></div>
                        </div>
                        <div class="flex justify-end">
                            <flux:button type="button" variant="primary" x-on:click="window.onbeforeunload = null; window.location.reload();">Muat Ulang Halaman</flux:button>
                        </div>
                    </div>

                    @if($updateError)
                        <div class="p-3.5 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-xs text-rose-700 dark:text-rose-300">
                            <div class="font-bold mb-1">Detail Error:</div>
                            <div>{{ $updateError }}</div>
                        </div>
                        <div class="flex justify-end">
                            <flux:button wire:click="dismissUpdateOverlay" variant="primary">Tutup & Kembali</flux:button>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @endif
</x-pages::settings.layout>
