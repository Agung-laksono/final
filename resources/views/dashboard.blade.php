<x-layouts::app :title="__('Dashboard')">
    <div class="flex h-full w-full flex-1 flex-col gap-3 sm:gap-4 pb-24 md:pb-20 lg:pb-10 rounded-xl">
        @if(session('error'))
            <div class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-900/30 rounded-xl p-4 flex gap-4 items-center">
                <flux:icon.shield-exclamation class="w-8 h-8 text-red-500" />
                <div>
                    <h3 class="font-semibold text-lg text-red-700 dark:text-red-400">Akses Ditolak</h3>
                    <p class="text-sm text-red-600 dark:text-red-500">{{ session('error') }}</p>
                </div>
            </div>
        @endif
        
        <!-- Onboarding / Setup Guide -->
        <livewire:dashboard.onboarding-widget />
        
        <!-- Widget Pengumuman CMS -->
        <livewire:dashboard.announcement-widget />

        @if(auth()->user()->hasAnyRole(['Super Admin', 'Manager']))
            <livewire:dashboard.solo-cockpit />
        @else
            <livewire:dashboard.staff-workbench />
        @endif
    </div>
    
    <livewire:dashboard.announcement-modal />
</x-layouts::app>
