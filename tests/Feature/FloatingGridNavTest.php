<?php

use App\Models\User;
use Database\Seeders\NavigationItemSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\WorkflowSettingSeeder;
use Illuminate\Support\Facades\Cookie;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([
        RolePermissionSeeder::class,
        WorkflowSettingSeeder::class,
        NavigationItemSeeder::class,
    ]);
});

test('authenticated user can toggle layout mode between floating and floating_grid', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson(route('settings.layout-mode'), ['mode' => 'floating_grid'])
        ->assertOk()
        ->assertJson(['mode' => 'floating_grid'])
        ->assertCookie('layout_mode', 'floating_grid');

    $this->actingAs($user)
        ->postJson(route('settings.layout-mode'), ['mode' => 'floating'])
        ->assertOk()
        ->assertJson(['mode' => 'floating'])
        ->assertCookie('layout_mode', 'floating');

    $this->actingAs($user)
        ->postJson(route('settings.layout-mode'), ['mode' => 'invalid_mode'])
        ->assertUnprocessable();
});

test('floating_grid layout renders stateful android grid navigation and floating mode renders quick toggle', function () {
    $user = User::factory()->create();
    $user->assignRole('Super Admin');

    $this->actingAs($user)
        ->withCookie('layout_mode', 'floating_grid')
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Menu Navigasi Grid')
        ->assertSee('goBackOrExit()')
        ->assertSee('bestActivePath')
        ->assertSee('Dokumentasi Sistem')
        ->assertSee('Pilih Tema: Terang, Gelap, atau Sistem')
        ->assertSee('lg:h-[520px] xl:h-[560px]')
        ->assertSee('group-data-[active=true]/tile:!bg-accent')
        ->assertDontSee('switchToSpeedDial')
        ->assertDontSee('Ganti ke mode Floating Speed Dial')
        ->assertSee('floating_grid_nav_state_'.$user->id)
        ->assertSee('fixed inset-0 z-[10000]')
        ->assertSee('lg:w-[640px] xl:w-[700px]')
        ->assertSee('Inventory')
        ->assertSee('Akun & Sistem', false);

    $this->actingAs($user)
        ->withCookie('layout_mode', 'floating')
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Menu Navigasi Utama')
        ->assertSee('Ganti ke Menu Grid Android');
});

test('appearance settings page exposes floating_grid option and persists layout mode cookie', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::settings.appearance')
        ->assertSee('Android Grid')
        ->set('layoutMode', 'floating_grid')
        ->assertSet('layoutMode', 'floating_grid');

    $queued = collect(Cookie::getQueuedCookies())->firstWhere(fn ($cookie) => $cookie->getName() === 'layout_mode');
    expect($queued)->not->toBeNull();
    expect($queued->getValue())->toBe('floating_grid');
});
