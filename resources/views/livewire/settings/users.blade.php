<?php

use function Livewire\Volt\{state, on, with, mount, usesPagination};
use App\Models\User;
use Spatie\Permission\Models\Role;

usesPagination(theme: 'tailwind');

state([
    'search' => '',
    'perPage' => 10,
    
    // New User form state
    'newUserName' => '',
    'newUserUsername' => '',
    'newUserEmail' => '',
    'newUserPhone' => '',
    'newUserPassword' => '',
    'newUserPasswordConfirmation' => '',
    'newUserRoles' => [],
    'newUserWarehouses' => [],
    
    // Edit User form state
    'editUserId' => null,
    'editUserName' => '',
    'editUserUsername' => '',
    'editUserEmail' => '',
    'editUserPhone' => '',
    'editUserPassword' => '',
    'editUserPasswordConfirmation' => '',
]);

mount(function () {
    $singleWh = app(\App\Services\BusinessModeService::class)->getSingleWarehouseId();
    if ($singleWh) {
        $this->newUserWarehouses = [$singleWh];
    }
});

$getAvailableRoles = function () {
    return Role::where('name', '!=', 'Super Admin')->orderBy('name')->pluck('name')->toArray();
};

$getAvailableWarehouses = function () {
    return \Modules\Inventory\Models\Warehouse::orderBy('name')->get();
};

$getUsers = function () {
    return User::query()
        ->with('roles')
        ->when($this->search, function ($query) {
            $query->where('name', 'like', '%' . $this->search . '%')
                  ->orWhere('email', 'like', '%' . $this->search . '%')
                  ->orWhere('phone', 'like', '%' . $this->search . '%');
        })
        ->paginate($this->perPage);
};

$loadMore = function () {
    $this->perPage += 10;
};

$createUser = function () {
    abort_if(auth()->user()->cannot('users.create'), 403);

    $this->validate([
        'newUserName' => 'required|string|max:255',
        'newUserUsername' => 'required|string|alpha_dash|max:255|unique:users,username',
        'newUserEmail' => 'required|string|email|max:255|unique:users,email',
        'newUserPhone' => 'nullable|string|max:50',
        'newUserPassword' => 'required|string|min:8|same:newUserPasswordConfirmation',
    ]);

    $createdUser = User::create([
        'name' => $this->newUserName,
        'username' => \Illuminate\Support\Str::lower($this->newUserUsername),
        'email' => $this->newUserEmail,
        'phone' => $this->newUserPhone,
        'password' => \Illuminate\Support\Facades\Hash::make($this->newUserPassword),
    ]);

    if (! empty($this->newUserRoles)) {
        $createdUser->syncRoles($this->newUserRoles);
    }

    if (! empty($this->newUserWarehouses)) {
        $createdUser->warehouses()->sync($this->newUserWarehouses);
    } elseif ($singleWh = app(\App\Services\BusinessModeService::class)->getSingleWarehouseId()) {
        $createdUser->warehouses()->sync([$singleWh]);
    }
    
    $this->reset('newUserName', 'newUserUsername', 'newUserEmail', 'newUserPhone', 'newUserPassword', 'newUserPasswordConfirmation', 'newUserRoles');
    $singleWh = app(\App\Services\BusinessModeService::class)->getSingleWarehouseId();
    $this->newUserWarehouses = $singleWh ? [$singleWh] : [];
    
    \Flux::toast('Pengguna berhasil didaftarkan beserta hak aksesnya!', variant: 'success');
    \Flux::modal('create-user-modal')->close();
};

$editUser = function ($id) {
    abort_if(auth()->user()->cannot('users.update'), 403);
    $user = User::findOrFail($id);
    $this->editUserId = $user->id;
    $this->editUserName = $user->name;
    $this->editUserUsername = $user->username;
    $this->editUserEmail = $user->email;
    $this->editUserPhone = $user->phone ?? '';
    $this->editUserPassword = '';
    $this->editUserPasswordConfirmation = '';
    $this->resetValidation();
    \Flux::modal('edit-user-modal')->show();
};

