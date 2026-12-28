<?php

namespace App\Http\Controllers;

use App\Services\GoogleDriveService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class GoogleDriveOAuthController extends Controller
{
    private const SESSION_STATE_KEY = 'google_drive_oauth_state';

    /**
     * Redirect Super Admin to Google OAuth consent screen.
     */
    public function connect(Request $request, GoogleDriveService $googleDrive): RedirectResponse
    {
        if (! $googleDrive->hasOAuthClientConfig()) {
            return redirect()
                ->route('settings.system', ['tab' => 'backup'])
                ->with('gdrive_error', 'Client ID dan Client Secret Google OAuth belum diisi.');
        }

        $state = Str::random(40);
        $request->session()->put(self::SESSION_STATE_KEY, $state);

        return redirect()->away($googleDrive->createAuthUrl($state));
    }

    /**
     * Handle Google OAuth callback, verify CSRF state, and store refresh token + backup folder.
     */
    public function callback(Request $request, GoogleDriveService $googleDrive): RedirectResponse
    {
        if ($request->filled('error')) {
            $request->session()->forget(self::SESSION_STATE_KEY);
            $errorMsg = $request->string('error_description')->toString() ?: $request->string('error')->toString();

            return redirect()
                ->route('settings.system', ['tab' => 'backup'])
                ->with('gdrive_error', 'Otorisasi Google Drive dibatalkan atau ditolak: '.$errorMsg);
        }

        $expectedState = (string) $request->session()->pull(self::SESSION_STATE_KEY, '');
        $incomingState = (string) $request->query('state', '');

        if ($expectedState === '' || ! hash_equals($expectedState, $incomingState)) {
            return redirect()
                ->route('settings.system', ['tab' => 'backup'])
                ->with('gdrive_error', 'Sesi otorisasi Google Drive tidak valid atau kedaluwarsa. Silakan coba lagi.');
        }

        $code = (string) $request->query('code', '');
        if ($code === '') {
            return redirect()
                ->route('settings.system', ['tab' => 'backup'])
                ->with('gdrive_error', 'Kode otorisasi dari Google tidak ditemukan.');
        }

        try {
            $info = $googleDrive->handleOAuthCallback($code);
            $account = $info['email'] !== '' ? " ({$info['email']})" : '';
            $message = "Google Drive berhasil terhubung{$account}! Folder backup: \"{$info['folder_name']}\".";

            return redirect()
                ->route('settings.system', ['tab' => 'backup'])
                ->with('gdrive_success', $message);
        } catch (\Throwable $e) {
            return redirect()
                ->route('settings.system', ['tab' => 'backup'])
                ->with('gdrive_error', $e->getMessage());
        }
    }
}
