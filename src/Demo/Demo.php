<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer\Demo;

use Closure;
use Digitalku\Core\Access\PermissionRegistry;
use Digitalku\Core\Audit\AuditEntry;
use Digitalku\Core\Auth\Users;
use Digitalku\Modules\Installer\Events\DemoAccountCreated;
use Digitalku\Modules\Installer\InstallerRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Demo data (spec 07 §7). Every model created while recording is written to
 * dk_demo_records, so "remove demo data" can delete exactly those rows.
 */
class Demo
{
    public const string TABLE = 'dk_demo_records';

    public const string CACHE_KEY = 'dk.demo.count';

    /** Bookkeeping rows created alongside demo data; never treated as demo records. */
    public const array IGNORED = [AuditEntry::class];

    private bool $recording = false;

    /**
     * Run the registered demo seeders and create one demo account per role.
     *
     * @return list<array{role: string, username: string, password: string}>
     */
    public function install(): array
    {
        return $this->recording(function () {
            foreach (app(InstallerRegistry::class)->seeders() as $class) {
                /** @var Seeder $seeder */
                $seeder = app($class);
                $seeder->setContainer(app())->__invoke();
            }

            return $this->createAccounts();
        });
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function recording(Closure $callback): mixed
    {
        $this->recording = true;
        Event::listen('eloquent.created: *', $listener = function (string $event, array $payload) {
            if ($this->recording && ($payload[0] ?? null) instanceof Model && ! in_array($payload[0]::class, self::IGNORED, true)) {
                $this->record($payload[0]);
            }
        });

        try {
            return $callback();
        } finally {
            $this->recording = false;
            Cache::forget(self::CACHE_KEY);
        }
    }

    public function record(Model $model): void
    {
        DB::table(self::TABLE)->insert([
            'model_type' => $model::class,
            'model_id' => (string) $model->getKey(),
            'created_at' => now(),
        ]);
    }

    public function count(): int
    {
        try {
            return (int) Cache::remember(self::CACHE_KEY, 300, fn () => Schema::hasTable(self::TABLE) ? DB::table(self::TABLE)->count() : 0);
        } catch (Throwable) {
            return 0;
        }
    }

    public function active(): bool
    {
        return $this->count() > 0;
    }

    /** Delete every recorded demo row (soft-deletable models permanently), newest first. Returns the number of rows deleted. */
    public function remove(): int
    {
        $deleted = 0;
        $records = DB::table(self::TABLE)->orderByDesc('id')->get(['model_type', 'model_id']);

        foreach ($records->groupBy('model_type') as $type => $rows) {
            $class = (string) $type;
            if (! is_subclass_of($class, Model::class)) {
                continue;
            }
            foreach ($rows->pluck('model_id')->chunk(500) as $ids) {
                // Newest first within a type too, so children go before the parents they point to (self-referencing tables).
                $query = $class::query()->withoutGlobalScopes()->whereKey($ids->all());
                foreach ($query->orderByDesc($query->getModel()->getKeyName())->get() as $model) {
                    // Demo rows are removed for good, not moved to the trash.
                    $softDeletes = in_array(SoftDeletes::class, class_uses_recursive($model), true);
                    $softDeletes ? $model->forceDelete() : $model->delete();
                    $deleted++;
                }
            }
        }

        DB::table(self::TABLE)->delete();
        Cache::forget(self::CACHE_KEY);

        return $deleted;
    }

    /** @return list<array{role: string, username: string, password: string}> */
    private function createAccounts(): array
    {
        $registry = app(PermissionRegistry::class);
        $registry->sync();
        $model = Users::model();
        $accounts = [];

        foreach (array_keys($registry->roles()) as $role) {
            if ($role === PermissionRegistry::SUPER_ADMIN) {
                continue;
            }
            $username = 'demo-'.Str::slug($role);
            if ($model::query()->where('username', $username)->exists()) {
                continue;
            }
            $password = Str::password(14, symbols: false);
            $user = new $model;
            $user->forceFill([
                'name' => 'Demo '.$registry->roleLabel($role),
                'username' => $username,
                'email' => null,
                'password' => $password,
                'is_active' => true,
            ])->save();
            if (method_exists($user, 'assignRole')) {
                $user->assignRole($role);
            }
            event(new DemoAccountCreated($user, $role));
            $accounts[] = ['role' => $registry->roleLabel($role), 'username' => $username, 'password' => $password];
        }

        return $accounts;
    }
}
