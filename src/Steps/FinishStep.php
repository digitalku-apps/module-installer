<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer\Steps;

use Digitalku\Modules\Installer\Installer;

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

    public static function cronLine(): string
    {
        return '* * * * * cd '.base_path().' && php artisan schedule:run >> /dev/null 2>&1';
    }

    public function handle(array $input, Context $context): void
    {
        settings()->set('system.installed_at', now()->toIso8601String());
        Installer::lock();
    }
}
