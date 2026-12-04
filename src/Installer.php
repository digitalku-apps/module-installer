<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer;

use Illuminate\Support\Facades\File;

/**
 * Installation state (spec 07 §5–6).
 *
 *   storage/installed.lock          → installed; every /install route answers 404
 *   storage/dk-install/state.json   → finished steps + non-secret answers
 *   storage/dk-install/app.key      → APP_KEY fallback when .env is not writable yet
 *   storage/logs/install.log        → technical details of failures
 */
class Installer
{
    public static function installed(): bool
    {
        return (bool) config('dk-installer.assume_installed') || is_file(self::lockPath());
    }

    public static function lockPath(): string
    {
        return storage_path('installed.lock');
    }

    public static function directory(): string
    {
        return storage_path('dk-install');
    }

    public static function statePath(): string
    {
        return self::directory().'/state.json';
    }

    /** @return array{completed: list<string>, answers: array<string, array<string, mixed>>, data: array<string, mixed>} */
    public static function state(): array
    {
        $empty = ['completed' => [], 'answers' => [], 'data' => []];
        if (! is_file(self::statePath())) {
            return $empty;
        }

        $state = json_decode((string) file_get_contents(self::statePath()), true);

        return is_array($state) ? array_replace($empty, array_intersect_key($state, $empty)) : $empty;
    }

    /** @param  array{completed: list<string>, answers: array<string, array<string, mixed>>, data: array<string, mixed>}  $state */
    public static function saveState(array $state): void
    {
        File::ensureDirectoryExists(self::directory());
        file_put_contents(self::statePath(), (string) json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    public static function isCompleted(string $step): bool
    {
        return in_array($step, self::state()['completed'], true);
    }

    /** @param  array<string, mixed>  $answers  non-secret values only */
    public static function complete(string $step, array $answers = []): void
    {
        $state = self::state();
        $state['completed'] = array_values(array_unique([...$state['completed'], $step]));
        $state['answers'][$step] = $answers;
        self::saveState($state);
    }

    public static function data(string $key, mixed $default = null): mixed
    {
        return self::state()['data'][$key] ?? $default;
    }

    public static function remember(string $key, mixed $value): void
    {
        $state = self::state();
        $state['data'][$key] = $value;
        self::saveState($state);
    }

    /** @return array<string, mixed> */
    public static function answers(string $step): array
    {
        return self::state()['answers'][$step] ?? [];
    }

    public static function resetState(): void
    {
        File::delete(self::statePath());
    }

    public static function lock(): void
    {
        file_put_contents(self::lockPath(), now()->toIso8601String().PHP_EOL);
        self::resetState();
    }

    public static function log(string $message): void
    {
        File::ensureDirectoryExists(storage_path('logs'));
        file_put_contents(storage_path('logs/install.log'), '['.now()->toDateTimeString().'] '.$message.PHP_EOL, FILE_APPEND | LOCK_EX);
    }

    /** APP_KEY before .env exists or is writable: kept in storage so sessions survive between requests. */
    public static function ensureAppKey(): void
    {
        if ((string) config('app.key') !== '') {
            return;
        }

        $file = self::directory().'/app.key';
        $key = is_file($file) ? trim((string) file_get_contents($file)) : '';
        if ($key === '') {
            $key = 'base64:'.base64_encode(random_bytes(32));
            File::ensureDirectoryExists(self::directory());
            file_put_contents($file, $key);
        }

        config(['app.key' => $key]);
        EnvWriter::tryWrite(['APP_KEY' => $key]);
    }
}
