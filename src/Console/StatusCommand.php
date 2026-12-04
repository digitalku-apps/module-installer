<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer\Console;

use Digitalku\Modules\Installer\Installer;
use Digitalku\Modules\Installer\InstallerRegistry;
use Illuminate\Console\Command;

class StatusCommand extends Command
{
    protected $signature = 'dk:install:status';

    protected $description = 'Show installation progress';

    public function handle(InstallerRegistry $registry): int
    {
        if (Installer::installed()) {
            $this->components->info(__('installer::installer.cli.already_installed'));

            return self::SUCCESS;
        }

        foreach ($registry->steps() as $key => $step) {
            $answers = Installer::answers($key);
            $status = match (true) {
                ! Installer::isCompleted($key) => '<fg=gray>-</>',
                (bool) ($answers['skipped'] ?? false) => '<fg=yellow>skipped</>',
                default => '<fg=green>done</>',
            };
            $this->components->twoColumnDetail($step->label(), $status);
        }

        return self::SUCCESS;
    }
}
