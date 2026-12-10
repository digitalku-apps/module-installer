<?php

use Digitalku\Modules\Installer\Installer;
use Digitalku\Modules\Installer\Steps\FinishStep;
use Digitalku\Modules\Installer\Tests\Fixtures\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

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
    file_put_contents($this->dir.'/.env', "APP_NAME=Test\n");
});

function answers(array $override = []): string
{
    $file = test()->dir.'/install.json';
    file_put_contents($file, json_encode(array_replace_recursive([
        'locale' => 'en',
        'accept_license' => true,
        'database' => ['driver' => 'sqlite', 'database' => test()->dir.'/app.sqlite'],
        'admin' => ['name' => 'Admin', 'username' => 'admin', 'email' => 'admin@example.test', 'password' => 'Rahasia123'],
        'identity' => ['name' => 'Universitas X', 'timezone' => 'Asia/Jakarta', 'primary_color' => '#1d4ed8'],
        'demo' => false,
    ], $override)));

    return $file;
}

it('installs from an answers file and prints JSON', function () {
    $this->artisan('dk:install', ['--answers' => answers(), '--no-interaction' => true])->assertSuccessful();

    expect(is_file(Installer::lockPath()))->toBeTrue()
        ->and(User::query()->where('username', 'admin')->first()?->hasRole('super-admin'))->toBeTrue()
        ->and(setting('general.identity.name'))->toBe('Universitas X')
        ->and(settings()->get('language.default.locale'))->toBe('en');

    $this->artisan('dk:install', ['--answers' => answers(), '--no-interaction' => true])->assertFailed();
});

it('reports version, login and admin URLs on success', function () {
    $file = answers(['url' => 'https://kampus.test']);
    Artisan::call('dk:install', ['--answers' => $file, '--no-interaction' => true]);
    $report = json_decode(Artisan::output(), true);

    expect($report['status'])->toBe('ok')
        ->and($report['version'])->toBeString()->not->toBe('')
        ->and($report['login_url'])->toStartWith('https://kampus.test/')->toEndWith('/login')
        ->and($report['admin_url'])->toBe('https://kampus.test/'.config('dk.admin.prefix', 'admin'));
});

/** Runs dk:install --answers=- with $stdin as standard input; returns [exit code, output]. */
function installFromStdin(string $stdin): array
{
    $input = new ArrayInput(['--answers' => '-', '--no-interaction' => true]);
    $input->setInteractive(false);
    $stream = fopen('php://memory', 'r+');
    fwrite($stream, $stdin);
    rewind($stream);
    $input->setStream($stream);
    $output = new BufferedOutput;
    $code = Artisan::all()['dk:install']->run($input, $output);

    return [$code, $output->fetch()];
}

it('reads the answers from stdin with --answers=-', function () {
    $json = file_get_contents(answers());
    unlink(test()->dir.'/install.json'); // nothing on disk

    [$code, $output] = installFromStdin($json);

    expect($code)->toBe(0)
        ->and(json_decode($output, true)['status'])->toBe('ok')
        ->and(Installer::installed())->toBeTrue()
        ->and(User::query()->where('username', 'admin')->exists())->toBeTrue();
});

it('fails as JSON when stdin is not valid JSON', function () {
    [$code, $output] = installFromStdin('not json');

    expect($code)->toBe(1)
        ->and(json_decode($output, true))->toMatchArray(['status' => 'failed'])
        ->and($output)->toContain('stdin')
        ->and(Installer::installed())->toBeFalse();
});

it('reports the failing step as JSON', function () {
    $this->artisan('dk:install', ['--answers' => answers(['accept_license' => false]), '--no-interaction' => true])
        ->expectsOutputToContain('"step": "language"')
        ->assertFailed();

    expect(Installer::installed())->toBeFalse();
});

it('fails on a missing required section', function () {
    $file = answers();
    $data = json_decode(file_get_contents($file), true);
    unset($data['admin']);
    file_put_contents($file, json_encode($data));

    $this->artisan('dk:install', ['--answers' => $file, '--no-interaction' => true])
        ->expectsOutputToContain('"step": "admin"')
        ->assertFailed();
    expect(Installer::isCompleted('migrate'))->toBeTrue(); // resumable: earlier steps stay done
    $this->artisan('dk:install:status')->expectsOutputToContain('done')->assertSuccessful();
});

it('reinstalls only after typing the institution name', function () {
    $this->artisan('dk:install', ['--answers' => answers(), '--no-interaction' => true])->assertSuccessful();

    $this->artisan('dk:install', ['--answers' => answers(), '--force' => true, '--confirm-name' => 'Wrong', '--no-interaction' => true])->assertFailed();
    expect(is_file(Installer::lockPath()))->toBeTrue();

    $this->artisan('dk:install', ['--answers' => answers(['identity' => ['name' => 'Kampus Baru']]), '--force' => true, '--confirm-name' => 'Universitas X', '--no-interaction' => true])->assertSuccessful();
    expect(setting('general.identity.name'))->toBe('Kampus Baru');
});

it('resumes interactively where the answers file stopped', function () {
    $file = answers(['url' => 'https://kampus.test']);
    $data = json_decode(file_get_contents($file), true);
    unset($data['identity']);
    file_put_contents($file, json_encode($data));
    $this->artisan('dk:install', ['--answers' => $file, '--no-interaction' => true])->assertFailed();
    expect(file_get_contents($this->dir.'/.env'))->toContain('APP_URL=https://kampus.test');

    $this->artisan('dk:install')
        ->expectsQuestion('Institution name', 'Kampus Interaktif')
        ->expectsQuestion('Address', 'Jl. Uji 1')
        ->expectsQuestion('Primary colour', '#123456')
        ->expectsSearch('Time zone', 'Asia/Jakarta', 'Jakarta', ['Asia/Jakarta' => 'Asia/Jakarta'])
        ->expectsConfirmation('Install demo data', 'no')
        ->expectsOutputToContain('schedule:run')
        ->assertSuccessful();

    expect(Installer::installed())->toBeTrue()
        ->and(setting('general.identity.name'))->toBe('Kampus Interaktif');
});

it('links public storage when the install finishes, and leaves an existing folder alone', function () {
    $public = sys_get_temp_dir().'/dk-public-'.uniqid();
    mkdir($public);
    app()->usePublicPath($public);
    config(['filesystems.links' => [$public.'/storage' => storage_path('app/public')]]);

    FinishStep::linkStorage();
    expect(is_link($public.'/storage'))->toBeTrue();

    unlink($public.'/storage');
    mkdir($public.'/storage');
    FinishStep::linkStorage();
    expect(is_link($public.'/storage'))->toBeFalse()->and(is_dir($public.'/storage'))->toBeTrue();
    rmdir($public.'/storage');
    rmdir($public);
});
