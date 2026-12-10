<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer\Steps;

use Digitalku\Modules\Installer\Installer;
use Throwable;

/** Step 11: summary, cron line, login link. Locks the installer. */
class FinishStep extends Step
{
    public function key(): string
    {
        return 'finish';
    }

    public function view(): string
    {
        return 'installer::steps.finish';
    }

    public function fromAnswers(array $answers): ?array
    {
        return [];
    }

    /**
     * Uploaded images on the local "public" disk are served through public/storage.
     * Hosts that forbid symlinks keep working; the health page then shows how to fix it.
     */
    public static function linkStorage(): void
    {
        if (is_dir(public_path('storage')) || config('filesystems.disks.public.driver') !== 'local') {
            return;
        }

        try {
            // Same as `php artisan storage:link`, without going through Artisan: a nested call would replace
            // Artisan::output() (the JSON report of dk:install) with its own message.
            app('files')->link(storage_path('app/public'), public_path('storage'));
        } catch (Throwable $e) {
            Installer::log('storage:link failed: '.$e->getMessage());
        }
    }

    public static function cronLine(): string
    {
        return '* * * * * cd '.base_path().' && php artisan schedule:run >> /dev/null 2>&1';
    }

    public function handle(array $input, Context $context): void
    {
        self::linkStorage();
        settings()->set('system.installed_at', now()->toIso8601String());
        Installer::lock();
    }
}
