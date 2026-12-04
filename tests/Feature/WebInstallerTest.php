<?php

use Digitalku\Modules\Installer\Installer;
use Digitalku\Modules\Installer\Steps\MigrateStep;
use Digitalku\Modules\Installer\Tests\Fixtures\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/dk-install-'.uniqid();
    File::ensureDirectoryExists($this->dir);
    app()->useEnvironmentPath($this->dir);
    $dir = $this->dir;
    $this->beforeApplicationDestroyed(function () use ($dir) {
        config(['database.default' => 'testing']); // the installer switched to the temp SQLite file
        DB::purge('sqlite');
        File::deleteDirectory($dir);
    });
    file_put_contents($this->dir.'/.env', "APP_NAME=Test\nDB_CONNECTION=sqlite\n");
});

function step(string $key): string
{
    return route('dk.installer.step', $key);
}

it('sends every page to the installer until installed', function () {
    $this->get('/admin/login')->assertRedirect(url('install'));
    $this->get('/install')->assertRedirect(step('language'));
    $this->get(step('admin'))->assertRedirect(step('language'));
});

it('needs the license accepted and can switch language', function () {
    $this->get(step('language'))->assertOk()->assertSee('data-dk-license-notice', false);

    $this->post(route('dk.installer.step.store', 'language'), ['locale' => 'en', 'preview' => '1'])->assertRedirect();
    $this->get(step('language'))->assertSee('Language');

    $this->post(route('dk.installer.step.store', 'language'), ['locale' => 'en', 'accept_license' => '0'])->assertSessionHasErrors('accept_license');
    expect(Installer::isCompleted('language'))->toBeFalse();
});

it('installs through the web installer', function () {
    $db = $this->dir.'/app.sqlite';

    $this->post(route('dk.installer.step.store', 'language'), ['locale' => 'id', 'accept_license' => '1'])->assertRedirect(step('requirements'));
    $this->get(step('requirements'))->assertOk()->assertSee('data-requirement="php"', false);
    $this->post(route('dk.installer.step.store', 'requirements'))->assertRedirect(step('database'));

    $this->post(route('dk.installer.step.store', 'database'), ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 1, 'database' => 'x', 'username' => 'x'])
        ->assertSessionHas('dk-installer.error');
    $this->post(route('dk.installer.step.store', 'database'), ['driver' => 'sqlite', 'database' => $db, 'prefix' => ''])->assertRedirect(step('migrate'));
    expect(file_get_contents($this->dir.'/.env'))->toContain('DB_DATABASE='.$db)->toContain('APP_KEY=');

    $this->get(step('migrate'))->assertOk()->assertSee('data-migrate', false);
    // A second tab or a reload while a chunk runs only waits; it never runs the same migrations twice.
    $lock = Cache::store('file')->lock(MigrateStep::LOCK, 60);
    $lock->get();
    expect($this->postJson(route('dk.installer.migrate'))->assertOk()->json())->toMatchArray(['busy' => true, 'finished' => false, 'ran' => []]);
    $lock->release();
    do {
        $progress = $this->postJson(route('dk.installer.migrate'))->assertOk()->json();
    } while (! $progress['finished']);
    expect(Installer::isCompleted('migrate'))->toBeTrue()
        ->and(settings()->get('language.default.locale'))->toBe('id');

    $this->post(route('dk.installer.step.store', 'mail'), ['skip' => '1'])->assertRedirect(step('admin'));

    $this->post(route('dk.installer.step.store', 'admin'), ['name' => 'Admin', 'username' => 'admin', 'email' => 'a@example.test', 'password' => 'Rahasia123', 'password_confirmation' => 'beda'])
        ->assertSessionHasErrors('password');
    $this->post(route('dk.installer.step.store', 'admin'), ['name' => 'Admin', 'username' => 'admin', 'email' => 'a@example.test', 'password' => 'Rahasia123', 'password_confirmation' => 'Rahasia123'])
        ->assertRedirect(step('two_factor'));
    $admin = User::query()->where('username', 'admin')->firstOrFail();
    expect($admin->hasRole('super-admin'))->toBeTrue()
        ->and(json_encode(Installer::state()))->not->toContain('Rahasia123');

    $this->get(step('two_factor'))->assertOk()->assertSee('data-qr', false)->assertSee('name="skip"', false); // optional
    $secret = session('dk-installer.totp_secret');
    $this->post(route('dk.installer.step.store', 'two_factor'), ['method' => 'totp', 'code' => '000000'])->assertSessionHas('dk-installer.error');
    $code = app(Google2FA::class)->getCurrentOtp($secret);
    $this->post(route('dk.installer.step.store', 'two_factor'), ['method' => 'totp', 'code' => $code])->assertRedirect(step('two_factor'));
    $this->get(step('two_factor'))->assertSee('data-recovery-codes', false);
    expect($admin->fresh()->hasTwoFactorEnabled())->toBeTrue();

    $this->post(route('dk.installer.step.store', 'identity'), ['name' => 'Universitas Uji', 'primary_color' => '#AA0000', 'timezone' => 'Asia/Makassar'])->assertRedirect(step('theme'));
    expect(setting('general.identity.name'))->toBe('Universitas Uji')->and(setting('branding.colors.primary'))->toBe('#aa0000');

    $this->post(route('dk.installer.step.store', 'theme'))->assertRedirect(step('demo'));
    $this->post(route('dk.installer.step.store', 'demo'), ['demo' => '1'])->assertRedirect(step('finish'));
    expect(User::query()->where('username', 'demo-admin')->exists())->toBeTrue();

    $this->get(step('finish'))->assertOk()->assertSee('schedule:run')->assertSee('demo-admin')->assertSee('data-demo-accounts', false);
    expect(is_file(Installer::lockPath()))->toBeTrue()->and(setting('system.installed_at'))->not->toBeNull();

    $this->get('/install')->assertNotFound();
    $this->get(step('language'))->assertNotFound();
});

it('asks for the install token when one is configured', function () {
    config(['dk-installer.token' => 's3cret']);

    $this->get(step('language'))->assertRedirect(route('dk.installer.token'));
    $this->post(route('dk.installer.token.check'), ['token' => 'nope'])->assertSessionHasErrors('token');
    $this->post(route('dk.installer.token.check'), ['token' => 's3cret'])->assertRedirect(route('dk.installer.index'));
    $this->get(step('language'))->assertOk();
});

it('starts over', function () {
    Installer::complete('language');
    Installer::complete('requirements');

    $this->post(route('dk.installer.restart'))->assertRedirect(step('language'));
    expect(Installer::state()['completed'])->toBe([]);
});
