<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer\Steps;

/**
 * Where a step runs. Web keeps short-lived values (TOTP secret, demo passwords)
 * in the session; the CLI keeps them in memory for the run.
 */
final class Context
{
    public const string WEB = 'web';

    public const string CLI = 'cli';

    public const string ANSWERS = 'answers';

    /** @var array<string, mixed> */
    private array $bag = [];

    /** @var list<string> */
    public array $messages = [];

    public function __construct(public readonly string $mode = self::WEB) {}

    public function isWeb(): bool
    {
        return $this->mode === self::WEB;
    }

    public function put(string $key, mixed $value): void
    {
        $this->isWeb() ? session()->put('dk-installer.'.$key, $value) : $this->bag[$key] = $value;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->isWeb() ? session('dk-installer.'.$key, $default) : ($this->bag[$key] ?? $default);
    }

    public function forget(string $key): void
    {
        if ($this->isWeb()) {
            session()->forget('dk-installer.'.$key);
        } else {
            unset($this->bag[$key]);
        }
    }

    public function say(string $message): void
    {
        $this->messages[] = $message;
    }

    /** @return list<string> messages since the last call */
    public function pullMessages(): array
    {
        $messages = $this->messages;
        $this->messages = [];

        return $messages;
    }
}
