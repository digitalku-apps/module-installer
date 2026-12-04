<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer\Steps;

/**
 * One installer step (spec 07 §3). The web installer, the interactive CLI and
 * the answers file all call the same fields(), rules() and handle().
 */
abstract class Step
{
    abstract public function key(): string;

    /**
     * Do the work. Throw StepFailed with a readable message on failure.
     *
     * @param  array<string, mixed>  $input  validated input
     */
    abstract public function handle(array $input, Context $context): void;

    public function label(): string
    {
        return __('installer::installer.steps.'.$this->key());
    }

    public function description(): ?string
    {
        $key = 'installer::installer.intro.'.$this->key();

        return trans()->has($key) ? __($key) : null;
    }

    /** @return list<StepField> */
    public function fields(Context $context): array
    {
        return [];
    }

    /** @return array<string, mixed> Laravel validation rules keyed by field name */
    public function rules(Context $context): array
    {
        return [];
    }

    /** Can be skipped (web "Skip" button; absent from the answers file). */
    public function optional(): bool
    {
        return false;
    }

    /** Needs a person in front of the screen; skipped with --answers. */
    public function interactive(): bool
    {
        return false;
    }

    /** Blade view for the web installer. */
    public function view(): string
    {
        return 'installer::steps.form';
    }

    /** @return array<string, mixed> extra data for the view */
    public function viewData(Context $context): array
    {
        return [];
    }

    /**
     * Input for this step taken from install.json (spec 07 §8).
     *
     * @param  array<string, mixed>  $answers
     * @return array<string, mixed>|null null = not present
     */
    public function fromAnswers(array $answers): ?array
    {
        $value = $answers[$this->key()] ?? null;

        return is_array($value) ? $value : null;
    }

    /**
     * Values worth remembering in state.json (secrets removed).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function rememberable(array $input, Context $context): array
    {
        $secret = array_map(fn (StepField $f) => $f->name, array_filter($this->fields($context), fn (StepField $f) => $f->secret || $f->type === 'file'));

        return array_diff_key($input, array_flip([...$secret, 'password_confirmation']));
    }
}
