<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer;

use Digitalku\Modules\Installer\Steps\Context;
use Digitalku\Modules\Installer\Steps\Step;
use Digitalku\Modules\Installer\Steps\StepFailed;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Validates and runs one step; shared by the web installer and the CLI. */
final class Runner
{
    public function __construct(private readonly Context $context) {}

    /**
     * @param  array<string, mixed>  $input
     * @return list<string> messages from the step
     *
     * @throws ValidationException|StepFailed
     */
    public function submit(Step $step, array $input): array
    {
        $fields = $step->fields($this->context);
        $visible = [];
        foreach ($fields as $field) {
            if ($field->isVisible($input) && ($this->context->isWeb() || ! $field->webOnly)) {
                $visible[] = $field->name;
            }
        }
        $toggles = array_map(fn ($f) => $f->name, array_filter($fields, fn ($f) => $f->type === 'toggle'));
        foreach ($toggles as $name) {
            $input[$name] = filter_var($input[$name] ?? false, FILTER_VALIDATE_BOOL);
        }

        $rules = $step->rules($this->context);
        $labels = [];
        foreach ($fields as $field) {
            $labels[$field->name] = $field->label;
        }

        $validated = Validator::make($input, $rules, [], $labels)->validate();
        $data = array_intersect_key($input, array_flip($visible)) + $validated;

        $this->run($step, $data);

        return $this->context->pullMessages();
    }

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws StepFailed
     */
    public function run(Step $step, array $input): void
    {
        try {
            $step->handle($input, $this->context);
        } catch (StepFailed $e) {
            throw $e;
        } catch (Throwable $e) {
            Installer::log("Step {$step->key()} failed: {$e->getMessage()}\n{$e->getTraceAsString()}");
            throw new StepFailed(__('installer::installer.errors.unexpected', ['error' => mb_substr($e->getMessage(), 0, 300)]), previous: $e);
        }

        if ($step->key() !== 'finish') {
            Installer::complete($step->key(), $step->rememberable($input, $this->context));
        }
    }
}
