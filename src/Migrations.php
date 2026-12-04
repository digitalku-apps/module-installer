<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer;

use Digitalku\Core\Access\PermissionRegistry;
use Digitalku\Core\Modules\ModuleManager;
use Illuminate\Database\Migrations\Migrator;

/**
 * Runs pending migrations of the app, core and modules in small chunks
 * (one web request each) so shared-hosting time limits are not hit.
 */
class Migrations
{
    public function __construct(private readonly Migrator $migrator) {}

    /** @return array<string, string> migration name => file, in run order */
    public function all(): array
    {
        $paths = array_values(array_unique([database_path('migrations'), ...$this->migrator->paths()]));

        return $this->migrator->getMigrationFiles($paths);
    }

    /** @return array<string, string> */
    public function pending(): array
    {
        $this->prepare();
        $ran = $this->migrator->getRepository()->getRan();

        return array_diff_key($this->all(), array_flip($ran));
    }

    /** @return array{done: int, total: int, finished: bool, ran: list<string>} */
    public function runChunk(int $size): array
    {
        $pending = $this->pending();
        $chunk = array_slice($pending, 0, max(1, $size), true);

        if ($chunk !== []) {
            $this->migrator->requireFiles(array_values($chunk));
            $this->migrator->runPending(array_values($chunk), ['pretend' => false, 'step' => false]);
        }

        $total = count($this->all());
        $left = count($pending) - count($chunk);

        return ['done' => $total - $left, 'total' => $total, 'finished' => $left === 0, 'ran' => array_keys($chunk)];
    }

    /** Roles, permissions, module states and the chosen language (spec 07 §3 step 4). */
    public function baseData(string $locale): void
    {
        app(PermissionRegistry::class)->sync();
        app(ModuleManager::class)->sync();

        $active = (array) settings()->get('language.default.active', [$locale]);
        settings()->set('language.default.locale', $locale);
        settings()->set('language.default.active', array_values(array_unique([$locale, ...array_map('strval', $active)])));
    }

    private function prepare(): void
    {
        if (! $this->migrator->repositoryExists()) {
            $this->migrator->getRepository()->createRepository();
        }
    }
}
