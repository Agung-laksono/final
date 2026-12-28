<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Services\BackupService;
use Illuminate\Console\Command;

class AutoBackup extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:auto-backup';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Melakukan backup database dan gambar secara otomatis berdasarkan jadwal, lalu membersihkan file lama.';

    /**
     * Execute the console command.
     */
    public function handle(BackupService $backupService): int
    {
        $this->info('Memulai proses Auto-Backup...');

        if (Setting::get('backup_auto_enabled') !== 'true') {
            $this->warn('Auto-backup dimatikan via pengaturan. Membatalkan proses.');

            return self::SUCCESS;
        }

        try {
            $result = $backupService->createBackup(uploadToDrive: true, sendToTelegram: true);

            if (! empty($result['warning'])) {
                $this->warn($result['warning']);
            }
            $this->info('Backup berhasil dibuat: '.$result['name']);

            if ($result['telegram_sent']) {
                $this->info("Pengiriman ke Telegram berhasil ({$result['telegram_files']} file).");
            } elseif (! empty($result['telegram_error'])) {
                $this->error('Gagal kirim ke Telegram: '.$result['telegram_error']);
            }

            if ($result['drive_uploaded']) {
                $this->info('Upload ke Google Drive berhasil.');
            } elseif (! empty($result['drive_error'])) {
                $this->error('Gagal upload ke Google Drive: '.$result['drive_error']);
            }
        } catch (\Throwable $e) {
            $this->error('Gagal membuat backup: '.$e->getMessage());

            return self::FAILURE;
        }

        $retentionDays = (int) (Setting::get('backup_auto_retention', 30));
        $cleanDrive = Setting::get('backup_auto_clean_drive', 'false') === 'true';
        $cleaned = $backupService->cleanOldBackups($retentionDays, $cleanDrive);

        if ($cleaned['local_deleted'] > 0) {
            $this->info("Auto-Clean Lokal: {$cleaned['local_deleted']} file backup lama (> {$retentionDays} hari) dihapus.");
        }
        if ($cleaned['drive_deleted'] > 0) {
            $this->info("Auto-Clean Google Drive: {$cleaned['drive_deleted']} file backup lama (> {$retentionDays} hari) dihapus.");
        }

        $this->info('Proses Auto-Backup & Auto-Clean selesai.');

        return self::SUCCESS;
    }
}
