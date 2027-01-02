<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class ThemeService
{
    public static function presets(): array
    {
        return [
            'sky' => [
                'label' => 'Sky Blue (Default)',
                'swatch' => '#0284c7',
                'light' => '#0284c7',
                'dark' => '#0284c7',
                'content_light' => '#0284c7',
                'content_dark' => '#38bdf8',
                'hover' => '#0369a1',
                'foreground_light' => '#ffffff',
                'foreground_dark' => '#ffffff',
            ],
            'coral' => [
                'label' => 'Coral Rose',
                'swatch' => '#eb7e7a',
                'light' => '#eb7e7a',
                'dark' => '#eb7e7a',
                'content_light' => '#d95d59',
                'content_dark' => '#f29b98',
                'hover' => '#e06d69',
                'foreground_light' => '#ffffff',
                'foreground_dark' => '#ffffff',
            ],
            'indigo' => [
                'label' => 'Indigo',
                'swatch' => '#4f46e5',
                'light' => '#4f46e5',
                'dark' => '#4f46e5',
                'content_light' => '#4f46e5',
                'content_dark' => '#818cf8',
                'hover' => '#4338ca',
                'foreground_light' => '#ffffff',
                'foreground_dark' => '#ffffff',
            ],
            'emerald' => [
                'label' => 'Emerald',
                'swatch' => '#059669',
                'light' => '#059669',
                'dark' => '#059669',
                'content_light' => '#059669',
                'content_dark' => '#34d399',
                'hover' => '#047857',
                'foreground_light' => '#ffffff',
                'foreground_dark' => '#ffffff',
            ],
            'violet' => [
                'label' => 'Violet',
                'swatch' => '#7c3aed',
                'light' => '#7c3aed',
                'dark' => '#7c3aed',
                'content_light' => '#7c3aed',
                'content_dark' => '#a78bfa',
                'hover' => '#6d28d9',
                'foreground_light' => '#ffffff',
                'foreground_dark' => '#ffffff',
            ],
            'amber' => [
                'label' => 'Amber',
                'swatch' => '#d97706',
                'light' => '#d97706',
                'dark' => '#d97706',
                'content_light' => '#b45309',
                'content_dark' => '#fbbf24',
                'hover' => '#b45309',
                'foreground_light' => '#ffffff',
                'foreground_dark' => '#ffffff',
            ],
            'rose' => [
                'label' => 'Rose',
                'swatch' => '#e11d48',
                'light' => '#e11d48',
                'dark' => '#e11d48',
                'content_light' => '#e11d48',
                'content_dark' => '#fb7185',
                'hover' => '#be123c',
                'foreground_light' => '#ffffff',
                'foreground_dark' => '#ffffff',
            ],
            'zinc' => [
                'label' => 'Monokrom',
                'swatch' => '#27272a',
                'light' => '#18181b',
                'dark' => '#e4e4e7',
                'content_light' => '#18181b',
                'content_dark' => '#f4f4f5',
                'hover' => '#27272a',
                'foreground_light' => '#ffffff',
                'foreground_dark' => '#18181b',
            ],
        ];
    }

    public static function resolvePalette(?string $value, string $fallbackKey = 'sky'): array
    {
        $presets = self::presets();
        $key = trim((string) $value);

        if ($key !== '' && isset($presets[$key])) {
            return $presets[$key];
        }

        if (preg_match('/^#([A-Fa-f0-9]{6})$/', $key)) {
            $hex = strtolower($key);
            $hover = self::adjustBrightness($hex, -18);
            $darkContent = self::adjustBrightness($hex, 35);
            $foreground = self::isLightHex($hex) ? '#18181b' : '#ffffff';

            return [
                'label' => 'Kustom',
                'swatch' => $hex,
                'light' => $hex,
                'dark' => $hex,
                'content_light' => $hex,
                'content_dark' => $darkContent,
                'hover' => $hover,
                'foreground_light' => $foreground,
                'foreground_dark' => $foreground,
            ];
        }

        return $presets[$fallbackKey] ?? $presets['sky'];
    }

    public static function activeAppPalette(): array
    {
        $userOverride = request()->cookie('user_accent_color');
        if (! empty($userOverride)) {
            return self::resolvePalette($userOverride, 'sky');
        }

        $global = Cache::rememberForever('setting_app_accent_color', function () {
            if (! Schema::hasTable('settings')) {
                return 'sky';
            }

            return Setting::where('key', 'app_accent_color')->value('value') ?? 'sky';
        });

        return self::resolvePalette($global, 'sky');
    }

    public static function activeLoginPalette(): array
    {
        $loginAccent = Cache::rememberForever('setting_login_accent_color', function () {
            if (! Schema::hasTable('settings')) {
                return 'app';
            }

            return Setting::where('key', 'login_accent_color')->value('value') ?? 'app';
        });

        if ($loginAccent === 'app' || $loginAccent === '') {
            return self::activeAppPalette();
        }

        return self::resolvePalette($loginAccent, 'sky');
    }

    private static function adjustBrightness(string $hex, int $steps): string
    {
        $hex = ltrim($hex, '#');
        $r = max(0, min(255, hexdec(substr($hex, 0, 2)) + $steps));
        $g = max(0, min(255, hexdec(substr($hex, 2, 2)) + $steps));
        $b = max(0, min(255, hexdec(substr($hex, 4, 2)) + $steps));

        return sprintf('#%02x%02x%02x', $r, $g, $b);
    }

    private static function isLightHex(string $hex): bool
    {
        $hex = ltrim($hex, '#');
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));
        $luminance = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;

        return $luminance > 0.72;
    }
}
