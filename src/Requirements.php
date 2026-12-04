<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer;

/**
 * System requirements (spec 07 §4). Used by the installer and, after
 * installation, by Tools → Health.
 */
class Requirements
{
    public const string PHP = '8.4.0';

    /** @var list<string> */
    public const array EXTENSIONS = ['bcmath', 'ctype', 'curl', 'dom', 'fileinfo', 'filter', 'gd', 'intl', 'mbstring', 'openssl', 'pdo', 'tokenizer', 'xml', 'zip'];

    /** @var list<string> */
    public const array RECOMMENDED = ['opcache', 'imagick', 'exif'];

    /** @var array<string, string> driver => extension */
    public const array DRIVERS = ['mysql' => 'pdo_mysql', 'mariadb' => 'pdo_mysql', 'pgsql' => 'pdo_pgsql', 'sqlite' => 'pdo_sqlite'];

    /**
     * @return list<array{group: string, key: string, label: string, value: string, status: 'ok'|'warning'|'failed'}>
     */
    public static function check(): array
    {
        $t = fn (string $k, array $r = []) => __('installer::installer.requirements.'.$k, $r);
        $rows = [];
        $add = function (string $group, string $key, string $label, string $value, string $status) use (&$rows) {
            $rows[] = compact('group', 'key', 'label', 'value', 'status');
        };

        $add('php', 'php', 'PHP ≥ '.self::PHP, PHP_VERSION, version_compare(PHP_VERSION, self::PHP, '>=') ? 'ok' : 'failed');

        foreach (self::EXTENSIONS as $ext) {
            $add('extensions', 'ext_'.$ext, $ext, extension_loaded($ext) ? $t('loaded') : $t('missing'), extension_loaded($ext) ? 'ok' : 'failed');
        }
        $drivers = self::availableDrivers();
        $add('extensions', 'db_driver', $t('db_driver'), $drivers === [] ? $t('missing') : implode(', ', array_unique(array_map(fn ($d) => self::DRIVERS[$d], $drivers))), $drivers === [] ? 'failed' : 'ok');
        foreach (self::RECOMMENDED as $ext) {
            $add('recommended', 'ext_'.$ext, $ext, extension_loaded($ext) ? $t('loaded') : $t('missing'), extension_loaded($ext) ? 'ok' : 'warning');
        }

        foreach (['storage' => storage_path(), 'bootstrap/cache' => base_path('bootstrap/cache')] as $label => $path) {
            $add('folders', 'writable_'.$label, $label, is_writable($path) ? $t('writable') : $t('not_writable'), is_writable($path) ? 'ok' : 'failed');
        }
        $env = app()->environmentFilePath();
        $envOk = is_file($env) ? is_writable($env) : is_writable(dirname($env));
        $add('folders', 'writable_env', '.env', $envOk ? $t('writable') : $t('not_writable'), $envOk ? 'ok' : 'failed');
        $dbDir = database_path();
        $add('folders', 'writable_database', $t('database_dir'), is_writable($dbDir) ? $t('writable') : $t('not_writable'), is_writable($dbDir) ? 'ok' : 'warning');

        $limits = [
            'memory_limit' => [self::bytes((string) ini_get('memory_limit')), 256 * 1024 * 1024],
            'max_execution_time' => [(int) ini_get('max_execution_time') ?: PHP_INT_MAX, 60],
            'upload_max_filesize' => [self::bytes((string) ini_get('upload_max_filesize')), 16 * 1024 * 1024],
        ];
        foreach ($limits as $name => [$value, $min]) {
            $add('limits', $name, $name, (string) ini_get($name), $value >= $min ? 'ok' : 'warning');
        }

        foreach (['proc_open', 'exec'] as $fn) {
            $ok = function_exists($fn) && ! in_array($fn, array_map('trim', explode(',', (string) ini_get('disable_functions'))), true);
            $add('other', 'fn_'.$fn, $fn, $ok ? $t('available') : $t('disabled'), $ok ? 'ok' : 'warning');
        }

        return $rows;
    }

    /** @param  list<array{status: string}>  $rows */
    public static function passes(array $rows): bool
    {
        return ! in_array('failed', array_column($rows, 'status'), true);
    }

    /** @return list<string> database drivers whose PDO extension is loaded */
    public static function availableDrivers(): array
    {
        return array_keys(array_filter(self::DRIVERS, fn (string $ext) => extension_loaded($ext)));
    }

    /** Request goes through /public/ → document root is the app root (spec 07 §2). */
    public static function servedFromAppRoot(?string $uri): bool
    {
        return $uri !== null && preg_match('#/public(/|$)#', (string) parse_url($uri, PHP_URL_PATH)) === 1;
    }

    public static function bytes(string $value): int
    {
        $value = trim($value);
        if ($value === '-1') {
            return PHP_INT_MAX;
        }
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