$updateUser = function () {
    abort_if(auth()->user()->cannot('users.update'), 403);
    $user = User::findOrFail($this->editUserId);

    $rules = [
        'editUserName' => 'required|string|max:255',
        'editUserUsername' => 'required|string|alpha_dash|max:255|unique:users,username,' . $user->id,
        'editUserEmail' => 'required|string|email|max:255|unique:users,email,' . $user->id,
        'editUserPhone' => 'nullable|string|max:50',
    ];

    if (!empty($this->editUserPassword)) {
        $rules['editUserPassword'] = 'required|string|min:8|same:editUserPasswordConfirmation';
    }

    $this->validate($rules);

    $user->name = $this->editUserName;
    $user->username = \Illuminate\Support\Str::lower($this->editUserUsername);
    $user->email = $this->editUserEmail;
    $user->phone = $this->editUserPhone;
    
    if (!empty($this->editUserPassword)) {
        $user->password = \Illuminate\Support\Facades\Hash::make($this->editUserPassword);
    }

    $user->save();

    \Flux::toast('Data pengguna berhasil diperbarui!', variant: 'success');
    \Flux::modal('edit-user-modal')->close();
};

// Listener for when roles are updated
on(['role-updated' => function () {
    // Refresh list if needed
}]);

?>

<x-pages::settings.layout :heading="__('Users & Roles')" :subheading="__('Manage system users and assign roles.')">
    
    <div class="mb-6 flex justify-between items-center">
        <div class="w-full sm:w-64">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Cari user..." />
        </div>
        <div>
            <div class="flex gap-2">
                @can('users.create')
                <flux:button x-on:click="$flux.modal('create-user-modal').show()" variant="ghost" icon="user-plus">
                    <span class="hidden sm:inline">Tambah User</span>
                </flux:button>
                @endcan
                @role('Super Admin')
                <flux:button x-on:click="$flux.modal('roles-list-modal').show()" variant="primary" icon="shield-check">
                    <span class="hidden sm:inline">Kelola Jabatan</span>
                </flux:button>
                @endrole
            </div>
        </div>
    </div>

    <div class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-700 overflow-hidden mb-6 shadow-sm px-4 pb-2">
        <x-table.wrapper>
        <flux:table class="table-mobile-cards">
            <flux:table.columns>
                <flux:table.column>Nama & Email / Username</flux:table.column>
                <flux:table.column>Role Aktif</flux:table.column>
                <flux:table.column>Aksi</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($this->getUsers() as $user)
                    <flux:table.row :key="$user->id">
                        <flux:table.cell>
                            <div class="flex items-center gap-3">
                                <flux:avatar size="sm" :initials="$user->initials()" :src="$user->avatarUrl()" />
                                <div class="flex items-center gap-2">
                                    <div class="flex flex-col">
                                        <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $user->name }}</span>
                                        <span class="text-xs text-zinc-500">{{ $user->email }} @if($user->username)&bull; {{ $user->username }}@endif @if($user->phone)&bull; 📱 {{ $user->phone }}@endif</span>
                                    </div>
                                    @can('users.update')
                                        <flux:button size="sm" x-on:click="$wire.editUser({{ $user->id }})" variant="subtle" icon="pencil-square" class="text-zinc-400 hover:text-zinc-700 px-2 h-7" />
                                    @endcan
                                </div>
                            </div>
                        </flux:table.cell>

                        <flux:table.cell>
                            <div class="flex flex-wrap gap-1">
                                @forelse($user->roles as $role)
                                    <flux:badge size="sm" color="{{ $role->name === 'Super Admin' ? 'red' : 'blue' }}">
                                        {{ $role->name }}
                                    </flux:badge>
                                @empty
                                    <span class="text-xs text-zinc-400 italic">No Role</span>
                                @endforelse
                            </div>
                        </flux:table.cell>

                        <flux:table.cell>
                            @if($user->id !== auth()->id())
                                @can('users.update')
                                <flux:button size="sm" x-on:click="$dispatch('open-assign-role', { userId: {{ $user->id }} })" variant="ghost" class="text-blue-600 hover:text-blue-700">Ubah Role</flux:button>
                                @endcan
                            @else
                                <span class="text-xs text-zinc-400 italic">Akun Anda</span>
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="3">
                            <div class="flex flex-col items-center justify-center py-8 text-zinc-500">
                                <flux:icon.users class="w-12 h-12 mb-3 text-zinc-300" />
                                <p>Tidak ada pengguna ditemukan.</p>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
        </x-table.wrapper>
    </div>

    @if($this->getUsers()->hasMorePages())
        <div class="flex justify-center mt-4">
            <flux:button wire:click="loadMore" variant="subtle" class="w-full sm:w-auto">Muat Lebih Banyak</flux:button>
        </div>
    @endif

    {{-- Modal Tambah User --}}
    <flux:modal name="create-user-modal" class="md:w-[500px]">
        <form wire:submit="createUser" class="space-y-4">
            <div>
                <flux:heading size="lg">Tambah Karyawan / Pengguna Baru</flux:heading>
                <flux:subheading>
                    Daftarkan akun karyawan baru dan langsung pilih bagian/perannya.
                </flux:subheading>
            </div>

            <flux:input wire:model="newUserName" label="Nama Lengkap" required />
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <flux:input wire:model="newUserUsername" label="Username" placeholder="tanpa_spasi" required x-on:input="$el.value = $el.value.toLowerCase()" />
                <flux:input wire:model="newUserPhone" label="Nomor WhatsApp / HP" placeholder="081234567890" />
            </div>
            <flux:input wire:model="newUserEmail" type="email" label="Alamat Email" required />
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <flux:input wire:model="newUserPassword" type="password" label="Kata Sandi" required viewable />
                <flux:input wire:model="newUserPasswordConfirmation" type="password" label="Konfirmasi Kata Sandi" required viewable />
            </div>

            <div class="pt-2 border-t border-zinc-200 dark:border-zinc-700 space-y-3">
                <flux:checkbox.group wire:model="newUserRoles" label="Peran / Bagian (boleh pilih lebih dari 1)">
                    <div class="grid grid-cols-2 gap-2 max-h-40 overflow-y-auto p-1">
                        @foreach($this->getAvailableRoles() as $role)
                            <flux:checkbox :value="$role" :label="$role" />
                        @endforeach
                    </div>
                </flux:checkbox.group>

                @if($this->getAvailableWarehouses()->count() > 1)
                    <flux:checkbox.group wire:model="newUserWarehouses" label="Akses Gudang">
                        <div class="grid grid-cols-2 gap-2">
                            @foreach($this->getAvailableWarehouses() as $wh)
                                <flux:checkbox :value="$wh->id" :label="$wh->name" />
                            @endforeach
                        </div>
                    </flux:checkbox.group>
                @endif
            </div>

            <div class="flex mt-6 gap-2">
                <flux:spacer />
                <flux:modal.close>
                    <flux:button variant="ghost"> Batal </flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Daftarkan</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Modal Edit User --}}
    <flux:modal name="edit-user-modal" class="md:w-96">
        <form wire:submit="updateUser" class="space-y-6">
            <div>
                <flux:heading size="lg">Edit Pengguna</flux:heading>
                <flux:subheading>
                    Ubah informasi dasar pengguna.
                </flux:subheading>
            </div>

            <flux:input wire:model="editUserName" label="Nama Lengkap" required />
            <flux:input wire:model="editUserUsername" label="Username" placeholder="tanpa_spasi" required x-on:input="$el.value = $el.value.toLowerCase()" />
            <flux:input wire:model="editUserEmail" type="email" label="Alamat Email" required />
            <flux:input wire:model="editUserPhone" label="Nomor WhatsApp / HP" placeholder="Contoh: 081234567890" description="Untuk WhatsApp AI Bot & Notifikasi Laporan Eksekutif." />
            
            <div class="pt-2 border-t border-zinc-200 dark:border-zinc-700">
                <flux:label class="mb-2">Ubah Kata Sandi <span class="text-zinc-400 text-xs font-normal">(Kosongkan jika tidak ingin diubah)</span></flux:label>
                <div class="space-y-4 mt-2">
                    <flux:input wire:model="editUserPassword" type="password" placeholder="Kata sandi baru" viewable />
                    <flux:input wire:model="editUserPasswordConfirmation" type="password" placeholder="Konfirmasi kata sandi baru" viewable />
                </div>
            </div>

            <div class="flex mt-6 gap-2">
                <flux:spacer />
                <flux:modal.close>
                    <flux:button variant="ghost"> Batal </flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Simpan Perubahan</flux:button>
            </div>
        </form>
    </flux:modal>

    <livewire:settings.assign-role-modal />

    {{-- Modal List Jabatan --}}
    <flux:modal name="roles-list-modal" class="w-full" style="max-width: min(95vw, 900px);" scroll="body">
        <livewire:settings.roles />
    </flux:modal>

</x-pages::settings.layout>
