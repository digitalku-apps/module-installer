<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer\Console;

use Digitalku\Modules\Installer\Demo\Demo;
use Illuminate\Console\Command;

class RemoveDemoCommand extends Command
{
    protected $signature = 'dk:demo:remove {--force : Skip the confirmation}';

    protected $description = 'Delete all demo data created by the installer';

    public function handle(Demo $demo): int
    {
        if (! $demo->active()) {
            $this->components->info(__('installer::installer.demo.none'));

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm(__('installer::installer.demo.confirm', ['count' => $demo->count()]))) {
            return self::FAILURE;
        }

        $this->components->info(__('installer::installer.demo.removed', ['count' => $demo->remove()]));

        return self::SUCCESS;
    }
}
