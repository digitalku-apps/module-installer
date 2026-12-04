<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer\Steps;

use Digitalku\Modules\Installer\Installer;
use Digitalku\Modules\Installer\Migrations;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Step 4: migrations in chunks (web: AJAX, CLI: loop) + base data. */
class MigrateStep extends Step
{
    /** Held while a chunk runs; the file store works before the database has tables. */
    public const string LOCK = 'dk-installer.migrate';

    public function key(): string
    {
        return 'migrate';
    }

    public function view(): string
    {
        return 'installer::steps.migrate';
    }

    public function viewData(Context $context): array
    {
        $migrations = app(Migrations::class);

        try {
            return ['total' => count($migrations->all()), 'pending' => count($migrations->pending()), 'error' => null];
        } catch (Throwable $e) {
            Installer::log('Migration status failed: '.$e->getMessage());

            return ['total' => 0, 'pending' => 0, 'error' => __('installer::installer.errors.db_connect', ['error' => $e->getMessage()])];
        }
    }

    public function fromAnswers(array $answers): ?array
    {
        return [];
    }

    /**
     * One chunk; returns progress. Marks the step done after the last chunk.
     * While another request (second tab, reload) runs a chunk, this one only
     * reports progress with "busy", so migrations and base data never run twice.
     *
     * @return array{done: int, total: int, finished: bool, ran: list<string>, busy?: bool}
     */
    public static function chunk(int $size): array
    {
        $store = Cache::store('file')->getStore();
        $lock = $store instanceof LockProvider ? $store->lock(self::LOCK, 600) : null;
        if ($lock !== null && ! $lock->get()) {
            $total = count(app(Migrations::class)->all());

            return ['done' => $total - count(app(Migrations::class)->pending()), 'total' => $total, 'finished' => false, 'ran' => [], 'busy' => true];
        }

        try {
            $result = app(Migrations::class)->runChunk($size);
            if ($result['finished']) {
                app(Migrations::class)->baseData((string) Installer::data('locale', app()->getLocale()));
                Installer::complete('migrate');
            }

            return $result;
        } catch (Throwable $e) {
            Installer::log("Migration failed: {$e->getMessage()}\n{$e->getTraceAsString()}");
            throw new StepFailed(__('installer::installer.errors.migrate', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        } finally {
            $lock?->release();
        }
    }

    public function handle(array $input, Context $context): void
    {
        do {
            $result = self::chunk(50);
        } while (! $result['finished']);

        $context->say(__('installer::installer.migrate.done', ['count' => $result['total']]));
    }
}
