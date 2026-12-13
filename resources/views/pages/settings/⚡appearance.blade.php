<?php

use Livewire\Component;
use Livewire\Attributes\Title;
use Illuminate\Support\Facades\Cookie;

new #[Title('Appearance settings')] class extends Component {
    public string $layoutMode = 'floating';

    public function mount()
    {
        $this->layoutMode = request()->cookie('layout_mode', 'floating');
    }

    public function updatedLayoutMode($value)
    {
        // Save to cookie for 1 year
        Cookie::queue('layout_mode', $value, 60 * 24 * 365);
        
        // Force a hard reload to ensure the layout wrapper is completely changed
        // Use window.top to ensure it reloads the main parent window if inside an iframe
        $this->js('window.top.location.reload()');
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading class="sr-only">{{ __('Appearance settings') }}</flux:heading>

    <x-pages::settings.layout :heading="__('Appearance')" :subheading="__('Update the appearance settings for your account')">
        
        <flux:radio.group x-data variant="segmented" x-model="$flux.appearance" label="Tema Aplikasi">
            <flux:radio value="light" icon="sun">{{ __('Light') }}</flux:radio>
            <flux:radio value="dark" icon="moon">{{ __('Dark') }}</flux:radio>
            <flux:radio value="system" icon="computer-desktop">{{ __('System') }}</flux:radio>
        </flux:radio.group>

        <flux:separator class="my-6" />

        <flux:radio.group wire:model.live="layoutMode" variant="segmented" label="Layout Navigasi" x-on:change="localStorage.removeItem('dock_recent_tabs')">
            <flux:radio value="sidebar" icon="bars-4">Sidebar</flux:radio>
            <flux:radio value="floating" icon="squares-2x2">Speed Dial</flux:radio>
            <flux:radio value="dock" icon="computer-desktop">Dock & Tabs</flux:radio>
        </flux:radio.group>
        
        <div class="mt-2 text-sm text-zinc-500">
            Pilihan layout navigasi ini disimpan di <em>browser</em> Anda (Cookie). Mode <strong>Sidebar</strong> aktif pada layar Tablet Horisontal &amp; Desktop (&ge; 1024px) dan otomatis beralih ke <strong>Speed Dial (Floating)</strong> pada HP &amp; Tablet Portrait (&lt; 1024px).
        </div>

    </x-pages::settings.layout>
</section>
