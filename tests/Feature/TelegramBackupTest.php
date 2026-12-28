<?php

use App\Models\Setting;
use App\Models\User;
use App\Services\BackupService;
use App\Services\TelegramBackupService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed([
        RolePermissionSeeder::class,
    ]);
});

test('telegram backup service detects unique chats from getUpdates', function () {
    Setting::updateOrCreate(['key' => 'telegram_bot_token'], ['value' => '123:abc']);

    Http::fake([
        'https://api.telegram.org/bot123:abc/getUpdates*' => Http::response([
            'ok' => true,
            'result' => [
                [
                    'update_id' => 1,
                    'message' => [
                        'chat' => ['id' => 111222, 'first_name' => 'Agung', 'last_name' => 'Laksono', 'type' => 'private'],
                    ],
                ],
                [
                    'update_id' => 2,
                    'my_chat_member' => [
                        'chat' => ['id' => -100999888, 'title' => 'Backup ERP Kantor', 'type' => 'supergroup'],
                    ],
                ],
                [
                    'update_id' => 3,
                    'message' => [
                        'chat' => ['id' => 111222, 'first_name' => 'Agung', 'last_name' => 'Laksono', 'type' => 'private'],
                    ],
                ],
            ],
        ], 200),
    ]);

    $chats = app(TelegramBackupService::class)->detectRecentChats();

    expect($chats)->toHaveCount(2)
        ->and($chats[0]['id'])->toBe('111222')
        ->and($chats[0]['title'])->toBe('Agung Laksono')
        ->and($chats[1]['id'])->toBe('-100999888')
        ->and($chats[1]['title'])->toBe('Backup ERP Kantor');
});

test('telegram backup service tests connection and sends backup document via sendDocument', function () {
    Storage::fake('local');

    Setting::updateOrCreate(['key' => 'pwa_name'], ['value' => 'PT Maju Jaya']);
    Setting::updateOrCreate(['key' => 'telegram_backup_enabled'], ['value' => 'true']);
    Setting::updateOrCreate(['key' => 'telegram_bot_token'], ['value' => '999:token']);
    Setting::updateOrCreate(['key' => 'telegram_chat_id'], ['value' => '111222, -100333']);
    Setting::updateOrCreate(['key' => 'telegram_backup_mode'], ['value' => TelegramBackupService::MODE_ALL]);

    Http::fake([
        'https://api.telegram.org/bot999:token/getMe' => Http::response([
            'ok' => true,
            'result' => ['username' => 'erp_backup_bot'],
        ], 200),
        'https://api.telegram.org/bot999:token/sendMessage' => Http::response([
            'ok' => true,
            'result' => ['message_id' => 10],
        ], 200),
        'https://api.telegram.org/bot999:token/sendDocument' => Http::response([
            'ok' => true,
            'result' => ['message_id' => 11],
        ], 200),
    ]);

    $tg = app(TelegramBackupService::class);
    $testRes = $tg->testConnection();

    expect($testRes['status'])->toBe('success')
        ->and($testRes['message'])->toContain('@erp_backup_bot')
        ->and($testRes['message'])->toContain('2 tujuan');

    $backupResult = app(BackupService::class)->createBackup(uploadToDrive: false, sendToTelegram: true);

    expect($backupResult['telegram_sent'])->toBeTrue()
        ->and($backupResult['telegram_files'])->toBe(1)
        ->and($backupResult['telegram_error'])->toBeNull();

    Http::assertSent(function (Request $request) {
        return str_contains($request->url(), '/sendDocument') && $request->isMultipart();
    });
});

test('telegram backup service supports database_only mode', function () {
    Storage::fake('local');

    Setting::updateOrCreate(['key' => 'telegram_backup_enabled'], ['value' => 'true']);
    Setting::updateOrCreate(['key' => 'telegram_bot_token'], ['value' => '888:token']);
    Setting::updateOrCreate(['key' => 'telegram_chat_id'], ['value' => '555666']);
    Setting::updateOrCreate(['key' => 'telegram_backup_mode'], ['value' => TelegramBackupService::MODE_DATABASE_ONLY]);

    Http::fake([
        'https://api.telegram.org/bot888:token/sendDocument' => Http::response([
            'ok' => true,
            'result' => ['message_id' => 42],
        ], 200),
    ]);

    $backupResult = app(BackupService::class)->createBackup(uploadToDrive: false, sendToTelegram: true);

    expect($backupResult['telegram_sent'])->toBeTrue()
        ->and($backupResult['telegram_files'])->toBe(1);
});

test('system settings component can detect and select telegram chat id', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');
    $this->actingAs($admin);

    Http::fake([
        'https://api.telegram.org/bot777:tok/getUpdates*' => Http::response([
            'ok' => true,
            'result' => [
                [
                    'update_id' => 1,
                    'message' => [
                        'chat' => ['id' => -100777, 'title' => 'Grup Backup', 'type' => 'supergroup'],
                    ],
                ],
            ],
        ], 200),
    ]);

    Volt::test('settings.system')
        ->set('telegramBotToken', '777:tok')
        ->call('detectTelegramChats')
        ->assertSet('detectedTelegramChats.0.id', '-100777')
        ->call('selectDetectedTelegramChat', '-100777')
        ->assertSet('telegramChatId', '-100777')
        ->assertSee('Kirim Backup ke Telegram');

    expect(Setting::get('telegram_chat_id'))->toBe('-100777');
});
