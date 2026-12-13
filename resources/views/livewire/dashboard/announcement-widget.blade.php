<?php

use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;
use Modules\CMS\Models\CmsPost;

new class extends Component
{
    public bool $showUnreadModal = false;

    public function mount(): void
    {
        $unreadPosts = $this->getUnreadPosts();
        if ($unreadPosts->isNotEmpty()) {
            $latestId = $unreadPosts->first()->id;
            $sessionKey = 'announcement_popup_dismissed_' . Auth::id() . '_' . $latestId;
            if (! session()->get($sessionKey, false)) {
                $this->showUnreadModal = true;
            }
        }
    }

    protected function getUnreadPosts()
    {
        $user = Auth::user();
        if (! $user) {
            return collect();
        }

        $roleIds = $user->roles->pluck('id');

        return CmsPost::with(['category', 'author', 'readers'])
            ->where('status', 'published')
            ->where(function ($query) use ($user, $roleIds) {
                $query->where(function ($publicQ) {
                    $publicQ->whereDoesntHave('roles')
                        ->whereDoesntHave('users');
                })
                    ->orWhereHas('users', fn ($q) => $q->where('users.id', $user->id))
                    ->orWhereHas('roles', fn ($q) => $q->whereIn('roles.id', $roleIds));
            })
            ->whereDoesntHave('readers', fn ($q) => $q->where('users.id', $user->id))
            ->orderBy('is_pinned', 'desc')
            ->latest()
            ->take(5)
            ->get();
    }

    public function with(): array
    {
        return [
            'unreadPosts' => $this->getUnreadPosts(),
        ];
    }

    public function dismissPopup(): void
    {
        $unreadPosts = $this->getUnreadPosts();
        if ($unreadPosts->isNotEmpty()) {
            $latestId = $unreadPosts->first()->id;
            session()->put('announcement_popup_dismissed_' . Auth::id() . '_' . $latestId, true);
        }
        $this->showUnreadModal = false;
    }

    public function markAsRead($postId): void
    {
        $post = CmsPost::find($postId);
        if ($post) {
            $user = Auth::user();
            if ($user && ! $post->readers()->where('users.id', $user->id)->exists()) {
                $post->readers()->attach($user->id, ['read_at' => now()]);
            }

            $this->showUnreadModal = false;
            $this->dispatch('open-announcement-modal', id: $postId);
        }
    }

    public function markAllAsRead(): void
    {
        $user = Auth::user();
        if (! $user) {
            return;
        }

        foreach ($this->getUnreadPosts() as $post) {
            if (! $post->readers()->where('users.id', $user->id)->exists()) {
                $post->readers()->attach($user->id, ['read_at' => now()]);
            }
        }

        $this->showUnreadModal = false;
        \Flux::toast('Semua pengumuman ditandai sudah dibaca.', variant: 'success');
    }
};
?>
<div>
    @if($unreadPosts->isNotEmpty())
        @php $latestUnread = $unreadPosts->first(); @endphp

        {{-- Alert Bar Ringkas Pengumuman Belum Dibaca --}}
        <div class="rounded-xl border border-indigo-200 dark:border-indigo-800/60 bg-indigo-50/90 dark:bg-indigo-950/40 px-3.5 py-2.5 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
            <div class="flex items-start sm:items-center gap-2.5 min-w-0 cursor-pointer flex-1" wire:click="markAsRead({{ $latestUnread->id }})">
                <div class="w-8 h-8 rounded-lg bg-indigo-600 text-white flex items-center justify-center shrink-0">
                    <flux:icon.megaphone variant="solid" class="w-4 h-4" />
                </div>
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <flux:badge color="red" size="sm" class="animate-pulse">{{ $unreadPosts->count() }} Belum Dibaca</flux:badge>
                        <span class="text-[11px] text-indigo-700/80 dark:text-indigo-300/80 font-medium">{{ $latestUnread->created_at->diffForHumans() }}</span>
                    </div>
                    <div class="text-xs sm:text-sm font-bold text-zinc-900 dark:text-white truncate mt-0.5">
                        {{ $latestUnread->title }}
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-2 shrink-0 justify-end">
                @if($unreadPosts->count() > 1)
                    <flux:button size="xs" variant="outline" wire:click="$set('showUnreadModal', true)">
                        Lihat ({{ $unreadPosts->count() }})
                    </flux:button>
                @else
                    <flux:button size="xs" variant="primary" wire:click="markAsRead({{ $latestUnread->id }})">
                        Baca
                    </flux:button>
                @endif
                <flux:button size="xs" variant="ghost" wire:click="markAllAsRead" title="Tandai semua sudah dibaca">
                    Tandai Dibaca
                </flux:button>
            </div>
        </div>

        {{-- Pop-up Pengumuman Belum Dibaca --}}
        <flux:modal wire:model="showUnreadModal" class="w-full sm:w-[95%] md:w-[36rem] md:max-w-xl !p-0">
            <div class="p-4 sm:p-5 space-y-4">
                <div class="flex items-start justify-between gap-3 border-b border-zinc-200 dark:border-zinc-700 pb-3 pr-6">
                    <div class="flex items-center gap-2.5">
                        <div class="w-9 h-9 rounded-xl bg-indigo-100 dark:bg-indigo-900/50 text-indigo-600 dark:text-indigo-300 flex items-center justify-center shrink-0">
                            <flux:icon.megaphone variant="solid" class="w-5 h-5" />
                        </div>
                        <div>
                            <flux:heading size="lg" class="!mb-0 text-base sm:text-lg">Informasi Belum Dibaca</flux:heading>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400">Ada {{ $unreadPosts->count() }} pengumuman terbaru untuk Anda.</p>
                        </div>
                    </div>
                </div>

                <div class="space-y-2.5 max-h-[55vh] overflow-y-auto pr-1">
                    @foreach($unreadPosts as $post)
                        <button type="button" wire:click="markAsRead({{ $post->id }})" class="w-full text-left p-3 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50/70 dark:bg-zinc-800/50 hover:border-indigo-400 dark:hover:border-indigo-500 transition-colors flex gap-3 items-start group">
                            @if($post->cover_image)
                                <img src="{{ Storage::url($post->cover_image) }}" class="w-14 h-14 rounded-lg object-cover shrink-0 border border-zinc-200 dark:border-zinc-700" alt="Cover" />
                            @else
                                <div class="w-12 h-12 rounded-lg bg-indigo-50 dark:bg-indigo-900/30 text-indigo-500 flex items-center justify-center shrink-0 border border-indigo-100 dark:border-indigo-800/60">
                                    <flux:icon.newspaper class="w-5 h-5" />
                                </div>
                            @endif

                            <div class="flex-1 min-w-0">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="text-sm font-bold text-zinc-900 dark:text-zinc-100 group-hover:text-indigo-600 dark:group-hover:text-indigo-400 line-clamp-1">{{ $post->title }}</span>
                                    <flux:badge color="red" size="sm">NEW</flux:badge>
                                </div>
                                <p class="text-xs text-zinc-500 dark:text-zinc-400 line-clamp-2 mt-0.5">
                                    {{ strip_tags($post->content) }}
                                </p>
                                <div class="text-[11px] text-zinc-400 mt-1.5 flex items-center gap-2">
                                    <span>{{ $post->author?->name ?? 'Sistem' }}</span>
                                    <span>&bull;</span>
                                    <span>{{ $post->created_at->diffForHumans() }}</span>
                                </div>
                            </div>
                        </button>
                    @endforeach
                </div>

                <div class="flex flex-col-reverse sm:flex-row sm:items-center justify-between gap-2 pt-3 border-t border-zinc-200 dark:border-zinc-700">
                    <flux:button href="{{ route('cms.posts.index') }}" wire:navigate variant="ghost" size="sm" icon-trailing="arrow-right">
                        Arsip Pengumuman
                    </flux:button>
                    <div class="flex items-center gap-2 justify-end">
                        <flux:button size="sm" variant="subtle" wire:click="dismissPopup">Nanti Saja</flux:button>
                        <flux:button size="sm" variant="primary" wire:click="markAllAsRead">Tandai Semua Dibaca</flux:button>
                    </div>
                </div>
            </div>
        </flux:modal>
    @endif
</div>
