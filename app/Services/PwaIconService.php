<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Intervention\Image\Alignment;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;

class PwaIconService
{
    /**
     * Generate standard PWA PNG icons (192x192, 512x512, and maskable 512x512)
     * from raw image binary data into the target directory.
     */
    public static function generatePngSet(string $binary, string $targetDir, string $backgroundColor = '#ffffff'): void
    {
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }

        $manager = ImageManager::usingDriver(GdDriver::class);
        $safeBg = self::normalizeHexColor($backgroundColor);

        // 192x192 (purpose: any)
        $icon192 = $manager->decodeBinary($binary)
            ->contain(192, 192, '#00000000')
            ->encodeUsingFormat(Format::PNG);
        file_put_contents(rtrim($targetDir, '/') . '/icon-192x192.png', (string) $icon192);

        // 512x512 (purpose: any)
        $icon512 = $manager->decodeBinary($binary)
            ->contain(512, 512, '#00000000')
            ->encodeUsingFormat(Format::PNG);
        file_put_contents(rtrim($targetDir, '/') . '/icon-512x512.png', (string) $icon512);

        // 512x512 (purpose: maskable) with 75% safe-zone inner icon on solid background
        $inner = $manager->decodeBinary($binary)->contain(384, 384, '#00000000');
        $maskable = $manager->createImage(512, 512)
            ->fill($safeBg)
            ->insert($inner, 0, 0, Alignment::CENTER)
            ->encodeUsingFormat(Format::PNG);
        file_put_contents(rtrim($targetDir, '/') . '/icon-maskable-512x512.png', (string) $maskable);
    }

    /**
     * Generate a 180x180 opaque PNG for iOS apple-touch-icon.
     */
    public static function generateAppleTouchIcon(string $binary, string $targetFile, string $backgroundColor = '#ffffff'): void
    {
        $parentDir = dirname($targetFile);
        if (!is_dir($parentDir)) {
            mkdir($parentDir, 0755, true);
        }

        $manager = ImageManager::usingDriver(GdDriver::class);
        $safeBg = self::normalizeHexColor($backgroundColor);

        $appleIcon = $manager->decodeBinary($binary)
            ->contain(180, 180, $safeBg)
            ->encodeUsingFormat(Format::PNG);

        file_put_contents($targetFile, (string) $appleIcon);
    }

    /**
     * Ensure resized PNG icon variants exist on the public disk for a stored pwa_icon.
     */
    public static function ensureStorageIconsExist(string $pwaIconRelativePath, string $backgroundColor = '#ffffff'): bool
    {
        $disk = Storage::disk('public');

        $required = [
            'pwa/icon-192x192.png',
            'pwa/icon-512x512.png',
            'pwa/icon-maskable-512x512.png',
        ];

        $allExist = true;
        foreach ($required as $path) {
            if (!$disk->exists($path)) {
                $allExist = false;
                break;
            }
        }

        if ($allExist) {
            return true;
        }

        if (!$disk->exists($pwaIconRelativePath)) {
            return false;
        }

        $binary = $disk->get($pwaIconRelativePath);
        if (!$binary) {
            return false;
        }

        self::generatePngSet($binary, $disk->path('pwa'), $backgroundColor);

        return true;
    }

    /**
     * Resolve versioned iOS apple-touch-icon URL, generating it on demand if missing.
     */
    public static function appleTouchIconUrl(?string $pwaIconPath, string $backgroundColor = '#ffffff'): string
    {
        $disk = Storage::disk('public');

        if ($pwaIconPath && $disk->exists($pwaIconPath)) {
            $storageApplePath = 'pwa/apple-touch-icon.png';

            if (! $disk->exists($storageApplePath)) {
                $binary = $disk->get($pwaIconPath);
                if ($binary) {
                    self::generateAppleTouchIcon($binary, $disk->path($storageApplePath), $backgroundColor);
                    @copy($disk->path($storageApplePath), public_path('apple-touch-icon.png'));
                }
            }

            if ($disk->exists($storageApplePath)) {
                $v = @filemtime($disk->path($storageApplePath)) ?: time();

                return asset('storage/' . $storageApplePath) . '?v=' . $v;
            }
        }

        $rootApple = public_path('apple-touch-icon.png');
        $v = file_exists($rootApple) ? (@filemtime($rootApple) ?: time()) : time();

        return asset('apple-touch-icon.png') . '?v=' . $v;
    }

    /**
     * Resolve manifest icon entries (custom uploaded icons or default static icons).
     *
     * @return array<int, array{src: string, sizes: string, type: string, purpose: string}>
     */
    public static function manifestIcons(?string $pwaIconPath, string $backgroundColor = '#ffffff'): array
    {
        if ($pwaIconPath && self::ensureStorageIconsExist($pwaIconPath, $backgroundColor)) {
            $disk = Storage::disk('public');
            $v192 = @filemtime($disk->path('pwa/icon-192x192.png')) ?: time();
            $v512 = @filemtime($disk->path('pwa/icon-512x512.png')) ?: time();
            $vMask = @filemtime($disk->path('pwa/icon-maskable-512x512.png')) ?: time();

            return [
                [
                    'src'     => asset('storage/pwa/icon-192x192.png') . '?v=' . $v192,
                    'sizes'   => '192x192',
                    'type'    => 'image/png',
                    'purpose' => 'any',
                ],
                [
                    'src'     => asset('storage/pwa/icon-512x512.png') . '?v=' . $v512,
                    'sizes'   => '512x512',
                    'type'    => 'image/png',
                    'purpose' => 'any',
                ],
                [
                    'src'     => asset('storage/pwa/icon-maskable-512x512.png') . '?v=' . $vMask,
                    'sizes'   => '512x512',
                    'type'    => 'image/png',
                    'purpose' => 'maskable',
                ],
            ];
        }

        return [
            [
                'src'     => asset('icons/icon-192x192.png'),
                'sizes'   => '192x192',
                'type'    => 'image/png',
                'purpose' => 'any',
            ],
            [
                'src'     => asset('icons/icon-512x512.png'),
                'sizes'   => '512x512',
                'type'    => 'image/png',
                'purpose' => 'any',
            ],
            [
                'src'     => asset('icons/icon-maskable-512x512.png'),
                'sizes'   => '512x512',
                'type'    => 'image/png',
                'purpose' => 'maskable',
            ],
        ];
    }

    protected static function normalizeHexColor(string $color): string
    {
        $trimmed = trim($color);
        if (preg_match('/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/', $trimmed)) {
            return $trimmed;
        }

        return '#ffffff';
    }
}
