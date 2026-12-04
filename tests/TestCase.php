<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer\Tests;

use BladeUI\Icons\BladeIconsServiceProvider;
use Digitalku\Core\CoreServiceProvider;
use Livewire\LivewireServiceProvider;
use MallardDuck\LucideIcons\BladeLucideIconsServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Spatie\Permission\PermissionServiceProvider;

abstract class TestCase extends Orchestra
{
    /** Installed unless a test says otherwise (most tests check the installer itself). */
    protected bool $installed = false;

    protected function setUp(): void
    {
        $this->cleanFiles();
        parent::setUp();
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        $this->cleanFiles();
        parent::tearDown();
    }

    protected function getPackageProviders($app): array
    {
        return [
            PermissionServiceProvider::class,
            LivewireServiceProvider::class,
            BladeIconsServiceProvider::class,
            BladeLucideIconsServiceProvider::class,
            CoreServiceProvider::class,
        ];
    }

    protected function resolveApplicationConfiguration($app): void
    {
        parent::resolveApplicationConfiguration($app);

        $app['config']->set('dk.modules.paths', [dirname(__DIR__)]);
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('auth.providers.users.model', Fixtures\User::class);
        $app['config']->set('dk-installer.assume_installed', $this->installed);
        // The app's own migrations (users table) live here in tests.
        $app->afterResolving('migrator', fn ($migrator) => $migrator->path(__DIR__.'/Fixtures/database/migrations'));
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Fixtures/database/migrations');
    }

    protected function cleanFiles(): void
    {
        $base = \Orchestra\Testbench\default_skeleton_path();
        foreach (['/bootstrap/cache/dk-modules.php', '/storage/installed.lock', '/storage/dk-install/state.json', '/storage/logs/install.log'] as $file) {
            if (is_file($base.$file)) {
                unlink($base.$file);
            }
        }
    }
}
