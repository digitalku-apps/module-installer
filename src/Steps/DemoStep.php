<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer\Steps;

use Digitalku\Modules\Installer\Demo\Demo;

/** Step 10: demo data yes/no (spec 07 §7). */
class DemoStep extends Step
{
    public function key(): string
    {
        return 'demo';
    }

    public function fields(Context $context): array
    {
        return [
            StepField::make('demo', 'toggle', __('installer::installer.fields.demo'))->help(__('installer::installer.fields.demo_help'))->default(false),
        ];
    }

    public function rules(Context $context): array
    {
        return ['demo' => ['boolean']];
    }

    public function fromAnswers(array $answers): ?array
    {
        return ['demo' => (bool) ($answers['demo'] ?? false)];
    }

    public function handle(array $input, Context $context): void
    {
        if (! filter_var($input['demo'] ?? false, FILTER_VALIDATE_BOOL)) {
            return;
        }

        $accounts = app(Demo::class)->install();
        $context->put('demo_accounts', $accounts);
        $context->say(__('installer::installer.demo.created', ['count' => count($accounts)]));
    }
}
