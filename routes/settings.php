<?php

use App\Http\Controllers\GoogleDriveOAuthController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Livewire\Volt\Volt;

Route::middleware(['auth'])->group(function () {
    Route::post('settings/layout-mode', function (Request $request) {
        $validator = Validator::make($request->all(), [
            'mode' => ['required', 'in:sidebar,floating,floating_grid,dock'],
        ]);

        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $validator->errors()->first(),
                    'errors' => $validator->errors(),
                ], 422);
            }

            return back()->withErrors($validator);
        }

        $mode = $validator->validated()['mode'];
        Cookie::queue('layout_mode', $mode, 60 * 24 * 365);

        if ($request->expectsJson()) {
            return response()->json(['mode' => $mode]);
        }

        return back();
    })->name('settings.layout-mode');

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
