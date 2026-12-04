<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer\Steps;

use Digitalku\Modules\Installer\EnvWriter;
use Digitalku\Modules\Installer\Installer;
use Digitalku\Modules\Installer\Requirements;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use RuntimeException;
use Throwable;

/** Step 3: connection details → test → .env (+ APP_KEY, APP_URL). */
class DatabaseStep extends Step
{
    public const array PORTS = ['mysql' => 3306, 'mariadb' => 3306, 'pgsql' => 5432];

    public function key(): string
    {
        return 'database';
    }

    public function fields(Context $context): array
    {
        $t = fn (string $k) => __('installer::installer.fields.'.$k);
        $labels = ['mysql' => 'MySQL', 'mariadb' => 'MariaDB', 'pgsql' => 'PostgreSQL', 'sqlite' => 'SQLite'];
        $drivers = array_intersect_key($labels, array_flip(Requirements::availableDrivers()));
        $server = ['mysql', 'mariadb', 'pgsql'];

        return [
            StepField::make('driver', 'select', $t('driver'))->options($drivers)->default(array_key_first($drivers)),
            StepField::make('host', 'text', $t('host'))->default('127.0.0.1')->visibleWhen('driver', $server),
            StepField::make('port', 'number', $t('port'))->default(3306)->visibleWhen('driver', $server),
            StepField::make('database', 'text', $t('database'))->help($t('database_help'))->default(''),
            StepField::make('username', 'text', $t('username'))->visibleWhen('driver', $server),
            StepField::make('password', 'password', $t('password'))->secret()->visibleWhen('driver', $server),
            StepField::make('prefix', 'text', $t('prefix'))->help($t('prefix_help'))->default(''),
        ];
    }

    public function rules(Context $context): array
    {
        $server = 'required_unless:driver,sqlite';

        return [
            'driver' => ['required', Rule::in(Requirements::availableDrivers())],
            'host' => [$server, 'nullable', 'string', 'max:255'],
            'port' => [$server, 'nullable', 'integer', 'between:1,65535'],
            'database' => ['required_unless:driver,sqlite', 'nullable', 'string', 'max:255'],
            'username' => [$server, 'nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
            'prefix' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9_]*$/'],
            'url' => ['nullable', 'url'], // answers file only; the web installer uses the request URL
        ];
    }

    public function fromAnswers(array $answers): ?array
    {
        $database = $answers['database'] ?? null;

        return is_array($database) ? $database + ['url' => $answers['url'] ?? null] : null;
    }

    public function handle(array $input, Context $context): void
    {
        $driver = (string) $input['driver'];
        $config = $this->connectionConfig($driver, $input);

        config(['database.connections.dk_install_test' => $config]);
        try {
            DB::connection('dk_install_test')->getPdo();
        } catch (Throwable $e) {
            Installer::log('Database connection failed: '.$e->getMessage());
            throw new StepFailed(__('installer::installer.errors.db_connect', ['error' => $this->shortError($e)]));
        } finally {
            DB::purge('dk_install_test');
        }

        $env = [
            'DB_CONNECTION' => $driver,
            'DB_HOST' => $driver === 'sqlite' ? null : (string) $config['host'],
            'DB_PORT' => $driver === 'sqlite' ? null : (int) $config['port'],
            'DB_DATABASE' => (string) $config['database'],
            'DB_USERNAME' => $driver === 'sqlite' ? null : (string) $config['username'],
            'DB_PASSWORD' => $driver === 'sqlite' ? null : (string) $config['password'],
            'DB_PREFIX' => (string) $config['prefix'],
            'APP_KEY' => (string) config('app.key'),
        ];
        $url = $context->isWeb() ? request()->getSchemeAndHttpHost().rtrim(request()->getBasePath(), '/') : ($input['url'] ?? null);
        if (filled($url)) {
            $env['APP_URL'] = rtrim((string) $url, '/');
            config(['app.url' => $env['APP_URL']]);
            if (! $context->isWeb()) {
                url()->forceRootUrl($env['APP_URL']);
            }
        }

        try {
            EnvWriter::write($env);
        } catch (RuntimeException $e) {
            throw new StepFailed($e->getMessage());
        }

        // Same request (CLI): use it right away.
        config(['database.default' => $driver, "database.connections.{$driver}" => array_replace((array) config("database.connections.{$driver}"), $config)]);
        DB::purge($driver);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function connectionConfig(string $driver, array $input): array
    {
        $base = (array) config("database.connections.{$driver}", []);

        if ($driver === 'sqlite') {
            $path = trim((string) ($input['database'] ?? '')) ?: database_path('database.sqlite');
            if (! str_starts_with($path, '/') && ! preg_match('/^[A-Za-z]:\\\\/', $path)) {
                $path = base_path($path);
            }
            if (! is_file($path) && ! @touch($path)) {
                throw new StepFailed(__('installer::installer.errors.sqlite_create', ['path' => $path]));
            }

            return array_replace($base, ['driver' => 'sqlite', 'database' => $path, 'prefix' => (string) ($input['prefix'] ?? ''), 'foreign_key_constraints' => true]);
        }

        return array_replace($base, [
            'driver' => $driver,
            'host' => (string) $input['host'],
            'port' => (int) ($input['port'] ?: self::PORTS[$driver]),
            'database' => (string) $input['database'],
            'username' => (string) $input['username'],
            'password' => (string) ($input['password'] ?? ''),
            'prefix' => (string) ($input['prefix'] ?? ''),
        ]);
    }

    private function shortError(Throwable $e): string
    {
        return mb_substr(preg_replace('/\s*\(Connection: .*$/s', '', $e->getMessage()) ?? $e->getMessage(), 0, 300);
    }
}
