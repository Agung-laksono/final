<?php

use App\Models\Setting;
use App\Services\ThemeService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Appearance settings')] class extends Component {
    public string $layoutMode = 'floating';
    public string $accentColor = '';
    public string $customAccentHex = '#0284c7';

    public function mount(): void
    {
        $this->layoutMode = request()->cookie('layout_mode', 'floating');
        $cookieAccent = (string) request()->cookie('user_accent_color', '');
        $this->accentColor = $cookieAccent;

        if (str_starts_with($cookieAccent, '#')) {
            $this->customAccentHex = $cookieAccent;
        } else {
            $this->customAccentHex = ThemeService::activeAppPalette()['swatch'] ?? '#0284c7';
        }
    }

    public function updatedLayoutMode($value): void
    {
        Cookie::queue('layout_mode', $value, 60 * 24 * 365);
        $this->js('window.top.location.reload()');
    }

    public function setAccentColor(string $value): void
    {
        if ($value === '') {
            Cookie::queue(Cookie::forget('user_accent_color'));
            $this->accentColor = '';
        } else {
            $this->accentColor = $value;
            $this->customAccentHex = ThemeService::resolvePalette($value, 'sky')['swatch'] ?? '#0284c7';
            Cookie::queue('user_accent_color', $value, 60 * 24 * 365);
        }

        $this->js('window.top.location.reload()');
    }

    public function resetTheme(): void
    {
        Cookie::queue(Cookie::forget('user_accent_color'));
        $this->accentColor = '';
        $globalKey = Cache::get('setting_app_accent_color')
            ?? Setting::where('key', 'app_accent_color')->value('value')
            ?? 'sky';
        $this->customAccentHex = ThemeService::resolvePalette($globalKey, 'sky')['swatch'] ?? '#0284c7';

        $this->js("try { if (window.\$flux) { window.\$flux.appearance = 'system'; } localStorage.removeItem('flux.appearance'); } catch (e) {} window.top.location.reload();");
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading class="sr-only">{{ __('Appearance settings') }}</flux:heading>

    <x-pages::settings.layout :heading="__('Appearance')" :subheading="__('Update the appearance settings for your account')">

        <div class="flex flex-wrap items-center justify-between gap-3">
            <flux:radio.group x-data variant="segmented" x-model="$flux.appearance" label="Tema Aplikasi">
                <flux:radio value="light" icon="sun">{{ __('Light') }}</flux:radio>
                <flux:radio value="dark" icon="moon">{{ __('Dark') }}</flux:radio>
                <flux:radio value="system" icon="computer-desktop">{{ __('System') }}</flux:radio>
            </flux:radio.group>

            <flux:button
                type="button"
                wire:click="resetTheme"
                variant="outline"
                size="sm"
                icon="arrow-path"
                title="Kembalikan mode terang/gelap dan warna aksen ke pengaturan default sistem"
            >
                Reset Tema ke Default
            </flux:button>
        </div>

        <flux:separator class="my-6" />

        {{-- Warna Aksen Personal --}}
        <div class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <flux:label>Warna Aksen Tampilan</flux:label>
                    <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-0.5">Mengubah warna tombol utama, fokus input, navigasi aktif, dan halaman login pada perangkat ini.</p>
                </div>
                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium {{ $accentColor === '' ? 'bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300' : 'bg-accent/10 text-accent-content' }}">
                    {{ $accentColor === '' ? 'Mengikuti Default Sistem' : 'Aksen Kustom Aktif' }}
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-2.5 pt-1">
                @foreach(ThemeService::presets() as $key => $preset)
                    @php $isSelected = $accentColor === $key; @endphp
                    <button
                        type="button"
                        wire:click="setAccentColor('{{ $key }}')"
                        title="{{ $preset['label'] }}"
                        class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl border text-xs font-medium transition-all {{ $isSelected ? 'border-accent ring-1 ring-accent bg-accent/10 text-accent-content shadow-xs' : 'border-zinc-200 dark:border-zinc-700 hover:bg-zinc-50 dark:hover:bg-zinc-800/60' }}"
                    >
                        <span class="w-4 h-4 rounded-full shrink-0 ring-1 ring-black/10" style="background-color: {{ $preset['swatch'] }};"></span>
                        <span>{{ $preset['label'] }}</span>
                    </button>
                @endforeach

                <div class="inline-flex items-center gap-2 px-2.5 py-1 rounded-xl border {{ str_starts_with($accentColor, '#') ? 'border-accent ring-1 ring-accent bg-accent/10' : 'border-zinc-200 dark:border-zinc-700' }}">
                    <input
                        type="color"
                        wire:model.live="customAccentHex"
                        class="w-6 h-6 rounded cursor-pointer border-0 bg-transparent p-0"
                        title="Pilih warna kustom"
                    />
                    <button
                        type="button"
                        wire:click="setAccentColor('{{ $customAccentHex }}')"
                        class="text-xs font-medium text-zinc-700 dark:text-zinc-200 hover:text-accent-content hover:underline"
                    >
                        Terapkan Kustom
                    </button>
                </div>
            </div>
        </div>

        <flux:separator class="my-6" />

        <flux:radio.group wire:model.live="layoutMode" variant="segmented" label="Layout Navigasi" x-on:change="localStorage.removeItem('dock_recent_tabs')">
            <flux:radio value="sidebar" icon="bars-4">Sidebar</flux:radio>
            <flux:radio value="floating" icon="squares-2x2">Speed Dial</flux:radio>
            <flux:radio value="floating_grid" icon="device-phone-mobile">Android Grid</flux:radio>
            <flux:radio value="dock" icon="computer-desktop">Dock &amp; Tabs</flux:radio>
        </flux:radio.group>

        <div class="mt-2 text-sm text-zinc-500">
            Pilihan layout navigasi ini disimpan di <em>browser</em> Anda (Cookie). Mode <strong>Sidebar</strong> aktif pada layar Tablet Horisontal &amp; Desktop (&ge; 1024px) dan otomatis beralih ke <strong>Speed Dial (Floating)</strong> pada HP &amp; Tablet Portrait (&lt; 1024px). Mode <strong>Android Grid</strong> menampilkan menu floating bertingkat ala grid aplikasi Android yang menyimpan posisi menu terakhir.
        </div>

    </x-pages::settings.layout>
</section>
