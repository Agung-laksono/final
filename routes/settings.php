<?php

use App\Http\Controllers\GoogleDriveOAuthController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;

Route::middleware(['auth'])->group(function () {
    Route::get('settings', function () {
        if (auth()->user()->can('profile.view')) {
            return redirect()->route('profile.edit');
        }

        return redirect()->route('security.edit');
    })->name('settings.index');

    Route::middleware('can:profile.view')->group(function () {
        Route::livewire('settings/profile', 'pages::settings.profile')->name('profile.edit');
    });
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('settings/appearance', 'pages::settings.appearance')->name('appearance.edit');

    Route::livewire('settings/security', 'pages::settings.security')
        ->name('security.edit');

    Route::middleware(['can:users.view'])->group(function () {
        Volt::route('settings/users', 'settings.users')->name('settings.users');
    });

    Route::middleware(['role:Super Admin'])->group(function () {
        Volt::route('settings/integrations', 'settings.integrations')->name('settings.integrations');
        Volt::route('settings/brands', 'settings.brands')->name('settings.brands');
        Volt::route('settings/pwa', 'settings.pwa')->name('settings.pwa');
        Volt::route('settings/navigation', 'settings.navigation-icons')->name('settings.navigation');
        Volt::route('settings/workflow', 'settings.workflow')->name('settings.workflow');
        Volt::route('settings/system', 'settings.system')->name('settings.system');

        Route::get('settings/google-drive/connect', [GoogleDriveOAuthController::class, 'connect'])
            ->name('settings.google-drive.connect');
        Route::get('settings/google-drive/callback', [GoogleDriveOAuthController::class, 'callback'])
            ->name('settings.google-drive.callback');

        Route::get('settings/system/download-backup/{name}', function ($name) {
            $safeName = basename((string) $name);
            $path = Storage::disk('local')->path('backups/'.$safeName);
            if (! file_exists($path)) {
                abort(404, 'File backup tidak ditemukan.');
            }

            return response()->download($path);
        })->name('settings.backup.download');
    });
});
