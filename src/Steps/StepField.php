<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer\Steps;

/** One input of a step, rendered as a web form field or asked as a CLI prompt. */
final class StepField
{
    /** @var array<string, string> */
    public array $options = [];

    public mixed $default = null;

    public bool $secret = false;

    public bool $webOnly = false;

    public ?string $help = null;

    /** @var array{0: string, 1: list<string>}|null */
    public ?array $visibleWhen = null;

    public function __construct(
        public readonly string $name,
        public readonly string $type,
        public string $label,
    ) {}

    public static function make(string $name, string $type, string $label): self
    {
        return new self($name, $type, $label);
    }

    /** @param  array<string, string>  $options */
    public function options(array $options): self
    {
        $this->options = $options;

        return $this;
    }

    public function default(mixed $value): self
    {
        $this->default = $value;

        return $this;
    }

    /** Never written to state.json. */
    public function secret(): self
    {
        $this->secret = true;

        return $this;
    }

    /** Not asked on the command line (e.g. file uploads, confirmations). */
    public function webOnly(): self
    {
        $this->webOnly = true;

        return $this;
    }

    public function help(?string $help): self
    {
        $this->help = $help;

        return $this;
    }

    /** @param  string|list<string>  $values */
    public function visibleWhen(string $field, string|array $values): self
    {
        $this->visibleWhen = [$field, (array) $values];

        return $this;
    }

    /** @param  array<string, mixed>  $input */
    public function isVisible(array $input): bool
    {
        return $this->visibleWhen === null || in_array((string) ($input[$this->visibleWhen[0]] ?? ''), $this->visibleWhen[1], true);
    }
}
