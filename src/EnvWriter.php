<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer;

use RuntimeException;

/** Writes keys into .env (created from .env.example when missing). */
class EnvWriter
{
    /** @param  array<string, string|int|bool|null>  $values */
    public static function write(array $values): void
    {
        $path = app()->environmentFilePath();

        if (! is_file($path)) {
            $example = base_path('.env.example');
            if (! @copy(is_file($example) ? $example : '/dev/null', $path) && ! @touch($path)) {
                throw new RuntimeException(__('installer::installer.errors.env_not_writable', ['path' => $path]));
            }
        }
        if (! is_writable($path)) {
            throw new RuntimeException(__('installer::installer.errors.env_not_writable', ['path' => $path]));
        }

        $content = (string) file_get_contents($path);
        foreach ($values as $key => $value) {
            $line = $key.'='.self::format($value);
            $pattern = '/^#?\s*'.preg_quote($key, '/').'=.*$/m';
            $content = preg_match($pattern, $content)
                ? (string) preg_replace($pattern, str_replace(['\\', '$'], ['\\\\', '\\$'], $line), $content, 1)
                : rtrim($content).PHP_EOL.$line.PHP_EOL;
        }

        file_put_contents($path, $content, LOCK_EX);
    }

    /** @param  array<string, string|int|bool|null>  $values */
    public static function tryWrite(array $values): bool
    {
        try {
            self::write($values);

            return true;
        } catch (RuntimeException) {
            return false;
        }
    }

    public static function format(string|int|bool|null $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        $value = (string) $value;

        return preg_match('/[\s#"\'$\\\\=]/', $value) || $value === ''
            ? '"'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $value).'"'
            : $value;
    }
}
