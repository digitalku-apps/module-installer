<?php

use Digitalku\Core\Access\PermissionRegistry;
use Digitalku\Modules\Installer\Demo\Demo;
use Digitalku\Modules\Installer\Demo\RemoveDemoData;
use Digitalku\Modules\Installer\Events\DemoAccountCreated;
use Digitalku\Modules\Installer\InstallerRegistry;
use Digitalku\Modules\Installer\Tests\Fixtures\User;
use Illuminate\Database\Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(fn () => config(['dk-installer.assume_installed' => true]));

class SampleDemoSeeder extends Seeder
{
    public function run(): void
    {
        User::create(['name' => 'Sample', 'username' => 'sample', 'password' => 'x']);
    }
}

it('records demo data and removes exactly that', function () {
    app(PermissionRegistry::class)->sync();
    $mine = User::create(['name' => 'Mine', 'username' => 'mine', 'password' => 'x']);
    app(InstallerRegistry::class)->demo(SampleDemoSeeder::class);

    Event::fake([DemoAccountCreated::class]);
    $accounts = app(Demo::class)->install();
    Event::assertDispatched(DemoAccountCreated::class, fn (DemoAccountCreated $e) => $e->role === 'admin' && $e->user->getAttribute('username') === 'demo-admin');

    expect(collect($accounts)->pluck('username')->all())->toContain('demo-admin', 'demo-user')
        ->and(app(Demo::class)->active())->toBeTrue()
        ->and(User::query()->where('username', 'sample')->exists())->toBeTrue();

    expect((new RemoveDemoData)([]))->toContain('3');
    expect(User::query()->pluck('username')->all())->toBe(['mine'])
        ->and(app(Demo::class)->active())->toBeFalse();
    expect(fn () => (new RemoveDemoData)([]))->toThrow(RuntimeException::class);
    expect($mine->fresh())->not->toBeNull();
});

it('removes demo data from the command line and shows the banner', function () {
    app(PermissionRegistry::class)->sync();
    app(Demo::class)->install();

    $admin = User::create(['name' => 'A', 'username' => 'boss', 'password' => 'Secret123']);
    $admin->assignRole('super-admin');
    $admin->enableTwoFactor('totp', ['x'], 'JBSWY3DPEHPK3PXP');
    $this->actingAs($admin)->get(route('dk.admin.dashboard'))->assertSee(__('installer::installer.demo.banner'))->assertSee(route('dk.banners.hide', 'demo'), false);
    $this->post(route('dk.banners.hide', 'demo')); // closable for the session
    $this->get(route('dk.admin.dashboard'))->assertDontSee(__('installer::installer.demo.banner'));
    session()->forget('dk.banners.hidden');

    $this->artisan('dk:demo:remove', ['--force' => true])->assertSuccessful();
    expect(app(Demo::class)->active())->toBeFalse();
    $this->get(route('dk.admin.dashboard'))->assertDontSee(__('installer::installer.demo.banner'));
});
