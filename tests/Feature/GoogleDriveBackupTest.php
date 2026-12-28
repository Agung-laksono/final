<?php

use App\Models\Setting;
use App\Models\User;
use App\Services\BackupService;
use App\Services\GoogleDriveService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed([
        RolePermissionSeeder::class,
    ]);
});

test('google drive service resolves oauth credentials from database without requiring env', function () {
    Config::set('services.google_drive.client_id', null);
    Config::set('services.google_drive.client_secret', null);

    Setting::updateOrCreate(['key' => 'google_drive_client_id'], ['value' => 'db-client-id-123']);
    Setting::updateOrCreate(['key' => 'google_drive_client_secret'], ['value' => 'db-client-secret-xyz']);
    Setting::updateOrCreate(['key' => 'google_drive_refresh_token'], ['value' => 'db-refresh-token']);
    Setting::updateOrCreate(['key' => 'google_drive_auth_mode'], ['value' => GoogleDriveService::MODE_OAUTH]);

    $service = app(GoogleDriveService::class);

    expect($service->getClientId())->toBe('db-client-id-123')
        ->and($service->getClientSecret())->toBe('db-client-secret-xyz')
        ->and($service->hasOAuthClientConfig())->toBeTrue()
        ->and($service->isConnected(GoogleDriveService::MODE_OAUTH))->toBeTrue()
        ->and($service->getRedirectUri())->toBe(route('settings.google-drive.callback'));
});

test('google drive service locates service account json stored on local disk root', function () {
    Storage::fake('local');

    Storage::disk('local')->put(GoogleDriveService::CREDENTIALS_FILENAME, json_encode([
        'type' => 'service_account',
        'client_email' => 'backup@example.iam.gserviceaccount.com',
    ]));

    Setting::updateOrCreate(['key' => 'google_drive_auth_mode'], ['value' => GoogleDriveService::MODE_SERVICE_ACCOUNT]);
    Setting::updateOrCreate(['key' => 'google_drive_folder'], ['value' => '1AbCdEfGhIjKlMnOp']);

    $service = app(GoogleDriveService::class);

    expect($service->resolveServiceAccountPath())->toBe(Storage::disk('local')->path(GoogleDriveService::CREDENTIALS_FILENAME))
        ->and($service->isConnected(GoogleDriveService::MODE_SERVICE_ACCOUNT))->toBeTrue();
});

test('super admin can initiate google drive oauth flow and callback validates csrf state', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');

    Setting::updateOrCreate(['key' => 'google_drive_client_id'], ['value' => 'test-client-id']);
    Setting::updateOrCreate(['key' => 'google_drive_client_secret'], ['value' => 'test-client-secret']);

    $connectResponse = $this->actingAs($admin)->get(route('settings.google-drive.connect'));
    $connectResponse->assertRedirect();

    $location = $connectResponse->headers->get('Location');
    expect($location)->toContain('accounts.google.com')
        ->and($location)->toContain('client_id=test-client-id')
        ->and($location)->toContain('access_type=offline');

    // Invalid state on callback must be rejected gracefully back to backup tab
    $badCallback = $this->actingAs($admin)->get(route('settings.google-drive.callback', [
        'state' => 'tampered-state',
        'code' => 'dummy-code',
    ]));

    $badCallback->assertRedirect(route('settings.system', ['tab' => 'backup']));
    $badCallback->assertSessionHas('gdrive_error');
});

test('connect route redirects back with error when oauth credentials are missing', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');

    Config::set('services.google_drive.client_id', null);
    Config::set('services.google_drive.client_secret', null);

    $response = $this->actingAs($admin)->get(route('settings.google-drive.connect'));

    $response->assertRedirect(route('settings.system', ['tab' => 'backup']));
    $response->assertSessionHas('gdrive_error');
});

test('backup service creates zip archive and cleans expired local backups safely', function () {
    Storage::fake('local');

    Setting::updateOrCreate(['key' => 'pwa_name'], ['value' => 'Test Company']);
    Setting::updateOrCreate(['key' => 'google_drive_enabled'], ['value' => 'false']);

    $backupService = app(BackupService::class);
    $result = $backupService->createBackup(uploadToDrive: false);

    expect(Storage::disk('local')->exists('backups/'.$result['name']))->toBeTrue()
        ->and($result['drive_uploaded'])->toBeFalse();

    // Create an old fake backup and ensure retention cleanup deletes only old files
    Storage::disk('local')->put('backups/old-backup.zip', 'old-data');
    touch(Storage::disk('local')->path('backups/old-backup.zip'), now()->subDays(45)->timestamp);

    $cleaned = $backupService->cleanOldBackups(30, false);

    expect($cleaned['local_deleted'])->toBe(1)
        ->and(Storage::disk('local')->exists('backups/old-backup.zip'))->toBeFalse()
        ->and(Storage::disk('local')->exists('backups/'.$result['name']))->toBeTrue();
});

test('auto backup command skips cleanly when disabled and runs via backup service when enabled', function () {
    Storage::fake('local');

    Setting::updateOrCreate(['key' => 'backup_auto_enabled'], ['value' => 'false']);
    $this->artisan('app:auto-backup')->assertExitCode(0);

    Setting::updateOrCreate(['key' => 'backup_auto_enabled'], ['value' => 'true']);
    Setting::updateOrCreate(['key' => 'backup_auto_retention'], ['value' => '30']);

    $this->artisan('app:auto-backup')->assertExitCode(0);

    expect(count(Storage::disk('local')->files('backups')))->toBeGreaterThanOrEqual(1);
});

test('system settings page renders google drive oauth ui for super admin', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');

    $this->actingAs($admin);

    Volt::test('settings.system')
        ->assertSee('Sinkronisasi Cloud Google Drive')
        ->assertSee('Login Akun Google (OAuth 2.0')
        ->assertSee('Simpan & Hubungkan Akun Google')
        ->assertSee('Mode Lanjutan (Service Account JSON)');
});
