@props(['searchModel' => null, 'searchPlaceholder' => 'Cari...'])

<div data-docked-toolbar
     x-data="{
        searchFocused: false,
        lastScroll: 0,
        show: true,
        isSidebarDesktop: document.body?.dataset?.layoutMode === 'sidebar' && window.innerWidth >= 1024,
        syncTableToolbar() {
            this.isSidebarDesktop = document.body?.dataset?.layoutMode === 'sidebar' && window.innerWidth >= 1024;
            window.updateHeaderToolbarSpace?.();
        },
        destroy() {
            if (this._tblToolbarResizeObserver) {
                this._tblToolbarResizeObserver.disconnect();
                this._tblToolbarResizeObserver = null;
            }
            if (this._tblParentObserver) {
                this._tblParentObserver.disconnect();
                this._tblParentObserver = null;
            }
            if (this._tblWinResize) {
                window.removeEventListener('resize', this._tblWinResize);
                this._tblWinResize = null;
            }
            window.updateHeaderToolbarSpace?.();
        }
     }"
     x-init="
        $nextTick(() => syncTableToolbar());
        const ro = new ResizeObserver(() => window.updateHeaderToolbarSpace?.());
        ro.observe($el);
        this._tblToolbarResizeObserver = ro;
        if ($el.parentElement) {
            const po = new MutationObserver(() => syncTableToolbar());
            po.observe($el.parentElement, { attributes: true, attributeFilter: ['class', 'style'] });
            this._tblParentObserver = po;
        }
        Livewire.hook('commit', ({ succeed }) => {
            succeed(() => $nextTick(() => syncTableToolbar()));
        });
        this._tblWinResize = () => syncTableToolbar();
        window.addEventListener('resize', this._tblWinResize);
     "
     @scroll.window="
        if (isSidebarDesktop) {
            show = true;
            return;
        }
        let current = window.scrollY;
        if (current > 50 && current > lastScroll) { 
            show = false; 
        } else if (current < lastScroll) { 
            show = true; 
        }
        lastScroll = current;
     "
     class="sticky top-0 z-[60] flex items-center justify-between gap-1 sm:gap-4 bg-white/90 dark:bg-zinc-900/90 backdrop-blur-md px-2 py-1.5 sm:px-6 sm:py-3 mb-4 sm:mb-6 border border-zinc-200/50 dark:border-zinc-800/50 shadow-sm rounded-xl transition-transform duration-300 in-data-[layout-mode=sidebar]:lg:fixed in-data-[layout-mode=sidebar]:lg:top-0 in-data-[layout-mode=sidebar]:lg:left-auto in-data-[layout-mode=sidebar]:lg:h-14 in-data-[layout-mode=sidebar]:lg:z-[35] in-data-[layout-mode=sidebar]:lg:w-auto in-data-[layout-mode=sidebar]:lg:max-w-[calc(100vw-340px)] in-data-[layout-mode=sidebar]:lg:gap-2 in-data-[layout-mode=sidebar]:lg:bg-transparent in-data-[layout-mode=sidebar]:lg:dark:bg-transparent in-data-[layout-mode=sidebar]:lg:backdrop-blur-none in-data-[layout-mode=sidebar]:lg:px-0 in-data-[layout-mode=sidebar]:lg:py-0 in-data-[layout-mode=sidebar]:lg:mb-0 in-data-[layout-mode=sidebar]:lg:border-0 in-data-[layout-mode=sidebar]:lg:shadow-none in-data-[layout-mode=sidebar]:lg:rounded-none in-data-[layout-mode=sidebar]:lg:translate-none!"
     :style="isSidebarDesktop ? { right: 'var(--header-right-offset, 128px)' } : {}"
     :class="show ? 'translate-y-0' : '-translate-y-full'">
     
    @if($searchModel)
    <div class="flex-1 min-w-0 transition-all duration-500 ease-out in-data-[layout-mode=sidebar]:lg:flex-none in-data-[layout-mode=sidebar]:lg:w-44 in-data-[layout-mode=sidebar]:xl:w-56 in-data-[layout-mode=sidebar]:2xl:w-64">
        <flux:input 
            x-on:focus="searchFocused = !isSidebarDesktop && window.innerWidth < 1098" 
            x-on:blur="searchFocused = false"
            wire:model.live.debounce.300ms="{{ $searchModel }}" 
            icon="magnifying-glass" 
            placeholder="{{ $searchPlaceholder }}"
            class="[&_input]:h-8 [&_input]:text-xs sm:[&_input]:h-9.5 sm:[&_input]:text-sm in-data-[layout-mode=sidebar]:lg:[&_input]:h-8 in-data-[layout-mode=sidebar]:lg:[&_input]:text-xs" />
    </div>
    @endif
    
    <div class="flex items-center shrink-0 transition-all duration-500 ease-out origin-right max-sm:[&_.flex.border]:h-8 max-sm:[&_.flex.border]:items-center max-sm:[&_button]:h-8 max-sm:[&_button]:!py-0 max-sm:[&_button]:!px-2 max-sm:[&_button]:!text-[9px] max-sm:[&_button_svg]:!w-3.5 max-sm:[&_button_svg]:!h-3.5 max-sm:[&_a]:!h-8 max-sm:[&_a]:!py-0 max-sm:[&_a]:!px-2 max-sm:[&_a]:!text-[9px] max-sm:[&_a_svg]:!w-3.5 max-sm:[&_a_svg]:!h-3.5 gap-1 sm:gap-2"
         :class="searchFocused ? 'max-w-0 opacity-0 scale-95 !gap-0 !mx-0 overflow-hidden' : 'max-w-[700px] opacity-100 scale-100 overflow-visible'">
         
        {{ $slot }}
    </div>
</div>
