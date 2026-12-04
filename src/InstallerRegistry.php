<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer;

use Digitalku\Modules\Installer\Steps\Step;
use Illuminate\Database\Seeder;

/**
 * Installer steps and demo seeders. Apps and modules add their own:
 *
 *   app(InstallerRegistry::class)->add(new AcademicYearStep, after: 'identity');
 *   app(InstallerRegistry::class)->demo(SiakadDemoSeeder::class);
 */
class InstallerRegistry
{
    /** @var array<string, array{step: Step, after: ?string, before: ?string}> */
    private array $steps = [];

    /** @var list<class-string<Seeder>> */
    private array $seeders = [];

    public function add(Step $step, ?string $after = null, ?string $before = null): self
    {
        $this->steps[$step->key()] = ['step' => $step, 'after' => $after, 'before' => $before];

        return $this;
    }

    public function remove(string $key): self
    {
        unset($this->steps[$key]);

        return $this;
    }

    /** @param  class-string<Seeder>  $seeder */
    public function demo(string $seeder): self
    {
        $this->seeders[] = $seeder;

        return $this;
    }

    /** @return list<class-string<Seeder>> */
    public function seeders(): array
    {
        return array_values(array_unique($this->seeders));
    }

    /** @return array<string, Step> in running order */
    public function steps(): array
    {
        $ordered = [];
        $pending = $this->steps;

        // Steps without a position keep registration order; positioned ones are inserted next to their anchor.
        foreach ($pending as $key => $entry) {
            if ($entry['after'] === null && $entry['before'] === null) {
                $ordered[] = $key;
                unset($pending[$key]);
            }
        }

        for ($guard = 0; $pending !== [] && $guard < 100; $guard++) {
            foreach ($pending as $key => $entry) {
                $anchor = $entry['after'] ?? $entry['before'];
                $index = array_search($anchor, $ordered, true);
                if ($index === false) {
                    continue;
                }
                array_splice($ordered, $entry['after'] !== null ? $index + 1 : $index, 0, [$key]);
                unset($pending[$key]);
            }
        }

        // Unknown anchors: before "finish".
        foreach (array_keys($pending) as $key) {
            $finish = array_search('finish', $ordered, true);
            array_splice($ordered, $finish === false ? count($ordered) : $finish, 0, [$key]);
        }

        $steps = [];
        foreach ($ordered as $key) {
            $steps[$key] = $this->steps[$key]['step'];
        }

        return $steps;
    }

    public function find(string $key): ?Step
    {
        return $this->steps[$key]['step'] ?? null;
    }

    /** First step that is not finished yet. */
    public function current(): ?Step
    {
        foreach ($this->steps() as $key => $step) {
            if (! Installer::isCompleted($key)) {
                return $step;
            }
        }

        return null;
    }
}
