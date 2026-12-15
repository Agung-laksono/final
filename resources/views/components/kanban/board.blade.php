@props([
    'componentId',
    'workspaceId' => null,
    'searchModel' => 'search',
    'searchPlaceholder' => 'Cari...',
    'viewMode' => 'kanban',
    'title' => null,
    'subtitle' => null,
])

<div {{ $attributes->merge(['class' => 'kanban-root relative flex flex-col w-full']) }}
     x-data="{ 
        showHeader: localStorage.getItem('kanban-{{ $componentId }}-header-user-{{ auth()->id() }}') !== 'false',
        isSidebarDesktop: document.body?.dataset?.layoutMode === 'sidebar' && window.innerWidth >= 1024,
        transparent: true,
        activeId: null,
        processingId: null,
        isDown: false,
        startX: 0,
        scrollLeft: 0,
        startDragging(e) {
            if (e.target !== this.$refs.boardContainer && e.target !== this.$refs.boardContainer.firstElementChild) {
                return;
            }
            this.isDown = true;
            this.startX = e.pageX - this.$refs.boardContainer.offsetLeft;
            this.scrollLeft = this.$refs.boardContainer.scrollLeft;
        },
        stopDragging() {
            this.isDown = false;
        },
        drag(e) {
            if(!this.isDown) return;
            e.preventDefault();
            const x = e.pageX - this.$refs.boardContainer.offsetLeft;
            const walk = (x - this.startX) * 1.5;
            this.$refs.boardContainer.scrollLeft = this.scrollLeft - walk;
        },
        resetViewport(mainContainer = null) {
            const mc = mainContainer || this.$el?.closest('[data-flux-main]') || document.querySelector('[data-flux-main]');
            if (mc) {
                ['padding', 'margin', 'display', 'flex-direction', 'height', 'max-height', 'min-height'].forEach((prop) => {
                    mc.style.removeProperty(prop);
                });
            }
            ['overflow', 'padding', 'margin'].forEach((prop) => {
                document.body.style.removeProperty(prop);
            });
        },
        syncViewport() {
            if (!this.$el || !this.$el.isConnected) return;
            this.isSidebarDesktop = document.body?.dataset?.layoutMode === 'sidebar' && window.innerWidth >= 1024;
            const elStyle = getComputedStyle(this.$el);
            const parentStyle = this.$el.parentElement ? getComputedStyle(this.$el.parentElement) : null;
            const isKanbanVisible = elStyle.display !== 'none'
                && (!parentStyle || parentStyle.display !== 'none')
                && this.$el.getClientRects().length > 0;
            const mainContainer = this.$el.closest('[data-flux-main]');

            if (isKanbanVisible) {
                const headerEl = document.querySelector('header[data-flux-header]');
                const isHeaderVisible = headerEl && getComputedStyle(headerEl).display !== 'none';
                const topOffset = isHeaderVisible ? Math.max(0, Math.round(headerEl.getBoundingClientRect().height)) : 0;
                const targetHeight = topOffset > 0 ? `calc(100dvh - ${topOffset}px)` : '100dvh';

                this.$el.style.height = targetHeight;

                if (mainContainer) {
                    mainContainer.style.setProperty('padding', '0', 'important');
                    mainContainer.style.setProperty('margin', '0', 'important');
                    mainContainer.style.setProperty('display', 'flex', 'important');
                    mainContainer.style.setProperty('flex-direction', 'column', 'important');
                    mainContainer.style.setProperty('height', targetHeight, 'important');
                    mainContainer.style.setProperty('max-height', targetHeight, 'important');
                    mainContainer.style.setProperty('min-height', '0', 'important');
                }
                document.body.style.setProperty('overflow', 'hidden', 'important');
                document.body.style.setProperty('padding', '0', 'important');
                document.body.style.setProperty('margin', '0', 'important');
            } else {
                this.resetViewport(mainContainer);
            }
            window.updateHeaderToolbarSpace?.();
        },
        destroy() {
            if (this._kanbanViewportObserver) {
                this._kanbanViewportObserver.disconnect();
                this._kanbanViewportObserver = null;
            }
            if (this._kanbanToolbarResizeObserver) {
                this._kanbanToolbarResizeObserver.disconnect();
                this._kanbanToolbarResizeObserver = null;
            }
            if (this._kanbanWindowResize) {
                window.removeEventListener('resize', this._kanbanWindowResize);
                this._kanbanWindowResize = null;
            }
            if (this._handleKanbanNavigating) {
                document.removeEventListener('livewire:navigating', this._handleKanbanNavigating);
                this._handleKanbanNavigating = null;
            }
            this.resetViewport();
            window.updateHeaderToolbarSpace?.();
        }
     }" 
     x-init="
        $watch('showHeader', value => localStorage.setItem('kanban-{{ $componentId }}-header-user-{{ auth()->id() }}', value));
        Livewire.hook('commit', ({ component, succeed }) => {
            succeed(() => {
                processingId = null;
                activeId = null;
                $nextTick(() => syncViewport());
            })
        });
        
        $nextTick(() => {
            syncViewport();
            if ($el.parentElement) {
                const observer = new MutationObserver(() => syncViewport());
                observer.observe($el.parentElement, { attributes: true, attributeFilter: ['class', 'style'] });
                this._kanbanViewportObserver = observer;
            }
            if ($refs.kanbanHeaderControls) {
                const ro = new ResizeObserver(() => window.updateHeaderToolbarSpace?.());
                ro.observe($refs.kanbanHeaderControls);
                this._kanbanToolbarResizeObserver = ro;
            }
        });

        this._kanbanWindowResize = () => syncViewport();
        window.addEventListener('resize', this._kanbanWindowResize);
        this._handleKanbanNavigating = () => resetViewport();
        document.addEventListener('livewire:navigating', this._handleKanbanNavigating, { once: true });
        
        @if($workspaceId)
        // Subscribe ke Pusher channel workspace untuk sinkronisasi realtime antar user
        $nextTick(() => {
            if (!window.Echo) return;
            
            // Debounce: cegah multiple rapid-fire reloads dalam 800ms
            let reloadDebounceTimer = null;

            window.Echo.channel('workspace.{{ $workspaceId }}')
                .listen('.WorkspaceTaskUpdated', (event) => {
                    // Smart delay berdasarkan prioritas aksi
                    const lowPriorityActions = ['comment_added', 'attachment_uploaded', 'task_updated'];
                    const delay = lowPriorityActions.includes(event.action) ? 1500 : 300;
                    
                    // Filter: Hanya tampilkan toast jika user saat ini adalah assignee di tugas tersebut
                    const currentUserId = {{ auth()->id() }};
                    const assigneeIds = event.data?.assignee_ids || [];
                    const isAssignee = assigneeIds.includes(currentUserId);
                    
                    if (isAssignee) {
                        const taskId = event.data?.task_id;
                        let cardIsVisible = false;
                        
                        if (taskId) {
                            const cardEl = document.querySelector(`[data-id='${taskId}']`);
                            if (cardEl) {
                                const rect = cardEl.getBoundingClientRect();
                                cardIsVisible = (
                                    rect.top >= 0 &&
                                    rect.left >= 0 &&
                                    rect.bottom <= (window.innerHeight || document.documentElement.clientHeight) &&
                                    rect.right <= (window.innerWidth || document.documentElement.clientWidth)
                                );
                            }
                        }

                        if (cardIsVisible && taskId) {
                            // Munculkan inline toast di dalam card (disembunyikan global toast)
                            window.dispatchEvent(new CustomEvent(`task-inline-toast-${taskId}`, {
                                detail: {
                                    user: event.data.user,
                                    avatar: event.data.user_avatar,
                                    message: event.data.message
                                }
                            }));
                        } else {
                            // Munculkan toast notification global kustom (avatar + pesan) jika di luar layar
                            if (event.data && event.data.user && event.data.message) {
                                window.dispatchEvent(new CustomEvent('workspace-action-toast', {
                                    detail: {
                                        user: event.data.user,
                                        avatar: event.data.user_avatar,
                                        message: event.data.message,
                                        action: event.action
                                    }
                                }));
                            } else {
                                // Fallback jika message spesifik tidak dikirim
                                let actionMsg = 'Data diperbarui oleh rekan tim';
                                if (event.action === 'task_moved') actionMsg = 'Tugas dipindahkan';
                                else if (event.action === 'task_added') actionMsg = 'Tugas baru ditambahkan';
                                else if (event.action === 'comment_added') actionMsg = 'Komentar baru ditambahkan';
                                
                                if (typeof Flux !== 'undefined' && Flux.toast) {
                                    Flux.toast(actionMsg, { variant: 'success' });
                                }
                            }
                        }
                    }
                    
                    clearTimeout(reloadDebounceTimer);
                    reloadDebounceTimer = setTimeout(() => {
                        // 1. Reload board cards (kanban)
                        $wire.loadProjects();

                        // 2. Notify task-detail-modal jika sedang terbuka
                        //    Kirim task_id dari payload agar modal bisa filter apakah perlu reload
                        const taskId = event.data?.task_id ?? null;
                        Livewire.dispatch('workspace-task-changed', { taskId: taskId });
                    }, delay);
                });
        });
        @endif
     "
     @status-updated.window="
        processingId = activeId;
        setTimeout(() => { processingId = null; }, 1500);
     "
     @modal-closed.window="activeId = null; processingId = null;"
     style="height: 100vh; overflow: hidden;">
    
    <style>
        /* Menyembunyikan scrollbar tapi tetap bisa digulir */
        .hide-scroll::-webkit-scrollbar {
            display: none;
        }
        .hide-scroll {
            -ms-overflow-style: none;
            scrollbar-width: none;
        }
        
        .custom-scrollbar::-webkit-scrollbar {
            width: 3px;
            height: 3px;
        }
        .custom-scrollbar::-webkit-scrollbar-track {
            background: transparent;
        }
        .custom-scrollbar::-webkit-scrollbar-thumb {
            background-color: #cbd5e1;
            border-radius: 10px;
        }
        .dark .custom-scrollbar::-webkit-scrollbar-thumb {
            background-color: #334155;
        }
        .vertical-text {
            writing-mode: vertical-rl;
            transform: rotate(180deg);
        }
    </style>
     
    {{-- Floating Show Header Button (hanya Mode Floating / < 1024px) --}}
    <div class="in-data-[layout-mode=sidebar]:lg:hidden! absolute top-2 right-2 sm:top-4 sm:right-6 z-[110]" x-show="!showHeader && !isSidebarDesktop" x-transition x-cloak>
        <flux:button variant="subtle" class="rounded-full shadow-lg bg-white/90 dark:bg-zinc-800/90 backdrop-blur border border-zinc-200 dark:border-zinc-700 w-10 h-10 p-0 flex items-center justify-center" @click="showHeader = true" title="Tampilkan Alat">
            <flux:icon.chevron-down class="w-5 h-5 text-zinc-500" />
        </flux:button>
    </div>

    {{-- Floating Controls (Otomatis menyatu ke Header Atas pada Mode Sidebar >= 1024px) --}}
    <div x-ref="kanbanHeaderControls"
         data-docked-toolbar
         x-data="{
            searchFocused: false,
            searchOpen: false,
            searchValue: '',
            blurTimer: null,
            initSearch() {
                if (typeof $wire !== 'undefined') {
                    const initial = $wire.get('{{ $searchModel }}');
                    this.searchValue = initial ? String(initial) : '';
                    if (this.searchValue.length > 0) this.searchOpen = true;
                    $wire.$watch('{{ $searchModel }}', (val) => {
                        this.searchValue = val ? String(val) : '';
                        if (this.searchValue.length > 0) {
                            this.searchOpen = true;
                        } else if (!this.searchFocused) {
                            this.searchOpen = false;
                        }
                        this.$nextTick(() => window.updateHeaderToolbarSpace?.());
                    });
                }
            },
            openSearch() {
                clearTimeout(this.blurTimer);
                this.searchOpen = true;
                this.$nextTick(() => {
                    const input = this.$refs.searchBox?.querySelector('input');
                    if (input) input.focus();
                    window.updateHeaderToolbarSpace?.();
                });
            },
            handleBlur() {
                this.searchFocused = false;
                clearTimeout(this.blurTimer);
                this.blurTimer = setTimeout(() => {
                    if (isSidebarDesktop && !this.searchValue.trim()) {
                        this.searchOpen = false;
                        this.$nextTick(() => window.updateHeaderToolbarSpace?.());
                    }
                }, 140);
            },
            clearSearch() {
                clearTimeout(this.blurTimer);
                this.searchValue = '';
                if (typeof $wire !== 'undefined') {
                    $wire.set('{{ $searchModel }}', '');
                }
                if (isSidebarDesktop) {
                    this.searchOpen = false;
                }
                this.$nextTick(() => window.updateHeaderToolbarSpace?.());
            }
         }"
         x-init="initSearch()"
         class="absolute top-0 left-0 right-0 sm:top-2 sm:left-2 sm:right-2 z-[60] flex items-center justify-between gap-1 sm:gap-4 bg-white/80 dark:bg-zinc-900/80 backdrop-blur-md px-1.5 py-1 sm:px-3 sm:py-2.5 rounded-none sm:rounded-2xl shadow-sm border-b sm:border border-zinc-200/50 dark:border-zinc-800/50 in-data-[layout-mode=sidebar]:lg:fixed in-data-[layout-mode=sidebar]:lg:top-0 in-data-[layout-mode=sidebar]:lg:left-auto in-data-[layout-mode=sidebar]:lg:h-14 in-data-[layout-mode=sidebar]:lg:z-[35] in-data-[layout-mode=sidebar]:lg:w-auto in-data-[layout-mode=sidebar]:lg:gap-1.5 in-data-[layout-mode=sidebar]:lg:bg-transparent in-data-[layout-mode=sidebar]:lg:dark:bg-transparent in-data-[layout-mode=sidebar]:lg:backdrop-blur-none in-data-[layout-mode=sidebar]:lg:px-0 in-data-[layout-mode=sidebar]:lg:py-0 in-data-[layout-mode=sidebar]:lg:rounded-none in-data-[layout-mode=sidebar]:lg:shadow-none in-data-[layout-mode=sidebar]:lg:border-0"
         :style="isSidebarDesktop ? { right: 'var(--header-right-offset, 96px)', maxWidth: 'var(--header-toolbar-max-width, calc(100vw - 380px))' } : {}"
         x-show="showHeader || isSidebarDesktop"
         x-transition>
        
        <div class="flex flex-1 in-data-[layout-mode=sidebar]:lg:flex-none items-center gap-3 lg:gap-4 min-w-0">
            @if($title)
            <div class="hidden lg:flex in-data-[layout-mode=sidebar]:lg:hidden flex-col shrink-0 pl-1">
                <div class="text-sm font-bold text-zinc-800 dark:text-zinc-100 leading-none">{{ $title }}</div>
                @if($subtitle)
                <div class="text-[10px] font-medium text-zinc-500 mt-1 leading-none flex items-center gap-1">
                    <span>{{ $subtitle }}</span>
                    {{ $subtitleSuffix ?? '' }}
                </div>
                @endif
            </div>
            @endif

            {{-- Compact Search Icon Trigger (Hanya Mode Sidebar Desktop saat tidak aktif & kosong) --}}
            <button type="button"
                    x-show="isSidebarDesktop && !searchOpen && !searchValue"
                    x-cloak
                    @click="openSearch()"
                    title="{{ $searchPlaceholder }}"
                    aria-label="{{ $searchPlaceholder }}"
                    class="hidden lg:inline-flex items-center justify-center w-8 h-8 rounded-lg border border-zinc-200/80 dark:border-zinc-700/80 bg-zinc-50/80 dark:bg-zinc-800/80 text-zinc-500 dark:text-zinc-400 hover:bg-zinc-100 dark:hover:bg-zinc-700/80 hover:text-zinc-900 dark:hover:text-white transition-colors shrink-0">
                <flux:icon.magnifying-glass class="w-4 h-4" />
            </button>

            {{-- Expanded Search Input --}}
            <div x-ref="searchBox"
                 x-show="!isSidebarDesktop || searchOpen || searchValue"
                 class="relative flex-1 min-w-0 transition-all duration-300 ease-out in-data-[layout-mode=sidebar]:lg:flex-none in-data-[layout-mode=sidebar]:lg:w-44 in-data-[layout-mode=sidebar]:xl:w-56"
                 :class="isSidebarDesktop ? '' : (searchFocused ? 'max-w-full' : 'max-w-md')">
                <flux:input 
                    x-on:focus="clearTimeout(blurTimer); searchFocused = !isSidebarDesktop && window.innerWidth < 1098; searchOpen = true" 
                    x-on:blur="handleBlur()"
                    x-on:input="searchValue = $event.target.value"
                    x-on:keydown.escape="$event.target.blur()"
                    wire:model.live.debounce.300ms="{{ $searchModel }}" 
                    icon="magnifying-glass" 
                    placeholder="{{ $searchPlaceholder }}"
                    class="[&_input]:h-8 [&_input]:text-xs sm:[&_input]:h-9.5 sm:[&_input]:text-sm in-data-[layout-mode=sidebar]:lg:[&_input]:h-8 in-data-[layout-mode=sidebar]:lg:[&_input]:text-xs in-data-[layout-mode=sidebar]:lg:[&_input]:pr-7" />
                <button type="button"
                        x-show="isSidebarDesktop && (searchOpen || searchValue)"
                        x-cloak
                        @mousedown.prevent
                        @click="clearSearch()"
                        title="Tutup / Bersihkan Pencarian"
                        aria-label="Bersihkan Pencarian"
                        class="absolute right-1.5 top-1/2 -translate-y-1/2 w-5 h-5 rounded-md flex items-center justify-center text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200 hover:bg-zinc-200/70 dark:hover:bg-zinc-700/70 transition-colors">
                    <flux:icon.x-mark class="w-3.5 h-3.5" />
                </button>
            </div>
        </div>

        <div class="flex items-center shrink-0 transition-all duration-500 ease-out origin-right max-sm:[&_.flex.border]:h-8 max-sm:[&_.flex.border]:items-center max-sm:[&_button]:h-8 max-sm:[&_button]:!py-0 max-sm:[&_button]:!px-2 max-sm:[&_button]:!text-[9px] max-sm:[&_button_svg]:!w-3.5 max-sm:[&_button_svg]:!h-3.5 max-sm:[&_a]:!h-8 max-sm:[&_a]:!py-0 max-sm:[&_a]:!px-2 max-sm:[&_a]:!text-[9px] max-sm:[&_a_svg]:!w-3.5 max-sm:[&_a_svg]:!h-3.5 in-data-[layout-mode=sidebar]:lg:[&_.flex.border]:h-8 in-data-[layout-mode=sidebar]:lg:[&_.flex.border]:items-center in-data-[layout-mode=sidebar]:lg:[&_[data-flux-button]]:!h-8 in-data-[layout-mode=sidebar]:lg:[&_[data-flux-button]]:!text-xs gap-1 sm:gap-2 in-data-[layout-mode=sidebar]:lg:gap-1.5"
             :class="searchFocused ? 'max-w-0 opacity-0 scale-95 !gap-0 !mx-0 overflow-hidden' : 'max-w-[800px] opacity-100 scale-100 overflow-visible'">


            @if(isset($actions) || isset($header_actions))
                <div class="w-px h-6 bg-zinc-200 dark:bg-zinc-700 mx-1 sm:mx-2 hidden sm:block in-data-[layout-mode=sidebar]:lg:hidden"></div>
                {{ $actions ?? '' }}
                {{ $header_actions ?? '' }}
            @endif

            <flux:button variant="subtle" class="in-data-[layout-mode=sidebar]:lg:hidden px-1.5 sm:px-3 h-8 sm:h-auto text-zinc-500 hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-900/20 ml-0.5 sm:ml-2" title="Sembunyikan Alat" @click="showHeader = false">
                <flux:icon.eye-slash class="w-4 h-4 sm:w-5 sm:h-5" />
            </flux:button>
        </div>
    </div>

    {{-- Kanban / Table Area --}}
    <div class="flex-1 min-h-0 flex flex-col px-0 lg:px-6 transition-all duration-300"
         :class="isSidebarDesktop ? 'pt-2' : (showHeader ? 'pt-[50px] sm:pt-[70px] lg:pt-[74px]' : 'pt-1 lg:pt-2')">
        
        @if($viewMode === 'kanban')
            <div x-ref="boardContainer"
                 @mousedown="startDragging" 
                 @mouseleave="stopDragging" 
                 @mouseup="stopDragging" 
                 @mousemove="drag"
                 class="flex-1 min-h-0 overflow-x-auto pb-0 snap-x snap-mandatory scroll-smooth custom-scrollbar"
                 :class="isDown ? 'cursor-grabbing select-none' : ''">
                 
                 @if(isset($kanban_layout))
                    {{ $kanban_layout }}
                 @else
                    <div class="flex gap-3 sm:gap-4 lg:gap-6 items-stretch min-w-full w-max h-full px-2 lg:px-0 before:content-[''] before:m-auto after:content-[''] after:m-auto">
                        {{ $slot }}
                    </div>
                 @endif
            </div>
        @elseif($viewMode === 'table')
            <div class="flex-1 min-h-0 overflow-y-auto w-full custom-scrollbar">
                {{ $table_layout ?? '' }}
            </div>
        @endif
    </div>
</div>
