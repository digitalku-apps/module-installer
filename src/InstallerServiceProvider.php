<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer;

use Digitalku\Core\Modules\ModuleServiceProvider;
use Digitalku\Core\Settings\Card;
use Digitalku\Core\Settings\SettingsRegistry;
use Digitalku\Core\Support\MiddlewareGroups;
use Digitalku\Core\UI\Banner;
use Digitalku\Core\UI\BannerRegistry;
use Digitalku\Modules\Installer\Demo\Demo;
use Digitalku\Modules\Installer\Demo\RemoveDemoData;
use Digitalku\Modules\Installer\Http\Controllers\InstallerController;
use Digitalku\Modules\Installer\Http\Middleware\InstallerGate;
use Digitalku\Modules\Installer\Http\Middleware\RedirectToInstaller;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class InstallerServiceProvider extends ModuleServiceProvider
{
    public function name(): string
    {
        return 'installer';
    }

    public function register(): void
    {
        parent::register();

        $this->app->singleton(Demo::class);
        $this->app->singleton(InstallerRegistry::class, fn () => (new InstallerRegistry)
            ->add(new Steps\LanguageStep)
            ->add(new Steps\RequirementsStep)
            ->add(new Steps\DatabaseStep)
            ->add(new Steps\MigrateStep)
            ->add(new Steps\MailStep)
            ->add(new Steps\AdminStep)
            ->add(new Steps\TwoFactorStep)
            ->add(new Steps\IdentityStep)
            ->add(new Steps\ThemeStep)
            ->add(new Steps\DemoStep)
            ->add(new Steps\FinishStep));

        if (! Installer::installed()) {
            Installer::ensureAppKey();
            // No database yet: keep sessions, cache and jobs off it while installing.
            config([
                'session.driver' => 'file',
                'cache.default' => 'file',
                'queue.default' => 'sync',
            ]);
        }
    }

    public function boot(): void
    {
        parent::boot();

        MiddlewareGroups::prepend($this->app, 'web', RedirectToInstaller::class);

        if (! $this->app->routesAreCached()) {
            Route::middleware([EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, ShareErrorsFromSession::class, ValidateCsrfToken::class, SubstituteBindings::class, InstallerGate::class])
                ->prefix('install')->name('dk.installer.')->group(function () {
                    Route::get('/', [InstallerController::class, 'index'])->name('index');
                    Route::get('token', [InstallerController::class, 'token'])->name('token');
                    Route::post('token', [InstallerController::class, 'checkToken'])->middleware('throttle:10,1')->name('token.check');
                    Route::post('migrate/run', [InstallerController::class, 'migrate'])->name('migrate');
                    Route::post('restart', [InstallerController::class, 'restart'])->name('restart');
                    Route::get('{step}', [InstallerController::class, 'show'])->where('step', '[a-z0-9_-]+')->name('step');
                    Route::post('{step}', [InstallerController::class, 'store'])->where('step', '[a-z0-9_-]+')->name('step.store');
                });
        }

        if ($this->app->runningInConsole()) {
            $this->commands([
                Console\InstallCommand::class,
                Console\StatusCommand::class,
                Console\RemoveDemoCommand::class,
            ]);
        }

        $this->app->resolving(BannerRegistry::class, function (BannerRegistry $banners) {
            $banners->add('demo', fn () => app(Demo::class)->active() && auth()->user()?->can('core.settings.system')
                ? new Banner(__('installer::installer.demo.banner'), 'info', __('installer::installer.demo.manage'), route('dk.admin.settings', ['category' => 'system']), BannerRegistry::dismissUrl('demo'))
                : null, priority: 50);
        });
    }

    public function settings(SettingsRegistry $settings): void
    {
        $settings->category('system', 'dk::settings.system.label')->card('demo', 'installer::installer.demo.card', function (Card $c) {
            $c->description('installer::installer.demo.card_help');
            $c->action('remove', 'installer::installer.demo.remove', RemoveDemoData::class);
            $c->keywords(['demo', 'contoh', 'sample']);
        });
    }
}
